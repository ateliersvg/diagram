<?php

declare(strict_types=1);

namespace Atelier\Diagram\Tests\Theme;

use Atelier\Diagram\Exception\InvalidArgumentException;
use Atelier\Diagram\Scene\BackgroundPattern;
use Atelier\Diagram\Scene\PatternKind;
use Atelier\Diagram\Theme\Contrast;
use Atelier\Diagram\Theme\Theme;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(Theme::class)]
final class ThemeTest extends TestCase
{
    public function testDefaultThemeHasSoberPalette(): void
    {
        $theme = Theme::default();

        $this->assertSame('#ffffff', $theme->backgroundColor);
        $this->assertSame('#1e293b', $theme->textColor);
        $this->assertCount(6, $theme->accentColors);
        $this->assertSame('Helvetica, Arial, sans-serif', $theme->fontFamily);
        $this->assertSame(14.0, $theme->fontSize);
        $this->assertSame(8.0, $theme->spacingUnit);
        $this->assertSame(1.5, $theme->strokeWidth);
        $this->assertNull($theme->minNodeWidth);
        $this->assertNull($theme->minNodeHeight);
    }

    public function testDarkThemeHasDeepBackgroundAndLightText(): void
    {
        $theme = Theme::dark();

        $this->assertSame('#020617', $theme->backgroundColor);
        $this->assertSame('#f8fafc', $theme->textColor);
        $this->assertSame('#67e8f9', $theme->nodeStrokeColor);
        $this->assertCount(6, $theme->accentColors);
        $this->assertSame('Helvetica, Arial, sans-serif', $theme->fontFamily);
        $this->assertSame(1.8, $theme->strokeWidth);
    }

    public function testDarkThemeHasTheDefaultSizesSoALightDarkSwapKeepsTheLayout(): void
    {
        $this->assertSame(Theme::default()->fontSize, Theme::dark()->fontSize);
        $this->assertSame(Theme::default()->spacingUnit, Theme::dark()->spacingUnit);
    }

    /**
     * @return iterable<string, array{Theme}>
     */
    public static function presets(): iterable
    {
        yield 'default' => [Theme::default()];
        yield 'dark' => [Theme::dark()];
        yield 'blueprint' => [Theme::blueprint()];
        yield 'mono' => [Theme::mono()];
        yield 'neutral' => [Theme::neutral()];
    }

    #[DataProvider('presets')]
    public function testTheFirstAccentIsNeitherTheTextNorTheOutlineColor(Theme $theme): void
    {
        $first = $theme->accentColors[0];

        $this->assertGreaterThanOrEqual(8.0, Contrast::distance($first, $theme->textColor));
        $this->assertGreaterThanOrEqual(8.0, Contrast::distance($first, $theme->nodeStrokeColor));
    }

    /**
     * @return iterable<string, array{Theme}>
     */
    public static function coloredPresets(): iterable
    {
        yield 'default' => [Theme::default()];
        yield 'dark' => [Theme::dark()];
        yield 'blueprint' => [Theme::blueprint()];
        yield 'neutral' => [Theme::neutral()];
    }

    #[DataProvider('coloredPresets')]
    public function testNoAccentOfAColoredPresetLooksLikeItsOutlines(Theme $theme): void
    {
        foreach ($theme->accentColors as $accent) {
            $this->assertGreaterThanOrEqual(8.0, Contrast::distance($accent, $theme->nodeStrokeColor), $accent);
        }
    }

    /**
     * Every pair of accents that can meet: neighbours, and the first with
     * the last of a pie of three to six slices. Simulated as Viénot, Brettel
     * and Mollon (1999) do.
     */
    #[DataProvider('coloredPresets')]
    public function testAccentsThatCanMeetStayApartForColorBlindReaders(Theme $theme): void
    {
        $accents = $theme->accentColors;
        $pairs = [];
        foreach (array_keys($accents) as $index) {
            if ($index > 0) {
                $pairs[] = [$index - 1, $index];
                $pairs[] = [0, $index];
            }
        }
        $visions = [
            'normal' => null,
            'protanopia' => [[0.11238, 0.88762, 0.0], [0.11238, 0.88762, 0.0], [0.00401, -0.00401, 1.0]],
            'deuteranopia' => [[0.29275, 0.70725, 0.0], [0.29275, 0.70725, 0.0], [-0.02234, 0.02234, 1.0]],
        ];

        foreach ($visions as $vision => $matrix) {
            foreach ($pairs as [$a, $b]) {
                $distance = Contrast::distance(self::seenWith($accents[$a], $matrix), self::seenWith($accents[$b], $matrix));
                $this->assertGreaterThanOrEqual(20.0, $distance, \sprintf('%s and %s, %s', $accents[$a], $accents[$b], $vision));
            }
        }
    }

    /**
     * Grays look the same to every reader: their plain distance is what
     * holds, between neighbours and between the last and the first.
     */
    public function testNeighbouringMonoGraysStayApart(): void
    {
        $accents = Theme::mono()->accentColors;
        foreach ($accents as $index => $accent) {
            $next = $accents[($index + 1) % \count($accents)];
            $this->assertGreaterThanOrEqual(18.0, Contrast::distance($accent, $next), $accent.' and '.$next);
        }
    }

    /**
     * @param list<list<float>>|null $matrix applied to linear RGB
     */
    private static function seenWith(string $color, ?array $matrix): string
    {
        if (null === $matrix) {
            return $color;
        }
        $linear = array_map(static function (string $pair): float {
            $channel = hexdec($pair) / 255.0;

            return $channel <= 0.04045 ? $channel / 12.92 : (($channel + 0.055) / 1.055) ** 2.4;
        }, str_split(substr($color, 1), 2));
        $seen = '#';
        foreach ($matrix as $row) {
            $channel = max(0.0, min(1.0, $row[0] * $linear[0] + $row[1] * $linear[1] + $row[2] * $linear[2]));
            $channel = $channel <= 0.0031308 ? 12.92 * $channel : 1.055 * $channel ** (1.0 / 2.4) - 0.055;
            $seen .= \sprintf('%02x', (int) round(255.0 * $channel));
        }

        return $seen;
    }

    #[DataProvider('presets')]
    public function testEveryPresetHasSixDistinctAccentColors(Theme $theme): void
    {
        $this->assertCount(6, $theme->accentColors);
        $this->assertCount(6, array_unique($theme->accentColors));
    }

    #[DataProvider('presets')]
    public function testEveryPresetTextReachesFourAndAHalfToOne(Theme $theme): void
    {
        $this->assertGreaterThanOrEqual(4.5, Contrast::ratio($theme->textColor, $theme->backgroundColor));
        $this->assertGreaterThanOrEqual(4.5, Contrast::ratio($theme->textColor, $theme->nodeFillColor));
        $this->assertGreaterThanOrEqual(4.5, Contrast::ratio($theme->mutedTextColor, $theme->backgroundColor));
        $this->assertGreaterThanOrEqual(4.5, Contrast::ratio($theme->mutedTextColor, $theme->nodeFillColor));
    }

    #[DataProvider('presets')]
    public function testEveryPresetOutlinesAndConnectorsReachThreeToOne(Theme $theme): void
    {
        $this->assertGreaterThanOrEqual(3.0, Contrast::ratio($theme->nodeStrokeColor, $theme->backgroundColor));
        $this->assertGreaterThanOrEqual(3.0, Contrast::ratio($theme->nodeStrokeColor, $theme->nodeFillColor));
        // Edges carry text too: ER cardinalities, requirement relation labels.
        $this->assertGreaterThanOrEqual(4.5, Contrast::ratio($theme->edgeColor, $theme->backgroundColor));
        // Sequence autonumbers are drawn on an edge-colored disc.
        $this->assertGreaterThanOrEqual(4.5, Contrast::ratio($theme->inkOn($theme->edgeColor), $theme->edgeColor));
    }

    #[DataProvider('presets')]
    public function testEveryPresetAccentReadsAsALineAndCarriesText(Theme $theme): void
    {
        foreach ($theme->accentColors as $accent) {
            $this->assertGreaterThanOrEqual(3.0, Contrast::ratio($accent, $theme->backgroundColor), $accent);
            $this->assertGreaterThanOrEqual(4.5, Contrast::ratio($theme->inkOn($accent), $accent), $accent);
        }
    }

    public function testNeutralConnectorsAreDarkerThanItsOutlines(): void
    {
        $theme = Theme::neutral();

        $this->assertSame('#7d7567', $theme->nodeStrokeColor);
        $this->assertSame('#655e53', $theme->edgeColor);
        $this->assertSame(1.0, $theme->strokeWidth);
    }

    public function testInkOnPicksTheThemeColorThatContrastsMoreWithTheFill(): void
    {
        $theme = Theme::default();

        $this->assertSame('#ffffff', $theme->inkOn('#2563eb'));
        $this->assertSame('#1e293b', $theme->inkOn('#d97706'));
        $this->assertSame('#1e293b', $theme->inkOn('#dcfce7'));
        $this->assertSame('#1e293b', $theme->inkOn('lightyellow'));
        $this->assertSame('#ffffff', $theme->inkOn('navy'));
        $this->assertSame('#020617', Theme::dark()->inkOn('#dbeafe'));
        $this->assertSame('#f8fafc', Theme::dark()->inkOn('#1e3a8a'));
    }

    public function testInkOnReturnsACssVariableColorAsGivenAndJudgesItByItsFallback(): void
    {
        $theme = Theme::default()->withBackgroundColor('var(--canvas, #05070c)')->withTextColor('var(--ink, #e6e6ea)');

        $this->assertSame('var(--canvas, #05070c)', $theme->inkOn('var(--brand, #6ea8fe)'));
        $this->assertSame('var(--ink, #e6e6ea)', $theme->inkOn('var(--surface, #14141c)'));
    }

    public function testInkOnFallsBackToTheTextColorOnATieOrAColorItCannotRead(): void
    {
        $tie = new Theme('#000000', '#eeeeee', '#333333', '#000000', '#666666', ['#00f'], 'sans-serif', 14.0, 8.0);

        $this->assertSame('#000000', $tie->inkOn('#ffffff'));
        $this->assertSame('#1e293b', Theme::default()->inkOn('url(#gradient)'));
        $this->assertSame('#1e293b', Theme::default()->withBackgroundColor('none')->inkOn('#2563eb'));
    }

    public function testTheEdgeColorFollowsTheNodeStrokeColorUntilSet(): void
    {
        $theme = Theme::default();

        $this->assertSame($theme->nodeStrokeColor, $theme->edgeColor);
        $this->assertSame('#ff0000', $theme->withNodeStrokeColor('#ff0000')->edgeColor);

        $set = $theme->withEdgeColor('#00aa00');
        $this->assertSame('#00aa00', $set->edgeColor);
        $this->assertSame('#00aa00', $set->withNodeStrokeColor('#ff0000')->edgeColor);
        $this->assertSame('#ff0000', $set->withEdgeColor(null)->withNodeStrokeColor('#ff0000')->edgeColor);
        $this->assertSame('#00aa00', (new Theme('#fff', '#eee', '#333', '#111', '#666', ['#00f'], 'sans-serif', 14.0, 8.0, edgeColor: '#00aa00'))->edgeColor);
    }

    public function testRejectsABlankEdgeColor(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('edgeColor');

        new Theme('#fff', '#eee', '#333', '#111', '#666', ['#00f'], 'sans-serif', 14.0, 8.0, edgeColor: '');
    }

    public function testBuiltInPaletteThemesHaveNoBackgroundPattern(): void
    {
        $this->assertNull(Theme::default()->backgroundPattern);
        $this->assertNull(Theme::dark()->backgroundPattern);
    }

    public function testBlueprintThemeCarriesAMinorMajorGrid(): void
    {
        $theme = Theme::blueprint();

        $this->assertSame('#06182b', $theme->backgroundColor);
        $this->assertSame('#ffffff', $theme->textColor);
        $this->assertStringContainsString('monospace', $theme->fontFamily);

        $pattern = $theme->backgroundPattern;
        $this->assertNotNull($pattern);
        $this->assertSame(PatternKind::Grid, $pattern->kind);
        $this->assertSame(16.0, $pattern->size);
        $this->assertTrue($pattern->hasMajor());
        $this->assertSame(80.0, $pattern->majorSize);
    }

    public function testMonoThemeIsGrayscaleWithoutPattern(): void
    {
        $theme = Theme::mono();

        $this->assertSame('#111111', $theme->textColor);
        $this->assertSame('#111111', $theme->nodeStrokeColor);
        $this->assertNull($theme->backgroundPattern);
    }

    public function testNeutralThemeIsWarmWithoutPattern(): void
    {
        $theme = Theme::neutral();

        $this->assertSame('#f5f3ef', $theme->backgroundColor);
        $this->assertNull($theme->backgroundPattern);
    }

    public function testRejectsNonPositiveStrokeWidth(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('strokeWidth');

        new Theme('#fff', '#eee', '#333', '#111', '#666', ['#00f'], 'sans-serif', 14.0, 8.0, 0.0);
    }

    public function testRejectsEmptyAccentColors(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('accentColors');

        new Theme('#fff', '#eee', '#333', '#111', '#666', [], 'sans-serif', 14.0, 8.0);
    }

    public function testRejectsNonPositiveFontSize(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('fontSize');

        new Theme('#fff', '#eee', '#333', '#111', '#666', ['#00f'], 'sans-serif', 0.0, 8.0);
    }

    public function testRejectsNonPositiveSpacingUnit(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('spacingUnit');

        new Theme('#fff', '#eee', '#333', '#111', '#666', ['#00f'], 'sans-serif', 14.0, -1.0);
    }

    public function testAcceptsOptionalMinimumNodeSize(): void
    {
        $theme = new Theme(
            '#fff',
            '#eee',
            '#333',
            '#111',
            '#666',
            ['#00f'],
            'sans-serif',
            14.0,
            8.0,
            minNodeWidth: 100.0,
            minNodeHeight: 88.0,
        );

        $this->assertSame(100.0, $theme->minNodeWidth);
        $this->assertSame(88.0, $theme->minNodeHeight);
    }

    public function testRejectsNonPositiveMinimumNodeWidth(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('minNodeWidth');

        new Theme('#fff', '#eee', '#333', '#111', '#666', ['#00f'], 'sans-serif', 14.0, 8.0, minNodeWidth: 0.0);
    }

    public function testRejectsNonPositiveMinimumNodeHeight(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('minNodeHeight');

        new Theme('#fff', '#eee', '#333', '#111', '#666', ['#00f'], 'sans-serif', 14.0, 8.0, minNodeHeight: -1.0);
    }

    public function testEachWithMethodChangesOneSettingAndKeepsTheRest(): void
    {
        $pattern = new BackgroundPattern(PatternKind::Dots, '#cccccc');
        $theme = Theme::dark()
            ->withBackgroundColor('#000000')
            ->withNodeFillColor('#101010')
            ->withNodeStrokeColor('#202020')
            ->withEdgeColor('#303030')
            ->withTextColor('#fafafa')
            ->withMutedTextColor('#a0a0a0')
            ->withAccentColors(['#e64980', '#4dabf7'])
            ->withSpacingUnit(10.0)
            ->withStrokeWidth(2.0)
            ->withMinNodeSize(120.0, 40.0)
            ->withBackgroundPattern($pattern);

        $this->assertSame('#000000', $theme->backgroundColor);
        $this->assertSame('#101010', $theme->nodeFillColor);
        $this->assertSame('#202020', $theme->nodeStrokeColor);
        $this->assertSame('#303030', $theme->edgeColor);
        $this->assertSame('#fafafa', $theme->textColor);
        $this->assertSame('#a0a0a0', $theme->mutedTextColor);
        $this->assertSame(['#e64980', '#4dabf7'], $theme->accentColors);
        $this->assertSame(10.0, $theme->spacingUnit);
        $this->assertSame(2.0, $theme->strokeWidth);
        $this->assertSame(120.0, $theme->minNodeWidth);
        $this->assertSame(40.0, $theme->minNodeHeight);
        $this->assertSame($pattern, $theme->backgroundPattern);
        $this->assertSame(Theme::dark()->fontFamily, $theme->fontFamily);
        $this->assertSame(Theme::dark()->fontSize, $theme->fontSize);
    }

    public function testAWithMethodLeavesTheOriginalThemeUnchanged(): void
    {
        $dark = Theme::dark();
        $pink = $dark->withAccentColors(['#e64980']);

        $this->assertNotSame($dark, $pink);
        $this->assertEquals(Theme::dark(), $dark);
    }

    public function testWithFontKeepsTheSizeUnlessOneIsGiven(): void
    {
        $theme = Theme::default()->withFont('Inter, sans-serif');

        $this->assertSame('Inter, sans-serif', $theme->fontFamily);
        $this->assertSame(14.0, $theme->fontSize);
        $this->assertSame(16.0, $theme->withFont('Inter', 16.0)->fontSize);
        $this->assertSame(12.0, $theme->withFontSize(12.0)->fontSize);
        $this->assertSame('Inter, sans-serif', $theme->withFontSize(12.0)->fontFamily);
    }

    public function testNullDropsTheMinimumNodeSizeAndTheBackgroundPattern(): void
    {
        $theme = Theme::blueprint()->withMinNodeSize(100.0, 50.0)->withMinNodeSize(null, null)->withBackgroundPattern(null);

        $this->assertNull($theme->minNodeWidth);
        $this->assertNull($theme->minNodeHeight);
        $this->assertNull($theme->backgroundPattern);
    }

    /**
     * @param \Closure(Theme): Theme $change
     */
    #[DataProvider('invalidChanges')]
    public function testAWithMethodChecksItsValueLikeTheConstructor(\Closure $change, string $setting): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage($setting);

        $change(Theme::default());
    }

    /**
     * @return iterable<string, array{\Closure(Theme): Theme, string}>
     */
    public static function invalidChanges(): iterable
    {
        yield 'no accent color' => [static fn (Theme $theme): Theme => $theme->withAccentColors([]), 'accentColors'];
        yield 'zero font size' => [static fn (Theme $theme): Theme => $theme->withFontSize(0.0), 'fontSize'];
        yield 'negative font size with a family' => [static fn (Theme $theme): Theme => $theme->withFont('Inter', -1.0), 'fontSize'];
        yield 'zero spacing unit' => [static fn (Theme $theme): Theme => $theme->withSpacingUnit(0.0), 'spacingUnit'];
        yield 'blank edge color' => [static fn (Theme $theme): Theme => $theme->withEdgeColor('  '), 'edgeColor'];
        yield 'zero stroke width' => [static fn (Theme $theme): Theme => $theme->withStrokeWidth(0.0), 'strokeWidth'];
        yield 'zero minimum width' => [static fn (Theme $theme): Theme => $theme->withMinNodeSize(0.0, null), 'minNodeWidth'];
        yield 'negative minimum height' => [static fn (Theme $theme): Theme => $theme->withMinNodeSize(null, -4.0), 'minNodeHeight'];
    }
}
