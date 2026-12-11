<?php

declare(strict_types=1);

namespace Atelier\Diagram\Block;

use Atelier\Diagram\Exception\InvalidArgumentException;
use Atelier\Diagram\Model\DiagramModel;
use Atelier\Diagram\Model\StyleSheet;
use Atelier\Diagram\Model\Title;

final readonly class BlockDiagram implements DiagramModel
{
    /**
     * A class name Mermaid reads in a block diagram: a word.
     */
    public const string CLASS_NAME = '/^[A-Za-z_][A-Za-z0-9_]*$/';

    /**
     * @param non-empty-list<BlockNode> $nodes
     * @param list<BlockGroup>          $groups
     * @param list<BlockRelationship>   $relationships
     * @param StyleSheet                $styles        classes and styles of the blocks, by id
     */
    public function __construct(
        public array $nodes,
        public array $groups = [],
        public array $relationships = [],
        public ?Title $title = null,
        public StyleSheet $styles = new StyleSheet(),
    ) {
        if ([] === $nodes) {
            throw new InvalidArgumentException('Block diagram must contain at least one block.');
        }

        $knownNodes = [];
        foreach ($nodes as $node) {
            if (isset($knownNodes[$node->id])) {
                throw new InvalidArgumentException(\sprintf('Duplicate block id "%s".', $node->id));
            }
            $knownNodes[$node->id] = true;
        }

        $knownGroups = [];
        foreach ($groups as $group) {
            if (isset($knownGroups[$group->id])) {
                throw new InvalidArgumentException(\sprintf('Duplicate block group id "%s".', $group->id));
            }
            $knownGroups[$group->id] = true;
            foreach ($group->nodeIds as $nodeId) {
                if (!isset($knownNodes[$nodeId])) {
                    throw new InvalidArgumentException(\sprintf('Block group "%s" references unknown block "%s".', $group->id, $nodeId));
                }
            }
        }

        foreach ($nodes as $node) {
            if (null !== $node->groupId && !isset($knownGroups[$node->groupId])) {
                throw new InvalidArgumentException(\sprintf('Block "%s" references unknown group "%s".', $node->id, $node->groupId));
            }
        }

        foreach ($relationships as $relationship) {
            if (!isset($knownNodes[$relationship->from])) {
                throw new InvalidArgumentException(\sprintf('Block relationship references unknown block "%s".', $relationship->from));
            }
            if (!isset($knownNodes[$relationship->to])) {
                throw new InvalidArgumentException(\sprintf('Block relationship references unknown block "%s".', $relationship->to));
            }
        }

        foreach ([...array_keys($styles->classDefs), ...array_merge(...array_values($styles->classes))] as $name) {
            if (1 !== preg_match(self::CLASS_NAME, (string) $name)) {
                throw new InvalidArgumentException(\sprintf('Block class name "%s" is not a word: Mermaid reads no hyphen in it.', $name));
            }
            if (0 === strcasecmp((string) $name, 'default')) {
                throw new InvalidArgumentException('A block diagram takes no "default" class: Mermaid applies it only to the blocks with no class.');
            }
        }
        foreach ([...array_keys($styles->classes), ...array_keys($styles->styles)] as $id) {
            if (!isset($knownNodes[$id])) {
                throw new InvalidArgumentException(\sprintf('Block style references unknown block "%s".', $id));
            }
        }
    }
}
