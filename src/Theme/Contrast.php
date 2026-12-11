<?php

declare(strict_types=1);

namespace Atelier\Diagram\Theme;

use Atelier\Svg\Exception\InvalidArgumentException;
use Atelier\Svg\Value\Color;

/**
 * WCAG 2 contrast between colors.
 *
 * Reads `#rgb`, `#rrggbb`, CSS named colors, `rgb()`, `hsl()`, and the
 * fallback of `var(--name, fallback)`; alpha is ignored. A value it cannot
 * read (`none`, `currentColor`, a `var()` without fallback, an invalid
 * string) gives null.
 */
final class Contrast
{
    private function __construct()
    {
    }

    /**
     * The contrast ratio of two colors, from 1 to 21; null when one cannot be read.
     */
    public static function ratio(string $one, string $other): ?float
    {
        $first = self::luminance($one);
        $second = self::luminance($other);
        if (null === $first || null === $second) {
            return null;
        }

        return (max($first, $second) + 0.05) / (min($first, $second) + 0.05);
    }

    /**
     * The relative luminance of a color, from 0 (black) to 1 (white); null when it cannot be read.
     */
    public static function luminance(string $color): ?float
    {
        $rgb = self::rgb($color);
        if (null === $rgb) {
            return null;
        }

        $linear = array_map(
            static fn (int $channel): float => ($channel /= 255) <= 0.04045 ? $channel / 12.92 : (($channel + 0.055) / 1.055) ** 2.4,
            $rgb,
        );

        return 0.2126 * $linear[0] + 0.7152 * $linear[1] + 0.0722 * $linear[2];
    }

    /**
     * $color painted at $opacity over $base, as `#rrggbb`; $color unchanged when one cannot be read.
     */
    public static function over(string $color, float $opacity, string $base): string
    {
        $top = self::rgb($color);
        $bottom = self::rgb($base);
        if (null === $top || null === $bottom) {
            return $color;
        }

        $opacity = max(0.0, min(1.0, $opacity));
        $mixed = [];
        foreach ($top as $index => $channel) {
            $mixed[] = (int) round($opacity * $channel + (1.0 - $opacity) * $bottom[$index]);
        }

        return \sprintf('#%02x%02x%02x', ...$mixed);
    }

    /**
     * @return array{int, int, int}|null
     */
    private static function rgb(string $color): ?array
    {
        $color = strtolower(trim($color));
        if (1 === preg_match('/^var\(\s*--[^,()]+,(.+)\)$/', $color, $variable)) {
            return self::rgb($variable[1]);
        }
        if ('currentcolor' === $color || (str_starts_with($color, '#') && 1 !== preg_match('/^#(?:[0-9a-f]{3,4}|[0-9a-f]{6}|[0-9a-f]{8})$/', $color))) {
            return null;
        }
        try {
            $parsed = Color::parse($color);
        } catch (InvalidArgumentException) {
            return null;
        }
        if ($parsed->isTransparent()) {
            return null;
        }

        $clamp = static fn (int $channel): int => max(0, min(255, $channel));

        return [$clamp($parsed->getRed()), $clamp($parsed->getGreen()), $clamp($parsed->getBlue())];
    }
}
