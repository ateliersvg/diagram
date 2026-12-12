<?php

declare(strict_types=1);

namespace Atelier\Diagram\Model;

/**
 * Stroke pattern of a line or shape outline.
 *
 * Renderers derive dash patterns from it (Dashed -> "6 4", Dotted -> "2 3",
 * scaled by stroke width).
 */
enum LineStyle
{
    case Solid;
    case Dashed;
    case Dotted;

    /**
     * The dash and the gap of the pattern, for a stroke $width wide; none
     * for a solid line.
     *
     * @return array{0: float, 1: float}|null
     */
    public function dashes(float $width = 1.0): ?array
    {
        return match ($this) {
            self::Solid => null,
            self::Dashed => [6.0 * $width, 4.0 * $width],
            self::Dotted => [2.0 * $width, 3.0 * $width],
        };
    }
}
