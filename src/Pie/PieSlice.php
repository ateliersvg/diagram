<?php

declare(strict_types=1);

namespace Atelier\Diagram\Pie;

use Atelier\Diagram\Exception\InvalidArgumentException;

/**
 * One slice of a pie chart: a label and its share, in any unit.
 */
final readonly class PieSlice
{
    public function __construct(
        public string $label,
        public float $value,
    ) {
        if ('' === trim($label)) {
            throw new InvalidArgumentException('Pie slice label must be non-empty.');
        }
        if (!is_finite($value) || $value < 0.0) {
            throw new InvalidArgumentException(\sprintf('Pie slice "%s" must have a value of zero or more, got %s.', $label, $value));
        }
    }
}
