<?php

declare(strict_types=1);

namespace Atelier\Diagram\Layout\Gantt;

use Atelier\Diagram\Gantt\GanttAxisFormat;
use Atelier\Diagram\Gantt\GanttChart;
use Atelier\Diagram\Gantt\GanttSchedule;
use Atelier\Diagram\Gantt\GanttTag;
use Atelier\Diagram\Gantt\GanttTask;
use Atelier\Diagram\Layout\Support\PathData;
use Atelier\Diagram\Layout\Support\TitleArtist;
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
use Atelier\Layout\Text\CharWidthTextMeasurer;
use Atelier\Layout\Text\FontWeight;
use Atelier\Layout\Text\TextMeasurerInterface;

/**
 * Gantt layout: one row per task, in source order, under a time axis that
 * spans the first start to the last end. Each section is a tinted band
 * named in a left column, its bars in the section's accent color; a done
 * task is muted, an active one outlined, a critical one edged in the text
 * color, and a milestone a diamond in the middle of its time. A label sits
 * inside its bar when it fits, to the right otherwise. The axis writes its
 * ticks with axisFormat, below grid lines across the rows.
 */
final class GanttLayoutEngine
{
    /** Canvas margin, in theme spacing units. */
    private const float MARGIN_UNITS = 3.0;

    /** Width of the time axis, in theme spacing units. */
    private const float PLOT_UNITS = 64.0;

    /** Height of a task row and of its bar, in theme spacing units. */
    private const float ROW_UNITS = 3.5;
    private const float BAR_UNITS = 2.4;

    /** A chart that starts and ends at once spans one day. */
    private const int EMPTY_SPAN = 86_400_000;

    /** Opacity of a section band and of a done bar. */
    private const float BAND_OPACITY = 0.12;
    private const float DONE_OPACITY = 0.35;

    private readonly TitleArtist $titles;

    public function __construct(
        private readonly TextMeasurerInterface $textMeasurer = new CharWidthTextMeasurer(heightFactor: 1.4, ascentFactor: 0.92),
    ) {
        $this->titles = new TitleArtist($this->textMeasurer);
    }

    public function layout(GanttChart $chart, Theme $theme): Scene
    {
        $su = $theme->spacingUnit;
        $margin = self::MARGIN_UNITS * $su;
        $row = self::ROW_UNITS * $su;
        $bar = self::BAR_UNITS * $su;
        $plotWidth = self::PLOT_UNITS * $su;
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
        $format = $chart->axisFormat ?? new GanttAxisFormat();
        $tickStyle = new TextStyle($theme->fontFamily, 0.85 * $theme->fontSize, FontWeight::Normal, TextAnchor::Middle, $theme->mutedTextColor);
        $ticks = [];
        $half = 0.0;
        foreach (GanttTicks::between($first, $first + $span, $chart->tickInterval) as $tick) {
            $ticks[$tick] = $this->textMeasurer->measureLine($format->format($tick), $tickStyle->fontSize);
            $half = max($half, $ticks[$tick]->width / 2.0);
        }

        $titleHeight = $this->titles->blockHeight($chart->title, $theme);
        $top = $margin + $titleHeight;
        $plotLeft = max($margin + $gutter, 0.5 * $margin + $half);
        $x = static fn (int $time): float => $plotLeft + ($time - $first) / $span * $plotWidth;
        $rows = \count($schedule->tasks);
        $axisY = $top + $rows * $row + 0.5 * $su;

        /** @var list<NodeInterface> $bands */
        $bands = [];
        /** @var list<NodeInterface> $bars */
        $bars = [];
        /** @var list<NodeInterface> $labels */
        $labels = [];
        $right = $plotLeft + $plotWidth + max(0.0, $half - 0.5 * $margin);
        $labelSize = 0.9 * $theme->fontSize;
        $position = 0;
        foreach ($chart->sections as $sectionIndex => $section) {
            $color = $theme->accentColors[$sectionIndex % \count($theme->accentColors)];
            $bandTop = $top + $position * $row;
            $bandHeight = \count($section->tasks) * $row;
            $bands[] = new RectNode($margin, $bandTop, $plotLeft + $plotWidth - $margin, $bandHeight, new ShapeStyle($color, null, 0.0, opacity: self::BAND_OPACITY));
            if ('' !== $section->title) {
                $metrics = $this->textMeasurer->measureLine($section->title, $sectionStyle->fontSize, FontWeight::Bold);
                $labels[] = new TextNode($margin + $su, $bandTop + ($bandHeight - $metrics->height) / 2.0 + $metrics->ascent, $section->title, $sectionStyle);
            }

            foreach ($section->tasks as $task) {
                $start = $x($schedule->starts[$position]);
                $end = $x($schedule->ends[$position]);
                $center = $top + $position * $row + $row / 2.0;
                [$style, $inkInside] = $this->barStyle($task, $color, $theme);
                $metrics = $this->textMeasurer->measureLine($task->label, $labelSize);

                if ($task->has(GanttTag::Milestone)) {
                    $middle = ($start + $end) / 2.0;
                    $half = $bar / 2.0;
                    $n = PathData::number(...);
                    $bars[] = new PathNode(\sprintf('M %s %s L %s %s L %s %s L %s %s Z', $n($middle), $n($center - $half), $n($middle + $half), $n($center), $n($middle), $n($center + $half), $n($middle - $half), $n($center)), $style);
                    $outside = $middle + $half + 0.75 * $su;
                    $inside = false;
                } else {
                    $bars[] = new RectNode($start, $center - $bar / 2.0, $end - $start, $bar, $style, 0.4 * $su);
                    $outside = $end + 0.75 * $su;
                    $inside = $metrics->width + 1.5 * $su <= $end - $start;
                }

                $baseline = $center - $metrics->height / 2.0 + $metrics->ascent;
                $labels[] = $inside
                    ? new TextNode(($start + $end) / 2.0, $baseline, $task->label, new TextStyle($theme->fontFamily, $labelSize, FontWeight::Normal, TextAnchor::Middle, $inkInside))
                    : new TextNode($outside, $baseline, $task->label, new TextStyle($theme->fontFamily, $labelSize, FontWeight::Normal, TextAnchor::Start, $theme->textColor));
                if (!$inside) {
                    $right = max($right, $outside + $metrics->width);
                }
                ++$position;
            }
        }

        $grid = [new LineNode($plotLeft, $axisY, $plotLeft + $plotWidth, $axisY, new ShapeStyle(null, $theme->mutedTextColor, $theme->strokeWidth))];
        $gridStyle = new ShapeStyle(null, $theme->mutedTextColor, 1.0, opacity: 0.35);
        $axisHeight = 0.0;
        foreach ($ticks as $tick => $metrics) {
            $grid[] = new LineNode($x($tick), $top, $x($tick), $axisY, $gridStyle);
            $grid[] = new TextNode($x($tick), $axisY + 0.75 * $su + $metrics->ascent, $format->format($tick), $tickStyle);
            $axisHeight = max($axisHeight, 0.75 * $su + $metrics->height);
        }
        $width = max($right + $margin, null === $chart->title ? 0.0 : $this->titles->measure($chart->title, $theme)->width + 2.0 * $margin);
        $height = $axisY + $axisHeight + $margin;

        $nodes = null === $chart->title ? [] : [$this->titles->node($chart->title, $theme, $width / 2.0, $margin)];

        return new Scene($width, $height, $theme->backgroundColor, [...$nodes, ...$bands, ...$grid, ...$bars, ...$labels], title: $chart->title?->text);
    }

    /**
     * The fill and stroke of a bar, and the color of a label inside it.
     *
     * @return array{ShapeStyle, string}
     */
    private function barStyle(GanttTask $task, string $color, Theme $theme): array
    {
        [$fill, $stroke, $opacity] = match (true) {
            $task->has(GanttTag::Done) => [$theme->mutedTextColor, $theme->mutedTextColor, self::DONE_OPACITY],
            $task->has(GanttTag::Active) => [$theme->nodeFillColor, $color, null],
            default => [$color, $color, null],
        };
        // A done bar is see-through: its label sits on the bar over the section band.
        $ink = $theme->inkOn(null === $opacity ? $fill : Contrast::over($fill, $opacity, Contrast::over($color, self::BAND_OPACITY, $theme->backgroundColor)));
        $critical = $task->has(GanttTag::Crit);

        return [new ShapeStyle($fill, $critical ? $theme->textColor : $stroke, ($critical ? 2.0 : 1.0) * $theme->strokeWidth, opacity: $opacity), $ink];
    }
}
