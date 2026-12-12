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
     * @param int|null                  $columns       the columns of the grid, as Mermaid's `columns`; null puts every block on one row, as in Mermaid
     * @param list<string|int>          $order         the blocks outside groups, the groups and the spaces, in source order: a block or group id, or the width of a space; empty for the blocks in order, each group where its first block is
     */
    public function __construct(
        public array $nodes,
        public array $groups = [],
        public array $relationships = [],
        public ?Title $title = null,
        public StyleSheet $styles = new StyleSheet(),
        public ?int $columns = null,
        public array $order = [],
    ) {
        if ([] === $nodes) {
            throw new InvalidArgumentException('Block diagram must contain at least one block.');
        }
        self::checkGrid('Block diagram', 1, $columns, $order, [
            ...array_map(static fn (BlockNode $node): string => $node->id, array_filter($nodes, static fn (BlockNode $node): bool => null === $node->groupId)),
            ...array_map(static fn (BlockGroup $group): string => $group->id, $groups),
        ]);

        $knownNodes = [];
        foreach ($nodes as $node) {
            if (isset($knownNodes[$node->id])) {
                throw new InvalidArgumentException(\sprintf('Duplicate block id "%s".', $node->id));
            }
            $knownNodes[$node->id] = true;
        }

        $knownGroups = [];
        foreach ($groups as $group) {
            if (isset($knownGroups[$group->id]) || isset($knownNodes[$group->id])) {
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
            if (!isset($knownNodes[$relationship->from]) && !isset($knownGroups[$relationship->from])) {
                throw new InvalidArgumentException(\sprintf('Block relationship references unknown block "%s".', $relationship->from));
            }
            if (!isset($knownNodes[$relationship->to]) && !isset($knownGroups[$relationship->to])) {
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

    /**
     * The root's items in source order: the blocks outside groups, then
     * each group where its first block stands, unless an order is given.
     *
     * @return list<string|int>
     */
    public function items(): array
    {
        if ([] !== $this->order) {
            return $this->order;
        }
        $items = [];
        foreach ($this->nodes as $node) {
            $item = $node->groupId ?? $node->id;
            if (!\in_array($item, $items, true)) {
                $items[] = $item;
            }
        }

        return $items;
    }

    /**
     * Checks a grid: a positive width and column count, and an order that
     * lists each of $ids once, with spaces at least one column wide.
     *
     * @param list<string|int> $order
     * @param list<string>     $ids
     *
     * @internal
     */
    public static function checkGrid(string $what, int $width, ?int $columns, array $order, array $ids): void
    {
        if ($width < 1) {
            throw new InvalidArgumentException(\sprintf('%s must span at least one column, got %d.', $what, $width));
        }
        if (null !== $columns && $columns < 1) {
            throw new InvalidArgumentException(\sprintf('%s must have at least one column, got %d.', $what, $columns));
        }
        if ([] === $order) {
            return;
        }
        $listed = [];
        foreach ($order as $item) {
            if (\is_int($item) && $item < 1) {
                throw new InvalidArgumentException(\sprintf('%s has a space of %d columns: a space spans at least one.', $what, $item));
            }
            if (\is_string($item)) {
                $listed[] = $item;
            }
        }
        $sorted = $ids;
        sort($sorted);
        sort($listed);
        if ($sorted !== $listed) {
            throw new InvalidArgumentException(\sprintf('%s orders "%s" where it holds "%s".', $what, implode('", "', $listed), implode('", "', $sorted)));
        }
    }
}
