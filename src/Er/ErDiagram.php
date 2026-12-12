<?php

declare(strict_types=1);

namespace Atelier\Diagram\Er;

use Atelier\Diagram\Exception\InvalidArgumentException;
use Atelier\Diagram\Model\DiagramModel;
use Atelier\Diagram\Model\StyleSheet;
use Atelier\Diagram\Model\Title;

final readonly class ErDiagram implements DiagramModel
{
    /**
     * @param list<ErEntity>       $entities
     * @param list<ErRelationship> $relationships
     * @param StyleSheet           $styles        classes and styles of the entities, by id
     */
    public function __construct(
        public array $entities,
        public array $relationships = [],
        public ?Title $title = null,
        public StyleSheet $styles = new StyleSheet(),
    ) {
        if ([] === $entities) {
            throw new InvalidArgumentException('ER diagram must contain at least one entity.');
        }

        $ids = [];
        foreach ($entities as $entity) {
            if (isset($ids[$entity->id])) {
                throw new InvalidArgumentException(\sprintf('Duplicate ER entity id "%s".', $entity->id));
            }
            $ids[$entity->id] = true;
        }

        foreach ($relationships as $relationship) {
            if (!isset($ids[$relationship->from])) {
                throw new InvalidArgumentException(\sprintf('ER relationship references unknown entity "%s".', $relationship->from));
            }
            if (!isset($ids[$relationship->to])) {
                throw new InvalidArgumentException(\sprintf('ER relationship references unknown entity "%s".', $relationship->to));
            }
        }

        foreach ([...array_keys($styles->classes), ...array_keys($styles->styles)] as $id) {
            if (!isset($ids[$id])) {
                throw new InvalidArgumentException(\sprintf('ER style references unknown entity "%s".', $id));
            }
        }
        // Mermaid's ER lexer reads these as keywords, never as a class name.
        foreach ([...array_keys($styles->classDefs), ...array_merge([], ...array_values($styles->classes))] as $name) {
            if (self::readsAsKeyword((string) $name)) {
                throw new InvalidArgumentException(\sprintf('ER style class "%s" is a word Mermaid\'s ER grammar reads as a keyword.', $name));
            }
        }
        foreach ([...array_values($styles->classDefs), ...array_values($styles->styles)] as $style) {
            if (str_contains($style->toMermaid(), '.')) {
                throw new InvalidArgumentException(\sprintf('ER style "%s" holds a dot, which Mermaid\'s ER grammar cannot read.', $style->toMermaid()));
            }
        }
    }

    /**
     * Whether Mermaid's ER lexer reads a class name as one of its keywords.
     */
    public static function readsAsKeyword(string $name): bool
    {
        return 1 === preg_match('/^(?:style|classDef|class|subgraph|end|one|many|to)$|^u-/i', $name);
    }
}
