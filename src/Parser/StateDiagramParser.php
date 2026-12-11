<?php

declare(strict_types=1);

namespace Atelier\Diagram\Parser;

use Atelier\Diagram\Exception\InvalidArgumentException;
use Atelier\Diagram\Exception\ParseException;
use Atelier\Diagram\Model\Direction;
use Atelier\Diagram\Parser\Support\HeaderMatch;
use Atelier\Diagram\Parser\Support\HeaderParser;
use Atelier\Diagram\Parser\Support\IdentifierPattern;
use Atelier\Diagram\Parser\Support\ParseErrors;
use Atelier\Diagram\Parser\Support\ParserDiagnosticCode;
use Atelier\Diagram\Parser\Support\ParserInputLimits;
use Atelier\Diagram\Parser\Support\ParserValues;
use Atelier\Diagram\Parser\Support\StatementMatcher;
use Atelier\Diagram\Parser\Support\StatementRule;
use Atelier\Diagram\Parser\Support\StatementRules;
use Atelier\Diagram\State\StateDiagram;
use Atelier\Diagram\State\StateDiagramBuilder;

/**
 * Parses Mermaid state diagrams:
 *
 *     stateDiagram-v2          (or stateDiagram)
 *     direction LR
 *     [*] --> Idle
 *     state "Checking out" as Checkout {
 *         [*] --> Cart
 *         Cart --> Paid : pay
 *     }
 *     state ready <<choice>>
 *     Idle --> Checkout
 *     note right of Idle: Waits for a visitor
 *
 * Composite states at any depth, choice, fork and join pseudo-states and
 * notes. Concurrency regions (`--`) throw a ParseException carrying the
 * offending line, as does any other statement. Semantic builder errors are
 * wrapped the same way, with the original exception as previous.
 *
 * @implements MermaidDiagramParserInterface<StateDiagram>
 */
final class StateDiagramParser implements MermaidDiagramParserInterface
{
    private const string DIRECTION = 'state.direction';
    private const string TRANSITION = 'state.transition';
    private const string ALIAS = 'state.alias';
    private const string DESCRIPTION = 'state.description';
    private const string COMPOSITE = 'state.composite';
    private const string PSEUDO = 'state.pseudo';
    private const string DECLARATION = 'state.declaration';
    private const string NOTE = 'state.note';
    private const string NOTE_BLOCK = 'state.note_block';

    public function parse(string $source, ?ParserInputLimits $limits = null, ?HeaderMatch $header = null): StateDiagram
    {
        [$source, $header] = HeaderParser::resolve($source, $limits, $header);
        if (null === $header) {
            throw ParseErrors::missingHeader('"stateDiagram-v2"');
        }

        $headerLine = $header->line;
        HeaderParser::exact($headerLine, ['stateDiagram-v2', 'stateDiagram'], '"stateDiagram-v2" or "stateDiagram"');

        $root = new StateDiagramBuilder();
        if (null !== $header->title) {
            $root->title($header->title);
        }

        /** @var list<array{builder: StateDiagramBuilder, id: string, label: string|null, line: Line, direction: Direction, empty: bool}> $open composites being read, outermost first */
        $open = [];
        $rootDirection = Direction::TopToBottom;
        /** @var array{state: string, left: bool, lines: list<string>, line: Line}|null $note */
        $note = null;
        $last = $headerLine;

        foreach (new LineStream($source, $limits, $header->nextOffset, $headerLine->number + 1) as $line) {
            $last = $line;
            $frame = [] === $open ? null : $open[array_key_last($open)];
            $builder = $frame['builder'] ?? $root;

            try {
                if (null !== $note) {
                    if ('end note' === $line->content) {
                        $text = ParserValues::nonEmptyLabel($note['line'], implode("\n", $note['lines']), 'State note');
                        $note['left'] ? $builder->noteLeftOf($note['state'], $text) : $builder->noteRightOf($note['state'], $text);
                        $note = null;
                    } else {
                        $note['lines'][] = $line->content;
                    }
                    continue;
                }

                if (null !== $frame && '}' !== $line->content) {
                    $open[array_key_last($open)]['empty'] = false;
                }
                $matcher = new StatementMatcher($line);

                if (null !== $match = $matcher->matchRule(self::rule(self::COMPOSITE, '/^state\s+(?:"([^"]*)"\s+as\s+)?('.IdentifierPattern::STRICT.')\s*\{$/'))) {
                    $label = $match->get(1);
                    // A composite flows the way its parent does until it says otherwise.
                    $direction = $frame['direction'] ?? $rootDirection;
                    $open[] = [
                        'builder' => (new StateDiagramBuilder())->direction($direction),
                        'id' => $match->get(2),
                        'label' => '' !== $label ? $label : null,
                        'line' => $line,
                        'direction' => $direction,
                        'empty' => true,
                    ];
                    continue;
                }

                if ('}' === $line->content) {
                    if (null === $frame) {
                        throw ParseErrors::unexpectedBlockEnd($line, 'state diagram');
                    }
                    array_pop($open);
                    if ($frame['empty']) {
                        throw ParseErrors::syntax($frame['line'], \sprintf('Composite state "%s" is empty', $frame['id']));
                    }
                    $parent = [] === $open ? $root : $open[array_key_last($open)]['builder'];
                    try {
                        $parent->composite($frame['id'], $frame['builder']->build(), $frame['label']);
                    } catch (InvalidArgumentException $exception) {
                        throw ParseErrors::wrap($frame['line'], $exception);
                    }
                    continue;
                }

                if (null !== $match = $matcher->matchRule(self::rule(self::NOTE_BLOCK, '/^note\s+(right|left)\s+of\s+('.IdentifierPattern::STRICT.')$/'))) {
                    $note = ['state' => $match->get(2), 'left' => 'left' === $match->get(1), 'lines' => [], 'line' => $line];
                    continue;
                }

                $direction = $this->parseLine($builder, $line);
                if (null !== $direction) {
                    if (null === $frame) {
                        $rootDirection = $direction;
                    } else {
                        $open[array_key_last($open)]['direction'] = $direction;
                    }
                }
            } catch (InvalidArgumentException $exception) {
                throw ParseErrors::wrap($line, $exception);
            }
        }

        if (null !== $note) {
            throw ParseErrors::unclosedBlock($note['line'], 'state diagram note', $last);
        }
        if ([] !== $open) {
            throw ParseErrors::unclosedBlock($open[array_key_last($open)]['line'], 'state diagram block', $last);
        }

        try {
            return $root->build();
        } catch (InvalidArgumentException $exception) {
            throw ParseErrors::wrap($headerLine, $exception);
        }
    }

    /**
     * @return Direction|null the direction, when the statement set one
     */
    private function parseLine(StateDiagramBuilder $builder, Line $line): ?Direction
    {
        $matcher = new StatementMatcher($line);
        $id = IdentifierPattern::STRICT;

        if (null !== $match = $matcher->matchRule(self::rule(self::DIRECTION, '/^direction\s+(\S+)$/'))) {
            $direction = Direction::fromKeyword($match->get(1))
                ?? throw ParseErrors::syntax($line, \sprintf('Unsupported direction "%s", expected TB, BT, LR or RL', $match->get(1)), ParserDiagnosticCode::InvalidEnum);
            $builder->direction($direction);

            return $direction;
        }

        // [*] --> A, A --> [*], A --> B, optional ": label"
        if (null !== $match = $matcher->matchRule(self::rule(self::TRANSITION, '/^(\[\*\]|'.$id.')\s*-->\s*(\[\*\]|'.$id.')(?:\s*:\s*(.*))?$/'))) {
            $from = '[*]' === $match->get(1) ? StateDiagram::INITIAL : $match->get(1);
            $to = '[*]' === $match->get(2) ? StateDiagram::FINAL : $match->get(2);
            $label = ParserValues::optionalNonEmptyLabel($line, $match->optional(3), 'Transition');
            $builder->transition($from, $to, $label);

            return null;
        }

        // state "Long label" as A
        if (null !== $match = $matcher->matchRule(self::rule(self::ALIAS, '/^state\s+"([^"]*)"\s+as\s+('.$id.')$/'))) {
            $builder->state($match->get(2), ParserValues::nonEmptyLabel($line, $match->get(1), 'State'));

            return null;
        }

        // state A <<choice>>
        if (null !== $match = $matcher->matchRule(self::rule(self::PSEUDO, '/^state\s+('.$id.')\s+(?:<<|\[\[)(choice|fork|join)(?:>>|\]\])$/'))) {
            match ($match->get(2)) {
                'choice' => $builder->choice($match->get(1)),
                'fork' => $builder->fork($match->get(1)),
                default => $builder->join($match->get(1)),
            };

            return null;
        }

        // state A
        if (null !== $match = $matcher->matchRule(self::rule(self::DECLARATION, '/^state\s+('.$id.')$/'))) {
            $builder->state($match->get(1));

            return null;
        }

        // note right of A: text
        if (null !== $match = $matcher->matchRule(self::rule(self::NOTE, '/^note\s+(right|left)\s+of\s+('.$id.')\s*:\s*(.*)$/'))) {
            $text = ParserValues::nonEmptyLabel($line, $match->get(3), 'State note');
            'left' === $match->get(1) ? $builder->noteLeftOf($match->get(2), $text) : $builder->noteRightOf($match->get(2), $text);

            return null;
        }

        // A : description
        if (null !== $match = $matcher->matchRule(self::rule(self::DESCRIPTION, '/^('.$id.')\s*:\s*(.+)$/'))) {
            $builder->state($match->get(1), ParserValues::nonEmptyLabel($line, $match->get(2), 'State'));

            return null;
        }

        throw ParseErrors::unsupported($line, 'state diagram');
    }

    private static function rule(string $name, string $pattern): StatementRule
    {
        return StatementRules::get($name, $pattern);
    }
}
