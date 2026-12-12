<?php

declare(strict_types=1);

namespace Atelier\Diagram\Tests\Docs;

use Atelier\Diagram\Theme\Theme;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;

/**
 * The table of preset values in docs/guides/theming.md, between the
 * preset-values markers, is exactly what the five presets set.
 */
#[CoversNothing]
final class ThemePresetsTest extends TestCase
{
    private const array PRESETS = ['default', 'dark', 'blueprint', 'mono', 'neutral'];

    public function testPresetTableMatchesThePresets(): void
    {
        $page = (string) file_get_contents(\dirname(__DIR__, 2).'/docs/guides/theming.md');
        $this->assertSame(1, preg_match('/^<!-- preset-values -->\n(.*?)^<!-- \/preset-values -->$/ms', $page, $match), 'docs/guides/theming.md has no preset-values table');

        $this->assertSame(self::table(), $match[1]);
    }

    private static function table(): string
    {
        $themes = array_map(static fn (string $preset): Theme => Theme::{$preset}(), self::PRESETS);

        $fields = [
            'backgroundColor' => static fn (Theme $theme): string => $theme->backgroundColor,
            'nodeFillColor' => static fn (Theme $theme): string => $theme->nodeFillColor,
            'nodeStrokeColor' => static fn (Theme $theme): string => $theme->nodeStrokeColor,
            'edgeColor' => static fn (Theme $theme): string => $theme->edgeColor,
            'textColor' => static fn (Theme $theme): string => $theme->textColor,
            'mutedTextColor' => static fn (Theme $theme): string => $theme->mutedTextColor,
            'accentColors' => static fn (Theme $theme): string => implode(' ', $theme->accentColors),
            'fontFamily' => static fn (Theme $theme): string => $theme->fontFamily,
            'fontSize' => static fn (Theme $theme): string => (string) $theme->fontSize,
            'spacingUnit' => static fn (Theme $theme): string => (string) $theme->spacingUnit,
            'strokeWidth' => static fn (Theme $theme): string => (string) $theme->strokeWidth,
        ];

        $lines = [
            '| Field | '.implode(' | ', array_map(static fn (string $preset): string => "`{$preset}()`", self::PRESETS)).' |',
            '|---'.str_repeat('|---', \count(self::PRESETS)).'|',
        ];
        foreach ($fields as $field => $value) {
            $lines[] = "| `{$field}` | ".implode(' | ', array_map(static fn (Theme $theme): string => '`'.$value($theme).'`', $themes)).' |';
        }
        $lines[] = '| `backgroundPattern` | '.implode(' | ', array_map(static fn (Theme $theme): string => $theme->backgroundPattern?->kind->value ?? 'none', $themes)).' |';

        return implode("\n", $lines)."\n";
    }
}
