<?php

declare(strict_types=1);

namespace Atelier\Diagram\Tests\Gantt;

use Atelier\Diagram\Diagram;
use Atelier\Diagram\Gantt\GanttChart;
use Atelier\Diagram\Gantt\GanttChartBuilder;
use Atelier\Diagram\Gantt\GanttTag;
use Atelier\Diagram\Layout\Gantt\GanttLayoutEngine;
use Atelier\Diagram\Layout\Support\ThemeTextMeasurer;
use Atelier\Diagram\Model\LineStyle;
use Atelier\Diagram\Scene\LineNode;
use Atelier\Diagram\Scene\PathNode;
use Atelier\Diagram\Scene\RectNode;
use Atelier\Diagram\Scene\Scene;
use Atelier\Diagram\Scene\Style\TextAnchor;
use Atelier\Diagram\Scene\TextNode;
use Atelier\Diagram\Theme\Contrast;
use Atelier\Diagram\Theme\Theme;
use Atelier\Layout\Text\FontWeight;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(GanttLayoutEngine::class)]
#[CoversClass(GanttChartBuilder::class)]
final class GanttLayoutEngineTest extends TestCase
{
    public function testEachTaskIsABarOnItsRowInItsSectionColor(): void
    {
        $theme = Theme::default();
        $scene = $this->layout((new GanttChartBuilder())
            ->section('Design')
            ->task('Research and interviews', '2026-01-05', '20d')
            ->task('Prototype', null, '10d', tags: [GanttTag::Active])
            ->section('Build')
            ->task('Done', null, '10d', tags: [GanttTag::Done])
            ->task('Critical path', null, '20d', tags: [GanttTag::Crit])
            ->task('Ship', null, '0d', tags: [GanttTag::Milestone]));

        $bars = array_values(array_filter($scene->nodes, static fn ($node): bool => $node instanceof RectNode && $node->cornerRadius > 0.0));
        $this->assertCount(5, $bars);
        [$research, $prototype, $done, $ring, $critical] = $bars;
        $this->assertSame([$theme->accentColors[0], $theme->accentColors[0]], [$research->style->fill, $research->style->stroke]);
        $this->assertSame([$theme->nodeFillColor, $theme->accentColors[0]], [$prototype->style->fill, $prototype->style->stroke]);
        $this->assertSame([$theme->accentColors[1], LineStyle::Dashed], [$done->style->stroke, $done->style->lineStyle]);
        $this->assertSame([$theme->accentColors[1], $theme->accentColors[1]], [$critical->style->fill, $critical->style->stroke]);
        $this->assertSame([null, $theme->textColor], [$ring->style->fill, $ring->style->stroke]);
        $this->assertEqualsWithDelta($research->x + $research->width, $prototype->x, 1e-9, 'The prototype starts when the research ends.');
        $this->assertGreaterThan($research->y, $prototype->y);
        $this->assertEqualsWithDelta(2.0 * $prototype->width, $research->width, 1e-9);

        $diamonds = array_values(array_filter($scene->nodes, static fn ($node): bool => $node instanceof PathNode));
        $this->assertCount(1, $diamonds);
        $this->assertStringStartsWith('M ', $diamonds[0]->data);

        $research = $this->text($scene, 'Research and interviews');
        $this->assertSame([TextAnchor::Middle, $theme->backgroundColor], [$research->style->anchor, $research->style->fill]);
        $ship = $this->text($scene, 'Ship');
        $this->assertSame([TextAnchor::Start, $theme->textColor], [$ship->style->anchor, $ship->style->fill]);
        $this->assertSame(FontWeight::Bold, $this->text($scene, 'Design')->style->fontWeight);
        $this->assertSame('2026-01-11', $scene->nodes[array_key_first(array_filter($scene->nodes, static fn ($node): bool => $node instanceof TextNode && str_starts_with($node->text, '2026')))]->text);
    }

    public function testALabelTooWideForItsBarSitsToTheRightAndWidensTheCanvas(): void
    {
        $short = $this->layout((new GanttChartBuilder())->task('A', '2026-01-05', '10d')->task('B', null, '1d'));
        $long = $this->layout((new GanttChartBuilder())->task('A', '2026-01-05', '10d')->task('A label far too long to fit inside its bar', null, '1d'));

        $this->assertSame(TextAnchor::Start, $this->text($long, 'A label far too long to fit inside its bar')->style->anchor);
        $this->assertGreaterThan($short->width, $long->width);
    }

    public function testTheBuilderWrapsTheChartReadyToRender(): void
    {
        $this->assertStringContainsString('<svg', (new GanttChartBuilder())->task('A', '2026-01-05', '1d')->diagram()->toSvg());
    }

    public function testAChartWithoutSectionsHasNoNameColumn(): void
    {
        $scene = $this->layout((new GanttChartBuilder())->task('A', '2026-01-05', '10d'));
        $band = array_values(array_filter($scene->nodes, static fn ($node): bool => $node instanceof RectNode && 0.0 === $node->cornerRadius))[0];
        $axis = array_values(array_filter($scene->nodes, static fn ($node): bool => $node instanceof LineNode))[0];

        $this->assertSame(3.0 * Theme::default()->spacingUnit, $band->x);
        $this->assertLessThan($axis->x1, $band->x, 'The axis keeps half a tick label clear of the edge.');
    }

    public function testAChartThatStartsAndEndsAtOnceSpansADay(): void
    {
        $scene = $this->layout((new GanttChartBuilder())->title('A long title wider than the chart itself, by quite some way indeed')->task('Launch', '2026-01-05', '0d', tags: [GanttTag::Milestone]));

        $this->assertSame('A long title wider than the chart itself, by quite some way indeed', $scene->title);
        $this->assertCount(1, array_filter($scene->nodes, static fn ($node): bool => $node instanceof PathNode));
        $this->assertGreaterThan(64.0 * Theme::default()->spacingUnit, $scene->width);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function crowdedAxes(): iterable
    {
        yield 'twenty days' => ["gantt\n    dateFormat YYYY-MM-DD\n    section A\n    One :2014-01-06, 10d\n    Two :2014-01-16, 10d\n"];
        yield 'a quarter hour over six hours' => ["gantt\n    dateFormat YYYY-MM-DD HH:mm\n    axisFormat %H:%M\n    tickInterval 15minute\n    section A\n    Standup :2024-01-01 09:00, 15m\n    Meetings :2024-01-01 14:00, 90m\n"];
        yield 'a minute over a day' => ["gantt\n    dateFormat YYYY-MM-DD HH:mm\n    axisFormat %H:%M\n    tickInterval 1minute\n    section A\n    Day :2024-01-01 00:00, 1d\n"];
    }

    #[DataProvider('crowdedAxes')]
    public function testTickLabelsNeverOverlap(string $source): void
    {
        foreach ([Theme::default(), Theme::blueprint()] as $theme) {
            $labels = $this->tickLabels($source, $theme);
            $measurer = ThemeTextMeasurer::for($theme);
            $this->assertGreaterThan(1, \count($labels));
            for ($index = 1; $index < \count($labels); ++$index) {
                [$before, $after] = [$labels[$index - 1], $labels[$index]];
                $room = ($measurer->measureLine($before->text, $before->style->fontSize)->width + $measurer->measureLine($after->text, $after->style->fontSize)->width) / 2.0;
                $this->assertGreaterThanOrEqual($room + $theme->spacingUnit, $after->x - $before->x, \sprintf('"%s" and "%s" overlap.', $before->text, $after->text));
            }
        }
    }

    public function testAnAxisWithoutAFormatWritesTheHoursOfADayAndNeverALabelTwice(): void
    {
        $labels = array_map(static fn (TextNode $node): string => $node->text, $this->tickLabels("gantt\n    dateFormat YYYY-MM-DD\n    section S\n    Only one :2024-01-01, 1d\n", Theme::default()));

        $this->assertSame(['2024-01-01', '03:00', '06:00', '09:00', '12:00', '15:00', '18:00', '21:00', '2024-01-02'], $labels);
    }

    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function axesWithoutAFormat(): iterable
    {
        yield 'hourly ticks over a week' => ['tickInterval 1hour', '2024-01-01 00:00', '7d'];
        yield 'six-hour ticks over two months' => ['tickInterval 6hour', '2024-01-01 00:00', '60d'];
        yield 'hourly ticks over 400 days' => ['tickInterval 1hour', '2024-01-01 00:00', '400d'];
        yield 'quarter hours over three days' => ['tickInterval 15minute', '2024-01-01 00:00', '3d'];
        yield 'a morning' => ['', '2024-01-01 09:00', '3h'];
        yield 'across midnight' => ['', '2024-01-01 14:00', '20h'];
        yield 'thirty seconds' => ['', '2024-01-01 09:00:00', '30s'];
    }

    /**
     * A label names its tick: its date, its time, or both, and a time
     * alone only after a label of the same day.
     */
    #[DataProvider('axesWithoutAFormat')]
    public function testEveryLabelOfAnAxisWithoutAFormatSaysWhenItsTickIs(string $interval, string $start, string $duration): void
    {
        $theme = Theme::default();
        $seconds = str_contains($start, ':00:00') && 2 === substr_count($start, ':');
        $source = "gantt\n    dateFormat YYYY-MM-DD HH:mm".($seconds ? ':ss' : '')."\n    {$interval}\n    section S\n    Task :{$start}, {$duration}\n";
        $scene = $this->scene($source, $theme);
        [$left, $right, $axisY] = $this->axis($scene);
        $first = (new \DateTimeImmutable($start.' UTC'))->getTimestamp();
        $last = (new \DateTimeImmutable($start.' UTC'))->modify('+'.((int) $duration).' '.['d' => 'day', 'h' => 'hour', 's' => 'second'][substr($duration, -1)])->getTimestamp();
        $labels = array_values(array_filter($scene->nodes, static fn ($node): bool => $node instanceof TextNode && $node->y > $axisY));

        $this->assertGreaterThanOrEqual(2, \count($labels));
        $day = null;
        foreach ($labels as $label) {
            $tick = (int) round($first + ($label->x - $left) / ($right - $left) * ($last - $first));
            $parts = explode(' ', $label->text);
            if (1 === preg_match('/^\d{4}-\d{2}-\d{2}$/', $parts[0])) {
                $this->assertSame(gmdate('Y-m-d', $tick), array_shift($parts), $label->text);
            } else {
                $this->assertSame(gmdate('Y-m-d', $tick), $day, $label->text.' writes no date, yet its day has none before it.');
            }
            if ([] !== $parts) {
                $this->assertSame(substr(gmdate('H:i:s', $tick), 0, \strlen($parts[0])), $parts[0], $label->text);
            }
            $day = gmdate('Y-m-d', $tick);
        }
    }

    public function testAMonthOfDailyTicksKeepsThePlotWidthAndThinsItsLabels(): void
    {
        $theme = Theme::default();
        $source = "gantt\n    dateFormat YYYY-MM-DD\n    tickInterval 1day\n";
        foreach (range(1, 12) as $index) {
            $source .= "    section Section {$index}\n    Task {$index} :2024-01-".\sprintf('%02d', 2 * $index).", 2d\n";
        }

        [$left, $right] = $this->axis($this->scene($source, $theme));

        $this->assertEqualsWithDelta(64.0 * $theme->spacingUnit, $right - $left, 0.01);
    }

    public function testThePlotWidensWhenFewerThanFiveLabelsWouldBeLeftButNoFurtherThan96Units(): void
    {
        $theme = Theme::default();
        $wide = "gantt\n    dateFormat YYYY-MM-DD\n    axisFormat %A %d %B %Y\n    tickInterval 1day\n    section S\n    Task :2024-01-01, 7d\n";
        $some = "gantt\n    dateFormat YYYY-MM-DD\n    axisFormat %d %B %Y\n    tickInterval 1day\n    section S\n    Task :2024-01-01, 5d\n";

        [$left, $right] = $this->axis($this->scene($wide, $theme));
        $this->assertEqualsWithDelta(96.0 * $theme->spacingUnit, $right - $left, 0.01);
        [$left, $right] = $this->axis($this->scene($some, $theme));
        $this->assertGreaterThan(64.0 * $theme->spacingUnit, $right - $left);
        $this->assertLessThan(96.0 * $theme->spacingUnit, $right - $left);
        $this->assertCount(6, $this->tickLabels($some, $theme));
    }

    /**
     * Hourly ticks over a week stand half a spacing unit apart: a grid line
     * at each would hatch the plot, so only the labelled ones keep theirs,
     * and the dates go on midnights though the chart starts at 08:00.
     */
    public function testTicksTooCloseForAGridLineEachKeepOnlyTheLinesOfTheirLabels(): void
    {
        $theme = Theme::default();
        $source = "gantt\n    dateFormat YYYY-MM-DD HH:mm\n    tickInterval 1hour\n    section S\n    One :one, 2026-03-02 08:00, 70h\n    Two :after one, 94h\n";
        $scene = $this->scene($source, $theme);
        [$left, $right] = $this->axis($scene);
        $grid = array_map(static fn (LineNode $line): float => $line->x1, array_values(array_filter($scene->nodes, static fn ($node): bool => $node instanceof LineNode && null !== $node->style->opacity)));
        $labels = $this->tickLabels($source, $theme);
        $first = (new \DateTimeImmutable('2026-03-02 08:00 UTC'))->getTimestamp();
        $last = $first + 164 * 3_600;

        $this->assertSame(array_map(static fn (TextNode $label): float => $label->x, $labels), $grid);
        for ($index = 1; $index < \count($grid); ++$index) {
            $this->assertGreaterThanOrEqual(2.0 * $theme->spacingUnit, $grid[$index] - $grid[$index - 1]);
        }
        $this->assertSame(['2026-03-03', '2026-03-04', '2026-03-05', '2026-03-06', '2026-03-07', '2026-03-08', '2026-03-09'], array_map(static fn (TextNode $label): string => $label->text, $labels));
        foreach ($labels as $label) {
            $tick = (int) round($first + ($label->x - $left) / ($right - $left) * ($last - $first));
            $this->assertSame($label->text.' 00:00', gmdate('Y-m-d H:i', $tick));
        }
    }

    public function testAFormatCoarserThanTheTicksWritesEachLabelOnceAndKeepsEveryGridLine(): void
    {
        $source = "gantt\n    dateFormat YYYY-MM-DD\n    axisFormat %Y-%m\n    section S\n    Long :2024-01-20, 30d\n";

        $labels = array_map(static fn (TextNode $node): string => $node->text, $this->tickLabels($source, Theme::default()));
        $grid = array_filter($this->scene($source, Theme::default())->nodes, static fn ($node): bool => $node instanceof LineNode && null !== $node->style->opacity);

        $this->assertSame(['2024-01', '2024-02'], $labels);
        $this->assertGreaterThan(2, \count($grid));
    }

    public function testSectionBandsReachTheLabelsWrittenPastThePlot(): void
    {
        $scene = $this->scene("gantt\n    dateFormat YYYY-MM-DD\n    section Short\n    A :2024-01-01, 10d\n    A milestone with a long label :milestone, 2024-01-11, 0d\n    section Next\n    B :2024-01-01, 2d\n", Theme::default());
        $measurer = ThemeTextMeasurer::for(Theme::default());
        $label = $this->text($scene, 'A milestone with a long label');
        $bands = array_values(array_filter($scene->nodes, static fn ($node): bool => $node instanceof RectNode && 0.0 === $node->cornerRadius));

        $this->assertCount(2, $bands);
        foreach ($bands as $band) {
            $this->assertGreaterThanOrEqual($label->x + $measurer->measureLine($label->text, $label->style->fontSize)->width, $band->x + $band->width);
        }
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
    public function testDoneAndCriticalTasksReadWithoutColorAndKeepTheirSection(Theme $theme): void
    {
        $scene = $this->scene("gantt\n    dateFormat YYYY-MM-DD\n    section A\n    Plain :2024-01-01, 10d\n    Finished :done, 2024-01-01, 10d\n    Urgent :crit, 2024-01-01, 10d\n    Gate :crit, milestone, 2024-01-11, 0d\n", $theme);
        $rects = array_values(array_filter($scene->nodes, static fn ($node): bool => $node instanceof RectNode && $node->cornerRadius > 0.0));
        [$plain, $done, $ring, $urgent] = $rects;
        $diamonds = array_values(array_filter($scene->nodes, static fn ($node): bool => $node instanceof PathNode));

        $this->assertCount(4, $rects);
        $this->assertSame([LineStyle::Solid, LineStyle::Dashed], [$plain->style->lineStyle, $done->style->lineStyle]);
        $this->assertSame($plain->style->stroke, $done->style->stroke, 'A done bar keeps its section color.');
        $this->assertNotSame($plain->style->fill, $done->style->fill);
        $this->assertNull($done->style->opacity, 'A done bar is opaque: grid lines do not show through it.');
        $this->assertGreaterThanOrEqual(4.5, Contrast::ratio($this->text($scene, 'Finished')->style->fill, (string) $done->style->fill));
        // The ring sits a gap away around the bar, in the text color, whatever the bar color.
        $this->assertSame($theme->textColor, $ring->style->stroke);
        $this->assertLessThan($urgent->x, $ring->x);
        $this->assertGreaterThan($urgent->x + $urgent->width, $ring->x + $ring->width);
        $this->assertLessThan($urgent->y, $ring->y);
        $this->assertCount(2, $diamonds, 'A critical milestone is ringed too.');
        $this->assertSame($theme->textColor, $diamonds[0]->style->stroke);
    }

    public function testNeighbouringBandsDifferInStrengthAndCoverAPatternedCanvas(): void
    {
        $source = "gantt\n    dateFormat YYYY-MM-DD\n    section A\n    One :2024-01-01, 2d\n    section B\n    Two :2024-01-03, 2d\n";
        $theme = Theme::blueprint();
        $rects = array_values(array_filter($this->scene($source, $theme)->nodes, static fn ($node): bool => $node instanceof RectNode && 0.0 === $node->cornerRadius));
        [$cover, $first, $second] = $rects;

        $this->assertSame([$theme->backgroundColor, null], [$cover->style->fill, $cover->style->opacity]);
        $this->assertSame($first->y, $cover->y);
        $this->assertGreaterThanOrEqual($second->y + $second->height, $cover->y + $cover->height);
        $this->assertNotSame($first->style->opacity, $second->style->opacity);
        $this->assertCount(2, array_filter($this->scene($source, Theme::default())->nodes, static fn ($node): bool => $node instanceof RectNode && 0.0 === $node->cornerRadius), 'A plain canvas needs no cover.');
    }

    public function testSectionsPastTheAccentsKeepColorsOfTheirOwn(): void
    {
        $source = "gantt\n    dateFormat YYYY-MM-DD\n";
        foreach (range(1, 8) as $team) {
            $source .= "    section Team {$team}\n    Task {$team} :2024-02-0{$team}, 2d\n";
        }
        $bands = array_values(array_filter($this->scene($source, Theme::default())->nodes, static fn ($node): bool => $node instanceof RectNode && 0.0 === $node->cornerRadius));

        $this->assertCount(8, array_unique(array_map(static fn (RectNode $band): ?string => $band->style->fill, $bands)));
    }

    private function scene(string $source, Theme $theme): Scene
    {
        $chart = Diagram::fromMermaid($source)->getModel();
        \assert($chart instanceof GanttChart);

        return (new GanttLayoutEngine(ThemeTextMeasurer::for($theme)))->layout($chart, $theme);
    }

    /**
     * The tick labels under the axis, left to right.
     *
     * @return list<TextNode>
     */
    private function tickLabels(string $source, Theme $theme): array
    {
        $scene = $this->scene($source, $theme);
        $axis = array_values(array_filter($scene->nodes, static fn ($node): bool => $node instanceof LineNode && null === $node->style->opacity))[0];
        \assert($axis instanceof LineNode);

        return array_values(array_filter($scene->nodes, static fn ($node): bool => $node instanceof TextNode && $node->y > $axis->y1));
    }

    /**
     * The left and right ends of the axis line, and its height.
     *
     * @return array{float, float, float}
     */
    private function axis(Scene $scene): array
    {
        $axis = array_values(array_filter($scene->nodes, static fn ($node): bool => $node instanceof LineNode && null === $node->style->opacity))[0];
        \assert($axis instanceof LineNode);

        return [$axis->x1, $axis->x2, $axis->y1];
    }

    private function layout(GanttChartBuilder $builder): Scene
    {
        return (new GanttLayoutEngine())->layout($builder->build(), Theme::default());
    }

    private function text(Scene $scene, string $text): TextNode
    {
        foreach ($scene->nodes as $node) {
            if ($node instanceof TextNode && $node->text === $text) {
                return $node;
            }
        }
        $this->fail('No text '.$text);
    }
}
