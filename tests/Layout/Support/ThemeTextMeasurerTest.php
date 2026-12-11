<?php

declare(strict_types=1);

namespace Atelier\Diagram\Tests\Layout\Support;

use Atelier\Diagram\Layout\Support\ThemeTextMeasurer;
use Atelier\Diagram\Theme\Theme;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ThemeTextMeasurer::class)]
final class ThemeTextMeasurerTest extends TestCase
{
    public function testBlueprintUsesTheFullMonospaceAdvanceForNarrowCharacters(): void
    {
        $theme = Theme::blueprint();
        $metrics = ThemeTextMeasurer::for($theme)->measureLine('iiiiiiii', $theme->fontSize);

        $this->assertGreaterThanOrEqual(8 * $theme->fontSize * 0.64, $metrics->width);
    }

    public function testBlueprintWrapsUsingMonospaceAdvances(): void
    {
        $theme = Theme::blueprint();
        $measurer = ThemeTextMeasurer::for($theme);
        $block = $measurer->wrap('iiii iiii', 5 * $theme->fontSize * 0.64, $theme->fontSize);

        $this->assertSame(['iiii', 'iiii'], $block->lines);
    }

    public function testProportionalThemesKeepProportionalMetrics(): void
    {
        $theme = Theme::default();
        $metrics = ThemeTextMeasurer::for($theme)->measureLine('iiiiiiii', $theme->fontSize);

        $this->assertLessThan(8 * $theme->fontSize * 0.5, $metrics->width);
    }

    public function testWrapBreaksAtEachNewlineBeforeItWraps(): void
    {
        $measurer = new ThemeTextMeasurer();
        $block = $measurer->wrap("one two\n\nthree", 30.0, 14.0, 1.5);

        $this->assertSame(['one', 'two', '', 'three'], $block->lines);
        $this->assertSame(4 * 14.0 * 1.5, $block->height);
        $this->assertSame($measurer->measureLine('three', 14.0)->width, $block->width);
        $this->assertSame($measurer->measureLine('M', 14.0)->ascent, $block->firstBaseline);
        $this->assertSame($block->firstBaseline + 3 * 14.0 * 1.5, $block->lastBaseline);
    }

    public function testWrapWithoutNewlineIsTheGreedyWrap(): void
    {
        $measurer = new ThemeTextMeasurer();

        $this->assertSame(['one two'], $measurer->wrap('one two', \PHP_FLOAT_MAX, 14.0)->lines);
        $this->assertSame([], $measurer->wrap("\n", 100.0, 14.0)->lines);
        $this->assertSame([], $measurer->wrap("a\nb", 0.0, 14.0)->lines);
    }
}
