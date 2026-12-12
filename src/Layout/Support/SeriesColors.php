<?php

declare(strict_types=1);

namespace Atelier\Diagram\Layout\Support;

use Atelier\Diagram\Theme\Contrast;
use Atelier\Diagram\Theme\Theme;

/**
 * The colors of a series of items (pie slices, sections, columns): the
 * theme accents first, then lighter and darker versions of them, as
 * Mermaid derives pie1 to pie12 from its base colors, so the items keep
 * apart past the accent count.
 *
 * A derived color is kept only when it stands apart from the background
 * and from every color before it, reaches 3:1 against the background
 * (WCAG 1.4.11), and text in Theme::inkOn() reads on it; it follows a
 * color it differs from clearly, when one is left to choose. When the
 * palette runs out, it repeats, never on two neighbours, the last and the
 * first included, and hatches() marks the repeats.
 *
 * @internal
 */
final class SeriesColors
{
    /** Least CIE76 difference between two colors of the series, and from the background. */
    private const float DISTINCT = 12.0;

    /** Least CIE76 difference between two neighbouring derived colors, when the candidates allow it. */
    private const float NEIGHBOURS = 25.0;

    /** Least contrast of a derived color with the text written on it. */
    private const float INK_CONTRAST = 4.5;

    /** Least contrast of a derived color with the background. */
    private const float BACKGROUND_CONTRAST = 3.0;

    /** How far each round of derived colors moves an accent toward the background (true) or the text color. */
    private const array ROUNDS = [[true, 0.45], [false, 0.35], [true, 0.7], [false, 0.6]];

    private function __construct()
    {
    }

    /**
     * @return list<string> $count colors
     */
    public static function of(Theme $theme, int $count): array
    {
        $palette = self::palette($theme, $count);
        // A series that wraps one past the palette would end on its first color, next to it in a pie.
        $last = $count > \count($palette) && 1 === $count % \count($palette) && \count($palette) > 2 ? $count - 1 : null;
        $colors = [];
        for ($index = 0; $index < $count; ++$index) {
            $colors[] = $palette[$index === $last ? 1 : $index % \count($palette)];
        }

        return $colors;
    }

    /**
     * For each item, how to hatch it when its color repeats one before it:
     * in Theme::inkOn() of the color, at 45 degrees the first time round,
     * at -45 degrees after; null when the color is its own.
     *
     * @return list<array{string, float}|null> $count hatches
     */
    public static function hatches(Theme $theme, int $count): array
    {
        $size = \count(self::palette($theme, $count));
        $hatches = [];
        foreach (self::of($theme, $count) as $index => $color) {
            $round = intdiv($index, $size);
            $hatches[] = 0 === $round ? null : [$theme->inkOn($color), 1 === $round ? 45.0 : -45.0];
        }

        return $hatches;
    }

    /**
     * The accents, then the derived colors the series needs.
     *
     * @return list<string>
     */
    private static function palette(Theme $theme, int $count): array
    {
        $palette = $theme->accentColors;
        $accents = \count($palette);
        $waiting = [];
        // Each round starts half way through the accents, so a derived color does not follow its own accent.
        $offset = intdiv($accents, 2);
        foreach (self::ROUNDS as $round => [$lighter, $amount]) {
            if (\count($palette) + \count($waiting) >= $count) {
                break;
            }
            for ($index = 0; $index < $accents; ++$index) {
                $accent = $theme->accentColors[($index + ($round + 1) * $offset) % $accents];
                $candidate = Contrast::over($lighter ? $theme->backgroundColor : $theme->textColor, $amount, $accent);
                if (self::readable($candidate, $theme) && self::distinct($candidate, [$theme->backgroundColor, ...$palette, ...$waiting])) {
                    // A candidate too close to the color it would follow waits for one it differs from.
                    $waiting[] = $candidate;
                    $palette = self::release($palette, $waiting);
                }
            }
        }

        // The colors still waiting follow in turn, the clearest first.
        while ([] !== $waiting) {
            $before = \count($waiting);
            $palette = self::release($palette, $waiting);
            if (\count($waiting) === $before) {
                $palette[] = array_shift($waiting);
            }
        }

        return $palette;
    }

    /**
     * Moves waiting colors to the palette while one differs clearly from
     * the palette's last color.
     *
     * @param list<string> $palette
     * @param list<string> $waiting
     *
     * @return list<string>
     */
    private static function release(array $palette, array &$waiting): array
    {
        do {
            $released = false;
            foreach ($waiting as $position => $color) {
                $last = $palette[\count($palette) - 1] ?? null;
                if (null === $last || (Contrast::distance($color, $last) ?? 0.0) >= self::NEIGHBOURS) {
                    $palette[] = $color;
                    array_splice($waiting, $position, 1);
                    $released = true;
                    break;
                }
            }
        } while ($released);

        return $palette;
    }

    private static function readable(string $color, Theme $theme): bool
    {
        return Contrast::ratio($color, $theme->inkOn($color)) >= self::INK_CONTRAST
            && Contrast::ratio($color, $theme->backgroundColor) >= self::BACKGROUND_CONTRAST;
    }

    /**
     * @param list<string> $others
     */
    private static function distinct(string $color, array $others): bool
    {
        foreach ($others as $other) {
            $distance = Contrast::distance($color, $other);
            if (null === $distance || $distance < self::DISTINCT) {
                return false;
            }
        }

        return true;
    }
}
