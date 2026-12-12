<?php

declare(strict_types=1);

namespace Atelier\Diagram\Model;

/**
 * One legend line: a label paired with a swatch color, hatched in a second
 * color when the swatch shares its color with another.
 */
final readonly class LegendEntry
{
    public function __construct(
        public string $label,
        public string $color,
        public ?string $hatch = null,
        public float $hatchAngle = 45.0,
    ) {
    }
}
