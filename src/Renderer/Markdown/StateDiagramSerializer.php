<?php

declare(strict_types=1);

namespace Atelier\Diagram\Renderer\Markdown;

use Atelier\Diagram\Exception\InvalidArgumentException;
use Atelier\Diagram\Model\Direction;
use Atelier\Diagram\State\State;
use Atelier\Diagram\State\StateDiagram;
use Atelier\Diagram\State\StateKind;
use Atelier\Diagram\State\Transition;

/**
 * Serializes a StateDiagram to canonical Mermaid stateDiagram-v2 source.
 *
 * Canonical form: `stateDiagram-v2` header, `direction LR` only when
 * non-default, transitions in declaration order, `state "label" as id`
 * declarations only when needed -- when the label differs from the id, when
 * relying on transition auto-declaration would change the state declaration
 * order, or when a state is never referenced by a transition. The
 * `id : description` form is never emitted (normalized to `state ... as`).
 *
 * The styles come last, at the top level, where Mermaid reads them:
 * `classDef`, then `class` by rank, then `style`. The title travels in a
 * frontmatter block, the form Mermaid reads for state diagrams. A diagram that cannot be expressed in the parser grammar
 * (state id outside `[A-Za-z_][A-Za-z0-9_]*`, label containing a quote or
 * newline, ...) throws an InvalidArgumentException.
 *
 * @internal used by MarkdownRenderer
 */
final class StateDiagramSerializer
{
    /**
     * Mirrors StateDiagramParser::ID.
     */
    private const string ID_PATTERN = '/^[A-Za-z_][A-Za-z0-9_]*$/';

    public function serialize(StateDiagram $diagram): string
    {
        $lines = [...MermaidSerializable::frontmatter($diagram->title, 'state diagram'), 'stateDiagram-v2'];
        $styles = $diagram->styles;
        foreach ([
            ...$this->body($diagram, Direction::TopToBottom),
            ...MermaidStyleStatements::classDefs($styles),
            ...MermaidStyleStatements::classesByRank($styles),
            ...MermaidStyleStatements::styles($styles),
        ] as $line) {
            $lines[] = '    '.$line;
        }

        return implode("\n", $lines)."\n";
    }

    /**
     * Statements of one scope: the root diagram, or the inside of a composite.
     *
     * @param Direction $inherited direction the scope has when it states none
     *
     * @return list<string>
     */
    private function body(StateDiagram $diagram, Direction $inherited): array
    {
        $lines = [];
        if ($inherited !== $diagram->direction) {
            $lines[] = 'direction '.$diagram->direction->keyword();
        }

        $position = [];
        foreach ($diagram->states as $index => $state) {
            $this->assertSerializableState($state);
            $position[$state->id] = $index;
        }

        /** @var array<string, true> $declared */
        $declared = [];
        foreach ($diagram->transitions as $transition) {
            $this->declareEndpoints($diagram, $transition, $position, $declared, $lines);
            $lines[] = $this->transitionLine($transition);
        }

        // States never referenced by a transition.
        $this->declareStatesBefore($diagram, \count($diagram->states), $declared, $lines);

        foreach ($diagram->notes as $note) {
            if (!isset($position[$note->state])) {
                throw new InvalidArgumentException(\sprintf('Cannot render state diagram to Mermaid: note references unknown state "%s".', $note->state));
            }
            $side = $note->left ? 'left' : 'right';
            $text = preg_split('/\R/u', $note->text) ?: [$note->text];
            if (1 === \count($text)) {
                $lines[] = \sprintf('note %s of %s: %s', $side, $note->state, trim($note->text));
                continue;
            }
            $lines[] = \sprintf('note %s of %s', $side, $note->state);
            foreach ($text as $row) {
                // A blank row cannot be read back; a comment or `end note`
                // row would be read as such.
                $row = trim($row);
                if ('' === $row) {
                    continue;
                }
                if ('end note' === $row || str_starts_with($row, '%%')) {
                    throw new InvalidArgumentException(\sprintf('Cannot render state diagram to Mermaid: note of state "%s" holds a row Mermaid reads as "%s".', $note->state, 'end note' === $row ? 'end note' : 'a comment'));
                }
                $lines[] = '    '.$row;
            }
            $lines[] = 'end note';
        }

        return $lines;
    }

    /**
     * Declares the transition endpoints so that re-parsing reproduces the
     * model's state declaration order: an endpoint may rely on transition
     * auto-declaration only when that declares it at its original position.
     *
     * @param array<string, int>  $position
     * @param array<string, true> $declared
     * @param list<string>        $lines
     */
    private function declareEndpoints(StateDiagram $diagram, Transition $transition, array $position, array &$declared, array &$lines): void
    {
        $endpoints = [];
        foreach ([$transition->from, $transition->to] as $endpoint) {
            if (StateDiagram::INITIAL === $endpoint || StateDiagram::FINAL === $endpoint || isset($declared[$endpoint]) || \in_array($endpoint, $endpoints, true)) {
                continue;
            }
            if (!isset($position[$endpoint])) {
                throw new InvalidArgumentException(\sprintf('Cannot render state diagram to Mermaid: transition endpoint "%s" is not a declared state.', $endpoint));
            }
            $endpoints[] = $endpoint;
        }

        if ([] === $endpoints) {
            return;
        }

        if (1 === \count($endpoints)) {
            $this->declareStatesBefore($diagram, $position[$endpoints[0]], $declared, $lines);
            $this->markOrDeclare($diagram, $diagram->states[$position[$endpoints[0]]], $declared, $lines);

            return;
        }

        [$first, $second] = $endpoints;

        $secondState = $diagram->states[$position[$second]];
        if ($position[$first] < $position[$second] && !self::needsDeclaration($secondState) && !$this->hasUndeclaredBetween($diagram, $position[$first], $position[$second], $declared)) {
            // The transition auto-declares $first then $second, matching
            // the model order; both may be left to auto-declaration.
            $this->declareStatesBefore($diagram, $position[$first], $declared, $lines);
            $this->markOrDeclare($diagram, $diagram->states[$position[$first]], $declared, $lines);
            $this->markOrDeclare($diagram, $secondState, $declared, $lines);

            return;
        }

        // Auto-declaring both endpoints would misplace the lower-positioned
        // one, and so would a line declaring the second before the transition:
        // declare everything up to the highest position explicitly, only the
        // endpoint at that position may auto-declare.
        $highest = max($position[$first], $position[$second]);
        $this->declareStatesBefore($diagram, $highest, $declared, $lines);
        $this->markOrDeclare($diagram, $diagram->states[$highest], $declared, $lines);
    }

    /**
     * Explicitly declares every still-undeclared state positioned before $limit.
     *
     * @param array<string, true> $declared
     * @param list<string>        $lines
     */
    private function declareStatesBefore(StateDiagram $diagram, int $limit, array &$declared, array &$lines): void
    {
        for ($index = 0; $index < $limit; ++$index) {
            $state = $diagram->states[$index];
            if (!isset($declared[$state->id])) {
                $this->declareState($diagram, $state, $declared, $lines);
            }
        }
    }

    /**
     * @param array<string, true> $declared
     */
    private function hasUndeclaredBetween(StateDiagram $diagram, int $after, int $before, array $declared): bool
    {
        for ($index = $after + 1; $index < $before; ++$index) {
            if (!isset($declared[$diagram->states[$index]->id])) {
                return true;
            }
        }

        return false;
    }

    /**
     * Emits an explicit declaration when the state is more than a bare id
     * (a label, a pseudo-state kind, a nested diagram), otherwise leaves it
     * to transition auto-declaration.
     *
     * @param array<string, true> $declared
     * @param list<string>        $lines
     */
    private function markOrDeclare(StateDiagram $diagram, State $state, array &$declared, array &$lines): void
    {
        if (self::needsDeclaration($state)) {
            $this->declareState($diagram, $state, $declared, $lines);
        } else {
            $declared[$state->id] = true;
        }
    }

    /**
     * Whether the state is more than a bare id, which only a line of its own declares.
     */
    private static function needsDeclaration(State $state): bool
    {
        return $state->label !== $state->id || StateKind::State !== $state->kind || null !== $state->composite;
    }

    /**
     * @param array<string, true> $declared
     * @param list<string>        $lines
     */
    private function declareState(StateDiagram $diagram, State $state, array &$declared, array &$lines): void
    {
        $declared[$state->id] = true;
        $name = $state->label !== $state->id ? \sprintf('"%s" as %s', $state->label, $state->id) : $state->id;

        if (StateKind::State !== $state->kind) {
            $lines[] = \sprintf('state %s <<%s>>', $state->id, $state->kind->value);

            return;
        }

        if (null === $state->composite) {
            $lines[] = \sprintf('state "%s" as %s', $state->label, $state->id);

            return;
        }

        $lines[] = 'state '.$name.' {';
        foreach ($this->body($state->composite, $diagram->direction) as $line) {
            $lines[] = '    '.$line;
        }
        $lines[] = '}';
    }

    private function transitionLine(Transition $transition): string
    {
        $from = StateDiagram::INITIAL === $transition->from ? '[*]' : $transition->from;
        $to = StateDiagram::FINAL === $transition->to ? '[*]' : $transition->to;
        $line = \sprintf('%s --> %s', $from, $to);

        if (null !== $transition->label) {
            $text = $transition->label->text;
            if ('' === $text || trim($text) !== $text || 1 === preg_match('/[\r\n]/', $text)) {
                throw new InvalidArgumentException(\sprintf('Cannot render state diagram to Mermaid: transition label "%s" must be a single trimmed non-empty line.', $text));
            }
            $line .= ' : '.$text;
        }

        return $line;
    }

    private function assertSerializableState(State $state): void
    {
        if (1 !== preg_match(self::ID_PATTERN, $state->id)) {
            throw new InvalidArgumentException(\sprintf('Cannot render state diagram to Mermaid: state id "%s" is not a valid Mermaid identifier.', $state->id));
        }

        if (str_contains($state->label, '"') || 1 === preg_match('/[\r\n]/', $state->label)) {
            throw new InvalidArgumentException(\sprintf('Cannot render state diagram to Mermaid: label of state "%s" must not contain quotes or newlines.', $state->id));
        }
    }
}
