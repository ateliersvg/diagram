<?php

declare(strict_types=1);

namespace Atelier\Diagram\Block;

use Atelier\Diagram\Exception\InvalidArgumentException;

final readonly class BlockGroup
{
    /**
     * @param non-empty-list<string> $nodeIds
     * @param int                    $width   the columns the group spans in the diagram, as Mermaid's `block:id:2`
     * @param int|null               $columns the columns of its own grid, as a `columns` line inside it; null puts its blocks on one row, as in Mermaid
     * @param list<string|int>       $order   its blocks and spaces in source order: a block id, or the width of a space; empty for $nodeIds in order
     */
    public function __construct(
        public string $id,
        public string $label,
        public array $nodeIds,
        public int $width = 1,
        public ?int $columns = null,
        public array $order = [],
    ) {
        BlockDiagram::checkGrid(\sprintf('Block group "%s"', $id), $width, $columns, $order, $nodeIds);
        if ('' === trim($id)) {
            throw new InvalidArgumentException('Block group id must be non-empty.');
        }
        if ('' === trim($label)) {
            throw new InvalidArgumentException('Block group label must be non-empty.');
        }
        if ([] === $nodeIds) {
            throw new InvalidArgumentException('Block group must contain at least one block.');
        }
    }

    /**
     * Its blocks and spaces in source order.
     *
     * @return list<string|int>
     */
    public function items(): array
    {
        return [] === $this->order ? $this->nodeIds : $this->order;
    }
}
