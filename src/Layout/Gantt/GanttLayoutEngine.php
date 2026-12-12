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
 * rows, and widens until its labels clear each other. Every tick has a
 * grid line when they stand two spacing units apart or more; closer, only
 * the labelled ones.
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
    private const float MAX_PLOT_UNITS = 96.0;

    /** The plot widens only when thinning would leave fewer labels than this. */
    private const int FEWEST_LABELS = 5;

    /** Least gap between two tick labels, in theme spacing units. */
    private const float TICK_GAP_UNITS = 2.0;

    /**
     * Least gap between two grid lines, in theme spacing units: closer
     * ticks draw a line at their labels only.
     */
    private const float GRID_GAP_UNITS = 2.0;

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
        // Ticks closer than this keep only the grid lines of their labels: a line at every one would hatch the plot.
        $closest = INF;
        for ($index = 1, $count = \count($ticks); $index < $count; ++$index) {
            $closest = min($closest, $x($ticks[$index][0]) - $x($ticks[$index - 1][0]));
        }
        $everyTick = $closest >= self::GRID_GAP_UNITS * $su;
        foreach ($ticks as $index => [$tick, $text]) {
            $metrics = $labels[$index] ?? null;
            if (null === $metrics && !$everyTick) {
                continue;
            }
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
     * The ticks with the text of those that carry a label, the metrics of
     * those labels, and the width of the plot.
     *
     * Every k-th tick is labelled, k the smallest that keeps neighbouring
     * labels apart. Without an axisFormat, the labels say no more and no
     * less than their spacing needs: a day or more apart, the date, on
     * midnights when the ticks fall there; closer, the time, with the date
     * on the first label of each day; under a minute apart, the seconds
     * too. With one, a tick that would repeat the text of the label before
     * it keeps its grid line only. The plot widens, up to a limit, only
     * when fewer than five labels would be left.
     *
     * @return array{list<array{int, string}>, array<int, TextMetrics>, float}
     */
    private function axis(GanttChart $chart, int $first, int $span, float $fontSize, float $su): array
    {
        $times = GanttTicks::between($first, $first + $span, $chart->tickInterval);
        $format = $chart->axisFormat;
        if (null !== $format) {
            // The ticks a label may go on: those whose text differs from the tick before.
            $texts = [];
            $previous = null;
            foreach ($times as $index => $time) {
                $text = $format->format($time);
                if ($text !== $previous) {
                    $texts[$index] = $text;
                }
                $previous = $text;
            }
            $labelled = static fn (int $every): array => self::everyKth($texts, $every);
        } else {
            $labelled = fn (int $every): array => $this->defaultLabels($times, $this->dayAligned($times, $every));
        }

        /** @var array<int, array<int, TextMetrics>> $measured */
        $measured = [];
        $metrics = function (int $every) use (&$measured, $labelled, $fontSize): array {
            if (!isset($measured[$every])) {
                $measured[$every] = array_map(fn (string $text): TextMetrics => $this->textMeasurer->measureLine($text, $fontSize), $labelled($every));
            }

            return $measured[$every];
        };
        // The width the labels of every k-th tick need: neighbours half of both widths and a gap apart.
        $needed = function (int $every) use ($metrics, $times, $span, $su): float {
            $needed = 0.0;
            $before = null;
            foreach ($metrics($every) as $index => $label) {
                if (null !== $before) {
                    $clearance = ($metrics($every)[$before]->width + $label->width) / 2.0 + self::TICK_GAP_UNITS * $su;
                    $needed = max($needed, $clearance * $span / max(1, $times[$index] - $times[$before]));
                }
                $before = $index;
            }

            return $needed;
        };
        // No label is narrower than the narrowest of all ticks', so no fewer than this many ticks fit
        // between two labels: the search starts there.
        $narrowest = array_reduce($metrics(1), static fn (?float $narrowest, TextMetrics $label): float => min($narrowest ?? $label->width, $label->width)) ?? 0.0;
        $thinned = static function (float $width) use ($needed, $times, $narrowest, $su): int {
            $every = max(1, (int) floor(\count($times) / ($width / ($narrowest + self::TICK_GAP_UNITS * $su) + 1.0)) - 1);
            while ($every < \count($times) && $needed($every) > $width) {
                ++$every;
            }

            return $every;
        };

        $plotWidth = self::PLOT_UNITS * $su;
        $every = $thinned($plotWidth);
        $wanted = min(self::FEWEST_LABELS, \count($metrics(1)));
        if (\count($metrics($every)) < $wanted) {
            // Widen, up to the limit, for the sparsest labelling that keeps enough labels.
            $sparsest = $every;
            while ($sparsest > 1 && \count($metrics($sparsest)) < $wanted) {
                --$sparsest;
            }
            $plotWidth = min(self::MAX_PLOT_UNITS * $su, $needed($sparsest));
            $every = $thinned($plotWidth);
        }

        $labels = $labelled($every);
        $ticks = array_map(static fn (int $index, int $time): array => [$time, $labels[$index] ?? ''], array_keys($times), $times);

        return [$ticks, $metrics($every), $plotWidth];
    }

    /**
     * Every k-th entry, from the first.
     *
     * @param array<int, string> $texts
     *
     * @return array<int, string>
     */
    private static function everyKth(array $texts, int $every): array
    {
        $kept = [];
        foreach (array_keys($texts) as $position => $index) {
            if (0 === $position % $every) {
                $kept[$index] = $texts[$index];
            }
        }

        return $kept;
    }

    /**
     * Every k-th tick, k rounded up so the labels fall on the same hours
     * of every day, or on midnights once they are a day or more apart,
     * when the ticks divide a day. The first label goes on the first tick
     * at a round multiple of its spacing (a midnight, for a date), so a
     * chart starting at 08:00 does not write its dates at 08:00.
     *
     * @param list<int> $times
     *
     * @return list<int>
     */
    private function dayAligned(array $times, int $every): array
    {
        $step = \count($times) > 1 ? $times[1] - $times[0] : self::DAY;
        $start = 0;
        if ($step > 0 && $step < self::DAY && 0 === self::DAY % $step) {
            $perDay = intdiv(self::DAY, $step);
            while (0 !== $perDay % $every && 0 !== $every % $perDay) {
                ++$every;
            }
            $period = min($every * $step, self::DAY);
            for ($index = 0, $end = min($every, \count($times)); $index < $end; ++$index) {
                if (0 === $times[$index] % $period) {
                    $start = $index;
                    break;
                }
            }
        }

        return range($start, \count($times) - 1, max(1, $every));
    }

    /**
     * The labels of the given ticks, as unambiguous as their spacing needs.
     *
     * @param list<int> $times
     * @param list<int> $indexes
     *
     * @return array<int, string>
     */
    private function defaultLabels(array $times, array $indexes): array
    {
        $spacing = \PHP_INT_MAX;
        foreach (\array_slice($indexes, 1) as $position => $index) {
            $spacing = min($spacing, $times[$index] - $times[$indexes[$position]]);
        }
        $date = new GanttAxisFormat();
        $clock = new GanttAxisFormat(match (true) {
            $spacing < 1_000 => '%H:%M:%S.%L',
            $spacing < 60_000 => '%H:%M:%S',
            default => '%H:%M',
        });

        $labels = [];
        $day = null;
        foreach ($indexes as $index) {
            $time = $times[$index];
            $today = (int) floor($time / self::DAY);
            $labels[$index] = match (true) {
                $spacing >= self::DAY, $today * self::DAY === $time => $date->format($time),
                $today !== $day => $date->format($time).' '.$clock->format($time),
                default => $clock->format($time),
            };
            $day = $today;
        }

        return $labels;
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
