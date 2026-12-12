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
     * How far apart two colors look: the CIE76 difference of their CIELAB
     * values, 0 for the same color, about 2.3 for a just noticeable
     * difference, over 100 for black and white; null when one cannot be read.
     */
    public static function distance(string $one, string $other): ?float
    {
        $first = self::rgb($one);
        $second = self::rgb($other);
        if (null === $first || null === $second) {
            return null;
        }

        return sqrt(array_sum(array_map(static fn (float $a, float $b): float => ($a - $b) ** 2, self::lab($first), self::lab($second))));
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
     * CIELAB under D65.
     *
     * @param array{int, int, int} $rgb
     *
     * @return array{float, float, float}
     */
    private static function lab(array $rgb): array
    {
        [$r, $g, $b] = array_map(
            static fn (int $channel): float => ($channel /= 255) <= 0.04045 ? $channel / 12.92 : (($channel + 0.055) / 1.055) ** 2.4,
            $rgb,
        );
        $f = static fn (float $t): float => $t > 216 / 24389 ? $t ** (1 / 3) : (24389 / 27 * $t + 16) / 116;
        $x = $f((0.4124 * $r + 0.3576 * $g + 0.1805 * $b) / 0.95047);
        $y = $f(0.2126 * $r + 0.7152 * $g + 0.0722 * $b);
        $z = $f((0.0193 * $r + 0.1192 * $g + 0.9505 * $b) / 1.08883);

        return [116 * $y - 16, 500 * ($x - $y), 200 * ($y - $z)];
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
