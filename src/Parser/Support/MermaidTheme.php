<?php

declare(strict_types=1);

namespace Atelier\Diagram\Parser\Support;

use Atelier\Diagram\Theme\Theme;

/**
 * Maps Mermaid theme names to the presets of this package.
 *
 * Mermaid knows `default`, `neutral`, `dark`, `forest` and `base`; the first
 * three have a preset here. `forest` and `base` have none.
 */
final class MermaidTheme
{
    private const array NAMES = ['default', 'dark', 'neutral'];

    private function __construct()
    {
    }

    /**
     * The preset for a Mermaid theme name; null when there is none.
     */
    public static function preset(string $name): ?Theme
    {
        return match ($name) {
            'default' => Theme::default(),
            'dark' => Theme::dark(),
            'neutral' => Theme::neutral(),
            default => null,
        };
    }

    /**
     * The Mermaid name of a preset; null for any other theme.
     */
    public static function nameOf(Theme $theme): ?string
    {
        foreach (self::NAMES as $name) {
            if ($theme == self::preset($name)) {
                return $name;
            }
        }

        return null;
    }
}
