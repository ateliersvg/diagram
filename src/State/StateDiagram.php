<?php

declare(strict_types=1);

namespace Atelier\Diagram\State;

use Atelier\Diagram\Exception\InvalidArgumentException;
use Atelier\Diagram\Model\DiagramModel;
use Atelier\Diagram\Model\Direction;
use Atelier\Diagram\Model\StyleSheet;
use Atelier\Diagram\Model\Title;

/**
 * State diagram model: declared states and the transitions between them.
 *
 * Initial/final pseudo-states are singletons addressed by the INITIAL and
 * FINAL constants in Transition endpoints; they never appear in $states.
 * Built by StateDiagramBuilder, which owns all semantic validation.
 *
 * The styles belong to the root diagram, as Mermaid reads `classDef`,
 * `class` and `style` only at the top level; they name states at any depth.
 */
final readonly class StateDiagram implements DiagramModel
{
    /**
     * Sentinel id of the initial pseudo-state. Only valid as Transition::$from.
     */
    public const string INITIAL = '[*:initial]';

    /**
     * Sentinel id of the final pseudo-state. Only valid as Transition::$to.
     */
    public const string FINAL = '[*:final]';

    /**
     * A class name Mermaid reads in a state diagram: a word, without the
     * hyphen other diagrams allow.
     */
    public const string CLASS_NAME = '/^[A-Za-z_][A-Za-z0-9_]*$/';

    /**
     * @param list<State>      $states      declared states, in declaration order
     * @param list<Transition> $transitions transitions, in declaration order
     * @param list<StateNote>  $notes       notes beside states of this diagram
     * @param StyleSheet       $styles      classes and styles of the states, by id, at any depth
     */
    public function __construct(
        public Direction $direction,
        public array $states,
        public array $transitions,
        public ?Title $title = null,
        public array $notes = [],
        public StyleSheet $styles = new StyleSheet(),
    ) {
        foreach ($states as $state) {
            if (null !== $state->composite && !$state->composite->styles->isEmpty()) {
                throw new InvalidArgumentException(\sprintf('Composite state "%s" holds styles: Mermaid reads classDef, class and style only at the top level of a state diagram.', $state->id));
            }
        }
        if ($styles->isEmpty()) {
            return;
        }

        foreach ([...array_keys($styles->classDefs), ...array_merge(...array_values($styles->classes))] as $name) {
            if (1 !== preg_match(self::CLASS_NAME, (string) $name)) {
                throw new InvalidArgumentException(\sprintf('State class name "%s" is not a word: Mermaid reads no hyphen in it.', $name));
            }
        }
        foreach (array_keys($styles->classDefs) as $name) {
            if (0 === strcasecmp((string) $name, 'default')) {
                throw new InvalidArgumentException('A state diagram takes no "default" class: Mermaid rejects "classDef default" there.');
            }
        }
        $known = [];
        foreach ($this->allStates() as $state) {
            $known[$state->id] = $state;
        }
        foreach ([...array_keys($styles->classes), ...array_keys($styles->styles)] as $id) {
            $state = $known[$id] ?? throw new InvalidArgumentException(\sprintf('State style references unknown state "%s".', $id));
            if (null !== $state->composite) {
                throw new InvalidArgumentException(\sprintf('State style references composite state "%s": Mermaid draws no style on a composite state.', $id));
            }
        }
    }

    /**
     * The states of this diagram and of its composites, at any depth.
     *
     * @return list<State>
     */
    public function allStates(): array
    {
        $states = [];
        foreach ($this->states as $state) {
            $states = [...$states, $state, ...($state->composite?->allStates() ?? [])];
        }

        return $states;
    }
}
