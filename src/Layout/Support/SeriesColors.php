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
 * and from every color before it, and text in Theme::inkOn() reads on it. When the palette runs out, it repeats,
 * never on two neighbours, the last and the first included.
 *
 * @internal
 */
final class SeriesColors
{
    /** Least CIE76 difference between two colors of the series, and from the background. */
    private const float DISTINCT = 12.0;

    /** Least contrast of a derived color with the text written on it. */
    private const float INK_CONTRAST = 4.5;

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
        $palette = $theme->accentColors;
        $accents = \count($palette);
        // Each round starts half way through the accents, so a derived color does not follow its own accent.
        $offset = intdiv($accents, 2);
        foreach (self::ROUNDS as $round => [$lighter, $amount]) {
            if (\count($palette) >= $count) {
                break;
            }
            for ($index = 0; $index < $accents; ++$index) {
                $accent = $theme->accentColors[($index + ($round + 1) * $offset) % $accents];
                $candidate = Contrast::over($lighter ? $theme->backgroundColor : $theme->textColor, $amount, $accent);
                if (Contrast::ratio($candidate, $theme->inkOn($candidate)) >= self::INK_CONTRAST && self::distinct($candidate, [$theme->backgroundColor, ...$palette])) {
                    $palette[] = $candidate;
                }
            }
        }

        // A series that wraps one past the palette would end on its first color, next to it in a pie.
        $last = $count > \count($palette) && 1 === $count % \count($palette) && \count($palette) > 2 ? $count - 1 : null;
        $colors = [];
        for ($index = 0; $index < $count; ++$index) {
            $colors[] = $palette[$index === $last ? 1 : $index % \count($palette)];
        }

        return $colors;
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
