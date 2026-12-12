<?php

declare(strict_types=1);

namespace Atelier\Diagram\State;

use Atelier\Diagram\Diagram;
use Atelier\Diagram\Exception\InvalidDiagramException;
use Atelier\Diagram\Model\Direction;
use Atelier\Diagram\Model\Label;
use Atelier\Diagram\Model\Style;
use Atelier\Diagram\Model\StyleSheet;
use Atelier\Diagram\Model\Title;

/**
 * Fluent builder for state diagrams.
 *
 * Transitions referencing undeclared state ids auto-declare them with the
 * id as label (Mermaid behavior). Declaring an existing state again with a
 * label overrides its label; without a label it is a no-op.
 */
final class StateDiagramBuilder
{
    private Direction $direction = Direction::TopToBottom;

    private ?Title $title = null;

    /**
     * @var array<string, State>
     */
    private array $states = [];

    /**
     * @var list<Transition>
     */
    private array $transitions = [];

    /**
     * @var list<StateNote>
     */
    private array $notes = [];

    /**
     * @var array<string, Style>
     */
    private array $classDefs = [];

    /**
     * @var array<string, list<string>>
     */
    private array $classes = [];

    /**
     * @var array<string, Style>
     */
    private array $styles = [];

    /** Mermaid's start or end, by where it stands in a transition. */
    private const string PSEUDO_STATE = '[*]';

    /**
     * Declares a state. Declaring an existing id again only replaces its
     * label, and only when one is given; a choice, fork or join has none.
     */
    public function state(string $id, ?string $label = null): self
    {
        $this->assertNotReserved($id);
        $current = $this->states[$id] ?? null;
        if (null === $current) {
            $this->states[$id] = new State($id, $label);
        } elseif (null !== $label) {
            if (StateKind::State !== $current->kind) {
                throw new InvalidDiagramException(\sprintf('State "%s" is a %s and cannot take a label.', $id, $current->kind->value));
            }
            $this->states[$id] = new State($id, $label, $current->kind, $current->composite);
        }

        return $this;
    }

    /**
     * Declares a composite state holding a diagram of its own. A choice,
     * fork or join cannot become one.
     *
     * Transitions stay inside the composite or join composites as a whole;
     * a state id is unique across the whole diagram.
     *
     * @param (\Closure(self): mixed)|StateDiagram $content the nested diagram, or a closure building it
     */
    public function composite(string $id, \Closure|StateDiagram $content, ?string $label = null): self
    {
        $this->assertNotReserved($id);
        if ($content instanceof \Closure) {
            $inner = (new self())->direction($this->direction);
            $content($inner);
            $content = $inner->build();
        }

        $current = $this->states[$id] ?? null;
        if (null !== $current && StateKind::State !== $current->kind) {
            throw new InvalidDiagramException(\sprintf('State "%s" is a %s and cannot become a composite.', $id, $current->kind->value));
        }
        $this->states[$id] = new State($id, $label ?? $current?->label, StateKind::State, $content);

        return $this;
    }

    /**
     * Declares a decision point: one transition in, guarded transitions out.
     */
    public function choice(string $id): self
    {
        return $this->pseudoState($id, StateKind::Choice);
    }

    /**
     * Declares a bar that splits one transition into concurrent ones.
     */
    public function fork(string $id): self
    {
        return $this->pseudoState($id, StateKind::Fork);
    }

    /**
     * Declares a bar that merges concurrent transitions back into one.
     */
    public function join(string $id): self
    {
        return $this->pseudoState($id, StateKind::Join);
    }

    public function noteRightOf(string $state, string $text): self
    {
        $this->state($state);
        $this->notes[] = new StateNote($state, $text);

        return $this;
    }

    public function noteLeftOf(string $state, string $text): self
    {
        $this->state($state);
        $this->notes[] = new StateNote($state, $text, true);

        return $this;
    }

    /**
     * Adds a transition, auto-declaring unknown endpoint states.
     *
     * $from may be StateDiagram::INITIAL and $to may be StateDiagram::FINAL;
     * as in Mermaid, "[*]" stands for the first as a source and for the
     * second as a target.
     */
    public function transition(string $from, string $to, ?string $label = null): self
    {
        $from = self::PSEUDO_STATE === $from ? StateDiagram::INITIAL : $from;
        $to = self::PSEUDO_STATE === $to ? StateDiagram::FINAL : $to;
        if (StateDiagram::FINAL === $from) {
            throw new InvalidDiagramException('A transition cannot start from the final pseudo-state.');
        }
        if (StateDiagram::INITIAL === $to) {
            throw new InvalidDiagramException('A transition cannot end at the initial pseudo-state.');
        }

        if (StateDiagram::INITIAL !== $from) {
            $this->state($from);
        }
        if (StateDiagram::FINAL !== $to) {
            $this->state($to);
        }

        $this->transitions[] = new Transition($from, $to, null !== $label ? new Label($label) : null);

        return $this;
    }

    /**
     * Adds a transition from the initial pseudo-state to $to.
     */
    public function initial(string $to): self
    {
        return $this->transition(StateDiagram::INITIAL, $to);
    }

    /**
     * Adds a transition from $from to the final pseudo-state.
     */
    public function final(string $from): self
    {
        return $this->transition($from, StateDiagram::FINAL);
    }

    public function direction(Direction $direction): self
    {
        $this->direction = $direction;

        return $this;
    }

    public function title(string $title): self
    {
        $this->title = new Title($title);

        return $this;
    }

    /**
     * Defines a class: `classDef('warn', 'fill:#fde68a,stroke:#b45309')`.
     * Defined again, a class keeps its properties and takes the new ones on
     * top. A state diagram has no `default` class.
     */
    public function classDef(string $name, Style|string $style): self
    {
        $this->classDefs[$name] = self::merge($this->classDefs[$name] ?? null, $style);

        return $this;
    }

    /**
     * Gives a class to states, at any depth; an id that names none becomes
     * a state. The class given last wins, so a class given again moves to
     * the end.
     */
    public function addClass(string $class, string ...$ids): self
    {
        foreach ($ids as $id) {
            $this->declare($id);
            $this->classes[$id] = [...array_values(array_diff($this->classes[$id] ?? [], [$class])), $class];
        }

        return $this;
    }

    /**
     * Styles one state, on top of its classes: `style('A', 'fill:#f96')`.
     * Styled again, it takes the new style in place of the old one, as
     * Mermaid's `style` statement does.
     */
    public function style(string $id, Style|string $style): self
    {
        $this->declare($id);
        $this->styles[$id] = \is_string($style) ? Style::fromMermaid($style) : $style;

        return $this;
    }

    public function build(): StateDiagram
    {
        if ([] === $this->states) {
            throw new InvalidDiagramException('A state diagram must declare at least one state.');
        }

        $diagram = new StateDiagram($this->direction, array_values($this->states), $this->transitions, $this->title, $this->notes, new StyleSheet($this->classDefs, $this->classes, $this->styles));
        self::collectIds($diagram, []);

        return $diagram;
    }

    /**
     * Builds the model and wraps it, ready to render: `->diagram()->toSvg()`.
     */
    public function diagram(): Diagram
    {
        return Diagram::of($this->build());
    }

    /**
     * A styled id names a state here or inside a composite, or becomes one.
     */
    private function declare(string $id): void
    {
        $seen = [];
        foreach ($this->states as $state) {
            if (null !== $state->composite) {
                $seen = self::collectIds($state->composite, $seen);
            }
        }
        if (!isset($this->states[$id]) && !isset($seen[$id])) {
            $this->state($id);
        }
    }

    private static function merge(?Style $style, Style|string $more): Style
    {
        $more = \is_string($more) ? Style::fromMermaid($more) : $more;

        return null === $style ? $more : $style->with($more);
    }

    private function pseudoState(string $id, StateKind $kind): self
    {
        $this->assertNotReserved($id);
        $current = $this->states[$id] ?? null;
        if (null !== $current?->composite) {
            throw new InvalidDiagramException(\sprintf('State "%s" is a composite and cannot become a %s.', $id, $kind->value));
        }
        if (null !== $current && StateKind::State !== $current->kind && $kind !== $current->kind) {
            throw new InvalidDiagramException(\sprintf('State "%s" is a %s and cannot become a %s.', $id, $current->kind->value, $kind->value));
        }
        if (null !== $current && $current->label !== $id) {
            throw new InvalidDiagramException(\sprintf('State "%s" has a label and cannot become a %s, which has none.', $id, $kind->value));
        }

        $this->states[$id] = new State($id, null, $kind);

        return $this;
    }

    private function assertNotReserved(string $id): void
    {
        if (StateDiagram::INITIAL === $id || StateDiagram::FINAL === $id || self::PSEUDO_STATE === $id) {
            throw new InvalidDiagramException(\sprintf('"%s" is a reserved pseudo-state id and cannot be declared as a state: "[*]" starts or ends a transition, as in initial() and final().', $id));
        }
    }

    /**
     * A state id names one state in the whole tree: a transition that
     * reaches into another composite would otherwise declare a second,
     * unrelated state under the same id.
     *
     * @param array<string, true> $seen
     *
     * @return array<string, true>
     */
    private static function collectIds(StateDiagram $diagram, array $seen): array
    {
        foreach ($diagram->states as $state) {
            if (isset($seen[$state->id])) {
                throw new InvalidDiagramException(\sprintf('State "%s" is declared in two scopes; transitions cannot cross a composite state boundary.', $state->id));
            }
            $seen[$state->id] = true;
            if (null !== $state->composite) {
                $seen = self::collectIds($state->composite, $seen);
            }
        }

        return $seen;
    }
}
