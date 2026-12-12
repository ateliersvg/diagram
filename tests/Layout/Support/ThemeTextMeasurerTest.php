<?php

declare(strict_types=1);

namespace Atelier\Diagram\Tests\Layout\Support;

use Atelier\Diagram\Diagram;
use Atelier\Diagram\Flow\Flowchart;
use Atelier\Diagram\Layout\Flow\FlowchartLayoutEngine;
use Atelier\Diagram\Layout\Support\ThemeTextMeasurer;
use Atelier\Diagram\Layout\Timeline\TimelineLayoutEngine;
use Atelier\Diagram\Scene\RectNode;
use Atelier\Diagram\Scene\TextNode;
use Atelier\Diagram\Theme\Theme;
use Atelier\Diagram\Timeline\TimelineDiagram;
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
        yield 'an ideograph of the supplementary planes' => ['𠮷', 1.0];
        yield 'a subdivision flag spelled with tags' => ["\u{1F3F4}\u{E0067}\u{E0062}\u{E0065}\u{E006E}\u{E0067}\u{E007F}", 1.15];
        yield 'a keycap' => ["1\u{FE0F}\u{20E3}", 1.15];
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

    public function testCombiningMarksAddNoWidth(): void
    {
        $measurer = new ThemeTextMeasurer();

        $this->assertSame($measurer->measureLine('e', 14.0)->width, $measurer->measureLine("e\u{0301}\u{0302}\u{20DD}", 14.0)->width);
    }

    public function testALineMayBreakBetweenTwoWideGlyphsButNotBeforeClosingPunctuation(): void
    {
        $measurer = new ThemeTextMeasurer();

        $this->assertSame(['グーグル検索', 'エンジンの拡', '張とアジア市', '場への進出'], $measurer->wrap('グーグル検索エンジンの拡張とアジア市場への進出', 60.0, 10.0)->lines);
        $this->assertSame(['検索エンジ', 'ン。アジア市', '場 hello', 'world'], $measurer->wrap('検索エンジン。アジア市場 hello world', 60.0, 10.0)->lines);
        $this->assertSame(['漢字', '日本語の文章', 'です'], $measurer->wrap("漢字\n日本語の文章です", 60.0, 10.0)->lines);
        $this->assertSame(['Superlong', 'word漢', '字'], $measurer->wrap('Superlongword漢字', 50.0, 10.0, breakWords: true)->lines);
        $this->assertSame(['漢字漢字', '漢'], $measurer->wrap('  漢字漢字 漢', 50.0, 10.0)->lines);

        $block = $measurer->wrap('漢字漢字', 25.0, 10.0, 1.5);
        $this->assertSame(['漢字', '漢字'], $block->lines);
        $this->assertSame(20.0, $block->width);
        $this->assertSame(30.0, $block->height);
        $this->assertSame($block->firstBaseline + 15.0, $block->lastBaseline);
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

    public function testAFlowchartNodeAndATimelineCardWrapACjkSentence(): void
    {
        $theme = Theme::default();
        $sentence = 'グーグル検索エンジンの拡張とアジア市場への進出';
        $flowchart = Diagram::fromMermaid("flowchart LR\n  A[{$sentence}] --> B[用户登录]\n")->getModel();
        $timeline = Diagram::fromMermaid("timeline\n    2004 : {$sentence}\n")->getModel();
        \assert($flowchart instanceof Flowchart && $timeline instanceof TimelineDiagram);

        foreach ([(new FlowchartLayoutEngine())->layout($flowchart, $theme), (new TimelineLayoutEngine())->layout($timeline, $theme)] as $scene) {
            $lines = array_values(array_filter($scene->nodes, static fn ($node): bool => $node instanceof TextNode && '' !== $node->text && str_contains($sentence, $node->text) && mb_strlen($node->text) > 2));
            $this->assertGreaterThan(1, \count($lines));
            $this->assertSame($sentence, implode('', array_map(static fn (TextNode $line): string => $line->text, $lines)));
            $box = array_values(array_filter($scene->nodes, static fn ($node): bool => $node instanceof RectNode && $node->x < $lines[0]->x && $lines[0]->x < $node->x + $node->width && $node->y < $lines[0]->y && $lines[0]->y < $node->y + $node->height));
            $box = $box[\count($box) - 1];
            foreach ($lines as $line) {
                $half = ThemeTextMeasurer::for($theme)->measureLine($line->text, $line->style->fontSize, $line->style->fontWeight)->width / 2.0;
                $this->assertGreaterThanOrEqual($box->x, $line->x - $half);
                $this->assertLessThanOrEqual($box->x + $box->width, $line->x + $half);
            }
        }
    }
}
