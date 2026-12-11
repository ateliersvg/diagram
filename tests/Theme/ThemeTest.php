<?php

declare(strict_types=1);

namespace Atelier\Diagram\Tests\Theme;

use Atelier\Diagram\Exception\InvalidArgumentException;
use Atelier\Diagram\Scene\BackgroundPattern;
use Atelier\Diagram\Scene\PatternKind;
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
        $this->assertSame(15.0, $theme->fontSize);
        $this->assertSame(9.0, $theme->spacingUnit);
        $this->assertSame(1.8, $theme->strokeWidth);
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
        yield 'zero stroke width' => [static fn (Theme $theme): Theme => $theme->withStrokeWidth(0.0), 'strokeWidth'];
        yield 'zero minimum width' => [static fn (Theme $theme): Theme => $theme->withMinNodeSize(0.0, null), 'minNodeWidth'];
        yield 'negative minimum height' => [static fn (Theme $theme): Theme => $theme->withMinNodeSize(null, -4.0), 'minNodeHeight'];
    }
}
