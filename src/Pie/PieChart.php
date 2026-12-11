<?php

declare(strict_types=1);

namespace Atelier\Diagram\Pie;

use Atelier\Diagram\Exception\InvalidArgumentException;
use Atelier\Diagram\Model\DiagramModel;
use Atelier\Diagram\Model\Title;

/**
 * Pie chart: slices in the order they were given, each a share of the total.
 */
final readonly class PieChart implements DiagramModel
{
    /**
     * @param non-empty-list<PieSlice> $slices
     * @param bool                     $showData whether the legend gives each value next to its label
     */
    public function __construct(
        public array $slices,
        public ?Title $title = null,
        public bool $showData = false,
    ) {
        if ([] === $slices) {
            throw new InvalidArgumentException('Pie chart must contain at least one slice.');
        }

        $labels = [];
        foreach ($slices as $slice) {
            if (isset($labels[$slice->label])) {
                throw new InvalidArgumentException(\sprintf('Duplicate pie slice "%s".', $slice->label));
            }
            $labels[$slice->label] = true;
        }

        if ($this->total() <= 0.0) {
            throw new InvalidArgumentException('Pie chart values must not all be zero.');
        }
    }

    public function total(): float
    {
        return array_sum(array_map(static fn (PieSlice $slice): float => $slice->value, $this->slices));
    }
}
