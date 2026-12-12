<?php

declare(strict_types=1);

namespace Atelier\Diagram\Tests\Layout\Support;

use Atelier\Diagram\Diagram;
use Atelier\Diagram\Flow\Flowchart;
use Atelier\Diagram\Layout\Flow\FlowchartLayoutEngine;
use Atelier\Diagram\Layout\Support\ThemeTextMeasurer;
use Atelier\Diagram\Scene\RectNode;
use Atelier\Diagram\Scene\TextNode;
use Atelier\Diagram\Theme\Theme;
use Atelier\Layout\Text\FontWeight;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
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

    /**
     * @return iterable<string, array{string, float}>
     */
    public static function glyphsOfAKnownWidth(): iterable
    {
        yield 'Han' => ['用户登录', 4.0];
        yield 'kana' => ['テスト', 3.0];
        yield 'Hangul' => ['한국어', 3.0];
        yield 'fullwidth forms' => ['ＡＢ', 2.0];
        yield 'an emoji' => ['🚀', 1.15];
        yield 'a symbol drawn as an emoji' => ['☕', 1.15];
        yield 'with its variation selector' => ["\u{2764}\u{FE0F}", 1.15];
        yield 'with a skin tone' => ["\u{1F44D}\u{1F3FD}", 1.15];
        yield 'joined into one glyph' => ["\u{1F469}\u{200D}\u{1F4BB}", 1.15];
    }

    #[DataProvider('glyphsOfAKnownWidth')]
    public function testWideGlyphsAndEmojiAreMeasuredAsFontsDrawThem(string $text, float $ems): void
    {
        foreach ([Theme::default(), Theme::blueprint()] as $theme) {
            $measurer = ThemeTextMeasurer::for($theme);

            $this->assertEqualsWithDelta($ems * $theme->fontSize, $measurer->measureLine($text, $theme->fontSize)->width, 0.001);
            $this->assertEqualsWithDelta($ems * $theme->fontSize, $measurer->measureLine($text, $theme->fontSize, FontWeight::Bold)->width, 0.001);
        }
    }

    public function testMixedTextAddsTheWideGlyphsToTheRest(): void
    {
        $theme = Theme::default();
        $measurer = ThemeTextMeasurer::for($theme);

        $this->assertEqualsWithDelta(
            $measurer->measureLine('Plan  done', 14.0)->width + 3.15 * 14.0,
            $measurer->measureLine('Plan 計画 done🎉', 14.0)->width,
            0.001,
        );
    }

    public function testAFlowchartNodeHoldsItsCjkAndEmojiLabel(): void
    {
        $theme = Theme::default();
        $flowchart = Diagram::fromMermaid("flowchart LR\n  A[用户登录系统管理平台入口] --> B[🚀🚀🚀🚀🚀🚀 发布新版本]\n")->getModel();
        \assert($flowchart instanceof Flowchart);
        $scene = (new FlowchartLayoutEngine())->layout($flowchart, $theme);
        $rects = array_values(array_filter($scene->nodes, static fn ($node): bool => $node instanceof RectNode));

        foreach (['用户登录系统管理平台入口' => 12.0, '🚀🚀🚀🚀🚀🚀 发布新版本' => 12.2] as $label => $ems) {
            $text = array_values(array_filter($scene->nodes, static fn ($node): bool => $node instanceof TextNode && $label === $node->text))[0];
            $box = array_values(array_filter($rects, static fn (RectNode $rect): bool => $rect->x < $text->x && $text->x < $rect->x + $rect->width))[0];
            $this->assertGreaterThanOrEqual($ems * $theme->fontSize, $box->width, $label);
        }
    }
}
