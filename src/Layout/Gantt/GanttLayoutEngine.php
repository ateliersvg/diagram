<?php

declare(strict_types=1);

namespace Atelier\Diagram\Layout\Gantt;

use Atelier\Diagram\Gantt\GanttAxisFormat;
use Atelier\Diagram\Gantt\GanttChart;
use Atelier\Diagram\Gantt\GanttSchedule;
use Atelier\Diagram\Gantt\GanttTag;
use Atelier\Diagram\Gantt\GanttTask;
use Atelier\Diagram\Layout\Support\PathData;
use Atelier\Diagram\Layout\Support\SeriesColors;
use Atelier\Diagram\Layout\Support\ThemeTextMeasurer;
use Atelier\Diagram\Layout\Support\TitleArtist;
use Atelier\Diagram\Model\LineStyle;
use Atelier\Diagram\Scene\LineNode;
use Atelier\Diagram\Scene\NodeInterface;
use Atelier\Diagram\Scene\PathNode;
use Atelier\Diagram\Scene\RectNode;
use Atelier\Diagram\Scene\Scene;
use Atelier\Diagram\Scene\Style\ShapeStyle;
use Atelier\Diagram\Scene\Style\TextAnchor;
use Atelier\Diagram\Scene\Style\TextStyle;
use Atelier\Diagram\Scene\TextNode;
use Atelier\Diagram\Theme\Contrast;
use Atelier\Diagram\Theme\Theme;
use Atelier\Layout\Text\FontWeight;
use Atelier\Layout\Text\TextMeasurerInterface;
use Atelier\Layout\Text\TextMetrics;

/**
 * Gantt layout: one row per task, in source order, under a time axis that
 * spans the first start to the last end. Each section is a tinted band
 * named in a left column, its bars in the section's accent color; a done
 * task is faded with a dashed edge, an active one outlined, a critical one
 * ringed in the text color, and a milestone a diamond in the middle of its
 * time. A label sits inside its bar when it fits, to the right otherwise.
 * The axis writes its ticks with axisFormat, below grid lines across the
 * rows, and widens until its labels clear each other.
 */
final class GanttLayoutEngine
{
    /** Canvas margin, in theme spacing units. */
    private const float MARGIN_UNITS = 3.0;

    /**
     * Width of the time axis, in theme spacing units: at least this, more
     * when the tick labels need it, up to the maximum.
     */
    private const float PLOT_UNITS = 64.0;
    private const float MAX_PLOT_UNITS = 140.0;

    /** Least gap between two tick labels, in theme spacing units. */
    private const float TICK_GAP_UNITS = 2.0;

    /** Gap between a critical bar and the ring around it, in theme spacing units. */
    private const float CRITICAL_GAP_UNITS = 0.3;

    /** Height of a task row and of its bar, in theme spacing units. */
    private const float ROW_UNITS = 3.5;
    private const float BAR_UNITS = 2.4;

    /** A chart that starts and ends at once spans one day. */
    private const int DAY = 86_400_000;
    private const int EMPTY_SPAN = self::DAY;

    /** Opacity of a section band, every other one stronger, and of the section color in a done bar. */
    private const float BAND_OPACITY = 0.12;
    private const float ALTERNATE_BAND_OPACITY = 0.2;
    private const float DONE_OPACITY = 0.35;

    private readonly TitleArtist $titles;

    public function __construct(
        private readonly TextMeasurerInterface $textMeasurer = new ThemeTextMeasurer(),
    ) {
        $this->titles = new TitleArtist($this->textMeasurer);
    }

    public function layout(GanttChart $chart, Theme $theme): Scene
    {
        $su = $theme->spacingUnit;
        $margin = self::MARGIN_UNITS * $su;
        $row = self::ROW_UNITS * $su;
        $bar = self::BAR_UNITS * $su;
        $schedule = GanttSchedule::of($chart);
        $first = $schedule->first();
        $span = max($schedule->last() - $first, 0) ?: self::EMPTY_SPAN;

        $sectionStyle = new TextStyle($theme->fontFamily, $theme->fontSize, FontWeight::Bold, TextAnchor::Start, $theme->textColor);
        $gutter = 0.0;
        foreach ($chart->sections as $section) {
            if ('' !== $section->title) {
                $gutter = max($gutter, $this->textMeasurer->measureLine($section->title, $sectionStyle->fontSize, FontWeight::Bold)->width + 2.0 * $su);
            }
        }

        // A tick label is centered on its tick, so the axis keeps half the widest one clear of each edge.
        $tickStyle = new TextStyle($theme->fontFamily, 0.85 * $theme->fontSize, FontWeight::Normal, TextAnchor::Middle, $theme->mutedTextColor);
        [$ticks, $labels, $plotWidth] = $this->axis($chart, $first, $span, $tickStyle->fontSize, $su);
        $half = 0.0;
        foreach ($labels as $metrics) {
            $half = max($half, $metrics->width / 2.0);
        }

        $titleHeight = $this->titles->blockHeight($chart->title, $theme);
        $top = $margin + $titleHeight;
        $plotLeft = max($margin + $gutter, 0.5 * $margin + $half);
        $x = static fn (int $time): float => $plotLeft + ($time - $first) / $span * $plotWidth;
        $rows = \count($schedule->tasks);
        $axisY = $top + $rows * $row + 0.5 * $su;

        /** @var list<NodeInterface> $bars */
        $bars = [];
        /** @var list<NodeInterface> $texts */
        $texts = [];
        /** @var list<array{float, float, string, float}> $sections top, height, color and opacity of each band */
        $sections = [];
        $right = $plotLeft + $plotWidth + max(0.0, $half - 0.5 * $margin);
        $labelSize = 0.9 * $theme->fontSize;
        $position = 0;
        $colors = SeriesColors::of($theme, \count($chart->sections));
        foreach ($chart->sections as $sectionIndex => $section) {
            $color = $colors[$sectionIndex];
            // Neighbouring bands alternate in strength, so they stay apart when two accents look alike.
            $bandOpacity = 0 === $sectionIndex % 2 ? self::BAND_OPACITY : self::ALTERNATE_BAND_OPACITY;
            $band = Contrast::over($color, $bandOpacity, $theme->backgroundColor);
            $bandTop = $top + $position * $row;
            $bandHeight = \count($section->tasks) * $row;
            $sections[] = [$bandTop, $bandHeight, $color, $bandOpacity];
            if ('' !== $section->title) {
                $metrics = $this->textMeasurer->measureLine($section->title, $sectionStyle->fontSize, FontWeight::Bold);
                $texts[] = new TextNode($margin + $su, $bandTop + ($bandHeight - $metrics->height) / 2.0 + $metrics->ascent, $section->title, $sectionStyle);
            }

            foreach ($section->tasks as $task) {
                $start = $x($schedule->starts[$position]);
                $end = $x($schedule->ends[$position]);
                $center = $top + $position * $row + $row / 2.0;
                [$style, $inkInside] = $this->barStyle($task, $color, $band, $theme);
                $metrics = $this->textMeasurer->measureLine($task->label, $labelSize);
                $critical = $task->has(GanttTag::Crit);
                // A critical task is ringed in the text color, a background gap away from its bar.
                $gap = self::CRITICAL_GAP_UNITS * $su;
                $ring = new ShapeStyle(null, $theme->textColor, 1.5 * $theme->strokeWidth);

                if ($task->has(GanttTag::Milestone)) {
                    $middle = ($start + $end) / 2.0;
                    $radius = $bar / 2.0;
                    if ($critical) {
                        $bars[] = new PathNode(self::diamond($middle, $center, $radius + 1.5 * $gap), $ring);
                    }
                    $bars[] = new PathNode(self::diamond($middle, $center, $radius), $style);
                    $outside = $middle + $radius + ($critical ? 1.5 * $gap : 0.0) + 0.75 * $su;
                    $inside = false;
                } else {
                    if ($critical) {
                        $bars[] = new RectNode($start - $gap, $center - $bar / 2.0 - $gap, $end - $start + 2.0 * $gap, $bar + 2.0 * $gap, $ring, 0.4 * $su + $gap);
                    }
                    $bars[] = new RectNode($start, $center - $bar / 2.0, $end - $start, $bar, $style, 0.4 * $su);
                    $outside = $end + ($critical ? $gap : 0.0) + 0.75 * $su;
                    $inside = $metrics->width + 1.5 * $su <= $end - $start;
                }

                $baseline = $center - $metrics->height / 2.0 + $metrics->ascent;
                $texts[] = $inside
                    ? new TextNode(($start + $end) / 2.0, $baseline, $task->label, new TextStyle($theme->fontFamily, $labelSize, FontWeight::Normal, TextAnchor::Middle, $inkInside))
                    : new TextNode($outside, $baseline, $task->label, new TextStyle($theme->fontFamily, $labelSize, FontWeight::Normal, TextAnchor::Start, $theme->textColor));
                if (!$inside) {
                    $right = max($right, $outside + $metrics->width + 0.75 * $su);
                }
                ++$position;
            }
        }

        // The bands reach the right edge, past the plot, so the labels written beyond it stay in their section.
        /** @var list<NodeInterface> $bands */
        $bands = [];
        if (null !== $theme->backgroundPattern) {
            // The canvas decoration would draw a second grid under the axis grid.
            $bands[] = new RectNode($margin, $top, $right - $margin, $axisY - $top, ShapeStyle::filled($theme->backgroundColor));
        }
        foreach ($sections as [$bandTop, $bandHeight, $color, $bandOpacity]) {
            $bands[] = new RectNode($margin, $bandTop, $right - $margin, $bandHeight, new ShapeStyle($color, null, 0.0, opacity: $bandOpacity));
        }

        $grid = [new LineNode($plotLeft, $axisY, $plotLeft + $plotWidth, $axisY, new ShapeStyle(null, $theme->mutedTextColor, $theme->strokeWidth))];
        $gridStyle = new ShapeStyle(null, $theme->mutedTextColor, 1.0, opacity: 0.35);
        $faintGridStyle = new ShapeStyle(null, $theme->mutedTextColor, 1.0, opacity: 0.18);
        $axisHeight = 0.0;
        foreach ($ticks as $index => [$tick, $text]) {
            $metrics = $labels[$index] ?? null;
            $grid[] = new LineNode($x($tick), $top, $x($tick), $axisY, null === $metrics ? $faintGridStyle : $gridStyle);
            if (null !== $metrics) {
                $grid[] = new TextNode($x($tick), $axisY + 0.75 * $su + $metrics->ascent, $text, $tickStyle);
                $axisHeight = max($axisHeight, 0.75 * $su + $metrics->height);
            }
        }
        $width = max($right + $margin, null === $chart->title ? 0.0 : $this->titles->measure($chart->title, $theme)->width + 2.0 * $margin);
        $height = $axisY + $axisHeight + $margin;

        $nodes = null === $chart->title ? [] : [$this->titles->node($chart->title, $theme, $width / 2.0, $margin)];

        return new Scene($width, $height, $theme->backgroundColor, [...$nodes, ...$bands, ...$grid, ...$bars, ...$texts], title: $chart->title?->text);
    }

    /**
     * The ticks with their text, the metrics of those that carry a label,
     * and the width of the plot.
     *
     * Without an axisFormat, ticks within a day write the time, and the
     * date at midnight. A tick that would repeat the text of the one before
     * it keeps its grid line only. The plot widens, up to a limit, until
     * neighbouring labels clear each other; past it, only every k-th one is
     * written.
     *
     * @return array{list<array{int, string}>, array<int, TextMetrics>, float}
     */
    private function axis(GanttChart $chart, int $first, int $span, float $fontSize, float $su): array
    {
        $times = GanttTicks::between($first, $first + $span, $chart->tickInterval);
        $date = new GanttAxisFormat();
        $clock = new GanttAxisFormat('%H:%M');
        $withinADay = [] !== array_filter($times, static fn (int $time): bool => 0 !== $time % self::DAY);

        $ticks = [];
        /** @var array<int, TextMetrics> $candidates */
        $candidates = [];
        $previous = null;
        foreach ($times as $index => $time) {
            $format = $chart->axisFormat ?? ($withinADay && 0 !== $time % self::DAY ? $clock : $date);
            $text = $format->format($time);
            $ticks[] = [$time, $text];
            if ($text !== $previous) {
                $candidates[$index] = $this->textMeasurer->measureLine($text, $fontSize);
            }
            $previous = $text;
        }

        // Two labels clear each other when their centres are half of both widths and a gap apart.
        $clearance = static fn (int $one, int $other): float => ($candidates[$one]->width + $candidates[$other]->width) / 2.0 + self::TICK_GAP_UNITS * $su;
        $indexes = array_keys($candidates);
        $needed = self::PLOT_UNITS * $su;
        foreach (array_slice($indexes, 1, preserve_keys: true) as $position => $index) {
            $before = $indexes[$position - 1];
            $needed = max($needed, $clearance($before, $index) * $span / max(1, $times[$index] - $times[$before]));
        }
        $plotWidth = min($needed, self::MAX_PLOT_UNITS * $su);

        $every = 1;
        $clear = static function (int $every) use ($indexes, $times, $span, $plotWidth, $clearance): bool {
            for ($position = $every; $position < \count($indexes); $position += $every) {
                [$before, $index] = [$indexes[$position - $every], $indexes[$position]];
                if (($times[$index] - $times[$before]) / $span * $plotWidth < $clearance($before, $index)) {
                    return false;
                }
            }

            return true;
        };
        while (!$clear($every)) {
            ++$every;
        }

        $labels = [];
        foreach ($indexes as $position => $index) {
            if (0 === $position % $every) {
                $labels[$index] = $candidates[$index];
            }
        }

        return [$ticks, $labels, $plotWidth];
    }

    private static function diamond(float $x, float $y, float $radius): string
    {
        $n = PathData::number(...);

        return \sprintf('M %s %s L %s %s L %s %s L %s %s Z', $n($x), $n($y - $radius), $n($x + $radius), $n($y), $n($x), $n($y + $radius), $n($x - $radius), $n($y));
    }

    /**
     * The fill and stroke of a bar, and the color of a label inside it. A
     * done bar is its section color faded into the band under it, with a
     * dashed edge, so it keeps its section and reads as done without color.
     *
     * @return array{ShapeStyle, string}
     */
    private function barStyle(GanttTask $task, string $color, string $band, Theme $theme): array
    {
        [$fill, $lineStyle] = match (true) {
            $task->has(GanttTag::Done) => [Contrast::over($color, self::DONE_OPACITY, $band), LineStyle::Dashed],
            $task->has(GanttTag::Active) => [$theme->nodeFillColor, LineStyle::Solid],
            default => [$color, LineStyle::Solid],
        };

        return [new ShapeStyle($fill, $color, $theme->strokeWidth, $lineStyle), $theme->inkOn($fill)];
    }
}
