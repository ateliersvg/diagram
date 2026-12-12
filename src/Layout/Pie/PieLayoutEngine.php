<?php

declare(strict_types=1);

namespace Atelier\Diagram\Layout\Pie;

use Atelier\Diagram\Layout\Support\LegendArtist;
use Atelier\Diagram\Layout\Support\PathData;
use Atelier\Diagram\Layout\Support\SeriesColors;
use Atelier\Diagram\Layout\Support\ThemeTextMeasurer;
use Atelier\Diagram\Layout\Support\TitleArtist;
use Atelier\Diagram\Model\Legend;
use Atelier\Diagram\Model\LegendEntry;
use Atelier\Diagram\Pie\PieChart;
use Atelier\Diagram\Scene\CircleNode;
use Atelier\Diagram\Scene\NodeInterface;
use Atelier\Diagram\Scene\PathNode;
use Atelier\Diagram\Scene\Scene;
use Atelier\Diagram\Scene\Style\ShapeStyle;
use Atelier\Diagram\Scene\Style\TextAnchor;
use Atelier\Diagram\Scene\Style\TextStyle;
use Atelier\Diagram\Scene\TextNode;
use Atelier\Diagram\Support\Decimal;
use Atelier\Diagram\Theme\Theme;
use Atelier\Layout\Text\FontWeight;
use Atelier\Layout\Text\TextMeasurerInterface;

/**
 * Pie layout: the slices clockwise from twelve o'clock in the order they
 * were given, each filled with the next color of the series (the accents,
 * then lighter and darker versions of them), its share written
 * inside when it is wide enough to hold it, and a legend to the right.
 */
final class PieLayoutEngine
{
    /** Pie radius, in theme spacing units. */
    private const float RADIUS_UNITS = 12.0;

    /** Canvas margin and the gap between the pie and its legend, in theme spacing units. */
    private const float MARGIN_UNITS = 3.0;

    /** A slice narrower than this share of the pie has no percentage inside it. */
    private const float LABELLED_SHARE = 0.05;

    /** Distance of a percentage from the center, as a fraction of the radius. */
    private const float LABEL_RADIUS = 0.68;

    private readonly TitleArtist $titles;
    private readonly LegendArtist $legends;

    public function __construct(
        private readonly TextMeasurerInterface $textMeasurer = new ThemeTextMeasurer(),
    ) {
        $this->titles = new TitleArtist($this->textMeasurer);
        $this->legends = new LegendArtist($this->textMeasurer);
    }

    public function layout(PieChart $chart, Theme $theme): Scene
    {
        $su = $theme->spacingUnit;
        $margin = self::MARGIN_UNITS * $su;
        $radius = self::RADIUS_UNITS * $su;
        $total = $chart->total();

        // The drawn slices take the series colors in turn, so the last meets the first as the series
        // expects; slices of no value, listed in the legend only, take the colors after them.
        $order = [];
        foreach ($chart->slices as $index => $slice) {
            if ($slice->value > 0.0) {
                $order[] = $index;
            }
        }
        foreach ($chart->slices as $index => $slice) {
            if (0.0 === $slice->value) {
                $order[] = $index;
            }
        }
        $drawn = \count(array_filter($chart->slices, static fn ($slice): bool => $slice->value > 0.0));
        $series = [...SeriesColors::of($theme, $drawn), ...\array_slice(SeriesColors::of($theme, \count($order)), $drawn)];
        $marks = [...SeriesColors::hatches($theme, $drawn), ...\array_slice(SeriesColors::hatches($theme, \count($order)), $drawn)];
        $colors = [];
        $hatches = [];
        foreach ($order as $position => $index) {
            $colors[$index] = $series[$position];
            $hatches[$index] = $marks[$position];
        }
        $entries = [];
        foreach ($chart->slices as $index => $slice) {
            $label = $chart->showData ? \sprintf('%s [%s]', $slice->label, Decimal::exact($slice->value)) : $slice->label;
            $entries[] = new LegendEntry($label, $colors[$index], $hatches[$index][0] ?? null, $hatches[$index][1] ?? 45.0);
        }
        $legend = new Legend($entries);
        [$legendWidth, $legendHeight] = $this->legends->measure($legend, $theme);

        $titleHeight = $this->titles->blockHeight($chart->title, $theme);
        $bodyHeight = max(2.0 * $radius, $legendHeight);
        $width = max(
            $margin * 3.0 + 2.0 * $radius + $legendWidth,
            null === $chart->title ? 0.0 : $this->titles->measure($chart->title, $theme)->width + 2.0 * $margin,
        );
        $height = $margin * 2.0 + $titleHeight + $bodyHeight;

        $cx = $margin + $radius;
        $cy = $margin + $titleHeight + $bodyHeight / 2.0;

        /** @var list<NodeInterface> $nodes */
        $nodes = [];
        if (null !== $chart->title) {
            $nodes[] = $this->titles->node($chart->title, $theme, $width / 2.0, $margin);
        }

        $n = PathData::number(...);
        $labels = [];
        $start = 0.0;
        foreach ($chart->slices as $index => $slice) {
            $share = $slice->value / $total;
            if (0.0 === $share) {
                continue;
            }
            $color = $colors[$index];
            $style = new ShapeStyle($color, $theme->backgroundColor, $theme->strokeWidth, hatch: $hatches[$index][0] ?? null, hatchAngle: $hatches[$index][1] ?? 45.0);
            $end = $start + $share;
            if ($share >= 1.0) {
                // A whole pie has no edge to draw an arc between.
                $nodes[] = new CircleNode($cx, $cy, $radius, $style);
            } else {
                [$x0, $y0] = self::point($cx, $cy, $radius, $start);
                [$x1, $y1] = self::point($cx, $cy, $radius, $end);
                $nodes[] = new PathNode(\sprintf(
                    'M %s %s L %s %s A %s %s 0 %d 1 %s %s Z',
                    $n($cx), $n($cy), $n($x0), $n($y0), $n($radius), $n($radius), $share > 0.5 ? 1 : 0, $n($x1), $n($y1),
                ), $style);
            }

            if ($share >= self::LABELLED_SHARE) {
                $text = \sprintf('%d%%', (int) round(100.0 * $share));
                $labelStyle = new TextStyle($theme->fontFamily, 0.85 * $theme->fontSize, FontWeight::Bold, TextAnchor::Middle, $theme->inkOn($color));
                $metrics = $this->textMeasurer->measureLine($text, $labelStyle->fontSize, FontWeight::Bold);
                [$lx, $ly] = $share >= 1.0 ? [$cx, $cy] : self::point($cx, $cy, self::LABEL_RADIUS * $radius, $start + $share / 2.0);
                $labels[] = new TextNode($lx, $ly - $metrics->height / 2.0 + $metrics->ascent, $text, $labelStyle);
            }
            $start = $end;
        }

        $nodes = [
            ...$nodes,
            ...$labels,
            ...$this->legends->nodes($legend, $theme, $cx + $radius + $margin, $cy - $legendHeight / 2.0),
        ];

        return new Scene($width, $height, $theme->backgroundColor, $nodes, title: $chart->title?->text);
    }

    /**
     * The point at $turn of a full turn, clockwise from twelve o'clock.
     *
     * @return array{float, float}
     */
    private static function point(float $cx, float $cy, float $radius, float $turn): array
    {
        $angle = 2.0 * \M_PI * $turn;

        return [$cx + $radius * sin($angle), $cy - $radius * cos($angle)];
    }
}
