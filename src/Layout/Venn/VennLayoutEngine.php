<?php

declare(strict_types=1);

namespace Atelier\Diagram\Layout\Venn;

use Atelier\Diagram\Layout\Support\LabelLines;
use Atelier\Diagram\Layout\Support\LegendArtist;
use Atelier\Diagram\Layout\Support\ThemeTextMeasurer;
use Atelier\Diagram\Layout\Support\TitleArtist;
use Atelier\Diagram\Model\Legend;
use Atelier\Diagram\Model\LegendEntry;
use Atelier\Diagram\Scene\CircleNode;
use Atelier\Diagram\Scene\NodeInterface;
use Atelier\Diagram\Scene\Scene;
use Atelier\Diagram\Scene\Style\ShapeStyle;
use Atelier\Diagram\Scene\Style\TextAnchor;
use Atelier\Diagram\Scene\Style\TextStyle;
use Atelier\Diagram\Scene\TextNode;
use Atelier\Diagram\Theme\Contrast;
use Atelier\Diagram\Theme\Theme;
use Atelier\Diagram\Venn\VennDiagram;
use Atelier\Layout\Geometry\BoxModel;
use Atelier\Layout\Geometry\Insets;
use Atelier\Layout\Geometry\Rect;
use Atelier\Layout\Text\FontWeight;
use Atelier\Layout\Text\TextMeasurerInterface;

/**
 * Schematic Venn layout: fixed geometry, cardinalities shown, not drawn to
 * scale.
 *
 * 2 sets: equal circles side by side, center distance 1.2r. 3 sets: the
 * classic triangle arrangement (two circles on top, one below, centers on
 * an equilateral triangle of side 1.2r). Circles are filled with theme
 * accent colors at 0.3 opacity so intersections read visually. Set names,
 * with their cardinality below them when given, sit outside the circles
 * (above A/B, over each circle's outer half, below C); region labels sit
 * at approximate region centroids, wrapped inside 0.95 of the largest
 * circle that fits their region, as Mermaid sizes them. When the diagram opts in, a set ->
 * color legend sits at the bottom left.
 */
final class VennLayoutEngine
{
    /** Circle radius, in theme spacing units (grown to fit wide region labels). */
    private const float RADIUS_UNITS = 10.0;

    /** The radius region labels may grow the circles to, in theme spacing units. */
    private const float MAX_RADIUS_UNITS = 20.0;

    /** Distance between circle centers, as a fraction of the radius. */
    private const float CENTER_DISTANCE_FACTOR = 1.2;

    /**
     * Fill opacity of the set circles: low enough that region text reaches
     * 4.5:1 on every preset, where three circles overlap too.
     */
    private const float FILL_OPACITY = 0.3;

    /** Canvas margin, in theme spacing units. */
    private const float MARGIN_UNITS = 3.0;

    /** Gap between a circle edge and its set label, in theme spacing units. */
    private const float LABEL_GAP_UNITS = 1.0;

    /** 2 sets: exclusive-region centroid offset from the circle center, x radius. */
    private const float EXCLUSIVE_OFFSET_TWO = 0.42;

    /** 3 sets: exclusive-region centroid offset from the circle center, x radius. */
    private const float EXCLUSIVE_OFFSET_THREE = 0.5;

    /** 3 sets: pairwise-region centroid offset from the lens midpoint, x radius. */
    private const float PAIR_OFFSET_THREE = 0.3;

    /** Line height of set and region labels, as a factor of their font size. */
    private const float LINE_HEIGHT = 1.12;

    /** A set name wraps at this many spacing units, or its circle's outer half when wider. */
    private const float NAME_WRAP_UNITS = 24.0;

    /** Cardinality font size, as a factor of the theme font size. */
    private const float CARDINALITY_SCALE = 0.86;

    /** Region label font size, as a factor of the theme font size. */
    private const float REGION_SCALE = 0.86;

    /** The step down a label takes when it does not fit at its size. */
    private const float SMALLER = 0.78;

    /** How much of the circle inscribed in its region a label's box spans, as in Mermaid. */
    private const float REGION_FILL = 0.95;

    private readonly TitleArtist $titles;
    private readonly LegendArtist $legends;

    public function __construct(
        private readonly TextMeasurerInterface $textMeasurer = new ThemeTextMeasurer(),
    ) {
        $this->titles = new TitleArtist($this->textMeasurer);
        $this->legends = new LegendArtist($this->textMeasurer);
    }

    public function layout(VennDiagram $diagram, Theme $theme): Scene
    {
        if (null !== $diagram->targetWidth && null !== $diagram->targetHeight) {
            return $this->layoutTargeted($diagram, $theme, $diagram->targetWidth, $diagram->targetHeight);
        }

        $unit = $theme->spacingUnit;
        $margin = self::MARGIN_UNITS * $unit;
        $labelGap = self::LABEL_GAP_UNITS * $unit;
        $isTriple = 3 === \count($diagram->sets);
        $regionFont = self::REGION_SCALE * $theme->fontSize;

        // The circles grow, up to a cap, until every region label fits its region at its size.
        $sides = $this->regionSides($isTriple);
        $radius = self::RADIUS_UNITS * $unit;
        $fitsAll = function (float $radius) use ($diagram, $sides, $regionFont): bool {
            foreach ($diagram->regionLabels as $region => $label) {
                if (null === $this->fit($label->text, $regionFont, $sides[$region] * $radius)) {
                    return false;
                }
            }

            return true;
        };
        while ($radius < self::MAX_RADIUS_UNITS * $unit && !$fitsAll($radius)) {
            $radius = min(self::MAX_RADIUS_UNITS * $unit, $radius + $unit / 4.0);
        }

        $centers = $this->centers($isTriple, $radius);
        $circlesHeight = $this->heightFactor($isTriple) * $radius;
        $regionAnchors = $this->regionAnchors($centers, $radius);
        [$setLabels, $topBand, $bottomBand] = $this->setLabels($diagram, $theme, $centers, $radius, 1.0, true);

        // Horizontal extent: circles plus the names, all symmetric about x = 0; region labels stay inside.
        $halfWidth = self::CENTER_DISTANCE_FACTOR * $radius / 2.0 + $radius;
        foreach ($setLabels as [$x, $name, $count]) {
            $halfWidth = max($halfWidth, abs($x) + max($name->width, $count->width ?? 0.0) / 2.0);
        }
        if (null !== $diagram->title) {
            $halfWidth = max($halfWidth, $this->titles->measure($diagram->title, $theme)->width / 2.0);
        }

        // Optional set -> color legend, rendered at the bottom left.
        $legend = null;
        $legendWidth = 0.0;
        $legendHeight = 0.0;
        $legendTop = 0.0;
        if ($diagram->showLegend) {
            $entries = [];
            foreach ($diagram->sets as $index => $set) {
                $entries[] = new LegendEntry($set->label, $theme->accentColors[$index % \count($theme->accentColors)]);
            }
            $legend = new Legend($entries);
            [$legendWidth, $legendHeight] = $this->legends->measure($legend, $theme);
        }

        $canvasWidth = max(2.0 * ($halfWidth + $margin), $legendWidth + 2.0 * $margin);
        $offsetX = $canvasWidth / 2.0;

        // Vertical flow: margin, title, top label band, circles, bottom label band (3 sets), margin.
        $nodes = [];
        $cursorY = $margin;

        if (null !== $diagram->title) {
            $nodes[] = $this->titles->node($diagram->title, $theme, $offsetX, $cursorY);
            $cursorY += $this->titles->blockHeight($diagram->title, $theme);
        }

        $circlesTop = $cursorY + $topBand + $labelGap;
        $circlesBottom = $circlesTop + $circlesHeight;
        $contentBottom = $isTriple ? $circlesBottom + $labelGap + $bottomBand : $circlesBottom;
        if (null !== $legend) {
            $legendTop = $contentBottom + 3.0 * $unit;
            $contentBottom = $legendTop + $legendHeight;
        }
        $canvasHeight = $contentBottom + $margin;

        $nodes = [...$nodes, ...$this->circles($diagram, $theme, $centers, $radius, $offsetX, $circlesTop, $theme->strokeWidth, null)];
        $nodes = [...$nodes, ...$this->setLabelNodes($setLabels, $offsetX, $circlesTop - $labelGap, $circlesBottom + $labelGap)];
        $nodes = [...$nodes, ...$this->regionLabelNodes($diagram, $theme, $regionAnchors, $sides, $radius, 1.0, $offsetX, $circlesTop)];

        if (null !== $legend) {
            $nodes = [...$nodes, ...$this->legends->nodes($legend, $theme, $margin, $legendTop)];
        }

        return new Scene($canvasWidth, $canvasHeight, $theme->backgroundColor, $nodes, title: $diagram->title?->text);
    }

    /**
     * The schematic fitted to a fixed canvas: the set names keep their
     * bands outside the circles, which shrink to leave them room. When the
     * circles would shrink below 0.6 of the room they have without names,
     * the names drop their cardinality, then take a smaller font, then go.
     */
    private function layoutTargeted(VennDiagram $diagram, Theme $theme, float $canvasWidth, float $canvasHeight): Scene
    {
        $outer = new Rect(0.0, 0.0, $canvasWidth, $canvasHeight);
        $content = (new BoxModel($outer, $this->percentInsets($canvasWidth, $canvasHeight, $diagram->paddingPercent)))->contentRect();
        $isTriple = 3 === \count($diagram->sets);
        $unit = $theme->spacingUnit;
        $labelGap = self::LABEL_GAP_UNITS * $unit;
        $heightFactor = $this->heightFactor($isTriple);
        $fit = static fn (float $bands): float => max(0.0, min($content->width / (2.0 + self::CENTER_DISTANCE_FACTOR), ($content->height - $bands) / $heightFactor));
        $bands = static fn (float $top, float $bottom): float => $top + $labelGap + ($isTriple ? $bottom + $labelGap : 0.0);

        // Each name keeps to its own half of the canvas, a spacing unit from its edge.
        $maxWidth = $content->width / 2.0 - 2.0 * $unit;
        $roomy = $fit(0.0);
        $radius = $roomy;
        $setLabels = [];
        $topBand = 0.0;
        $bottomBand = 0.0;
        foreach ([[1.0, true], [1.0, false], [self::SMALLER, false]] as [$scale, $withCounts]) {
            if ($maxWidth < 3.0 * $unit * $scale) {
                break;
            }
            // The bands depend on how the names wrap, which depends on the radius: measured at the
            // radius without them, then again at the radius they leave.
            [, $top, $bottom] = $this->setLabels($diagram, $theme, $this->centers($isTriple, $roomy), $roomy, $scale, $withCounts, $maxWidth);
            $candidate = $fit($bands($top, $bottom));
            [$labels, $top, $bottom] = $this->setLabels($diagram, $theme, $this->centers($isTriple, $candidate), $candidate, $scale, $withCounts, $maxWidth);
            if ($candidate >= 0.5 * $roomy && $bands($top, $bottom) + $heightFactor * $candidate <= $content->height) {
                [$radius, $setLabels, $topBand, $bottomBand] = [$candidate, $labels, $top, $bottom];
                break;
            }
        }

        $centers = $this->centers($isTriple, $radius);
        $circlesHeight = $heightFactor * $radius;
        $used = [] === $setLabels ? $circlesHeight : $bands($topBand, $bottomBand) + $circlesHeight;
        $circlesTop = $content->y + ($content->height - $used) / 2.0 + ([] === $setLabels ? 0.0 : $topBand + $labelGap);
        $centerX = $content->x + $content->width / 2.0;
        $strokeWidth = $diagram->circleStrokeWidth > 0.0 ? $diagram->circleStrokeWidth : $theme->strokeWidth;

        $nodes = $this->circles($diagram, $theme, $centers, $radius, $centerX, $circlesTop, $strokeWidth, $diagram->circleStrokeWidth > 0.0 ? $theme->nodeStrokeColor : null);
        $nodes = [...$nodes, ...$this->setLabelNodes($setLabels, $centerX, $circlesTop - $labelGap, $circlesTop + $circlesHeight + $labelGap)];
        $inset = 1.0 - 2.0 * $diagram->innerPaddingPercent / 100.0;
        $nodes = [...$nodes, ...$this->regionLabelNodes($diagram, $theme, $this->regionAnchors($centers, $radius), $this->regionSides($isTriple), $radius, $inset, $centerX, $circlesTop)];

        return new Scene($canvasWidth, $canvasHeight, $theme->backgroundColor, $nodes, title: $diagram->title?->text);
    }

    /**
     * Circle centers relative to the arrangement: x = 0 at its center,
     * y = 0 at the top of the circles.
     *
     * @return array<string, array{float, float}>
     */
    private function centers(bool $isTriple, float $radius): array
    {
        $distance = self::CENTER_DISTANCE_FACTOR * $radius;
        $centers = ['A' => [-$distance / 2.0, $radius], 'B' => [$distance / 2.0, $radius]];
        if ($isTriple) {
            $centers['C'] = [0.0, $radius + $distance * sqrt(3.0) / 2.0];
        }

        return $centers;
    }

    /**
     * The height of the circles, in radii: 2, or 2 + d * sqrt(3) / 2 for three sets.
     */
    private function heightFactor(bool $isTriple): float
    {
        return $isTriple ? 2.0 + self::CENTER_DISTANCE_FACTOR * sqrt(3.0) / 2.0 : 2.0;
    }

    /**
     * The radius, in circle radii, of the circle each region's label fits
     * in: as in Mermaid, 0.95 of the largest circle about the region's
     * anchor that stays inside the region's circles (and, here, outside
     * the others), so a label never crosses an outline.
     *
     * @return array<string, float>
     */
    private function regionSides(bool $isTriple): array
    {
        $centers = $this->centers($isTriple, 1.0);
        $sides = [];
        foreach ($this->regionAnchors($centers, 1.0) as $region => [$x, $y]) {
            $inner = \PHP_FLOAT_MAX;
            foreach ($centers as $id => [$cx, $cy]) {
                $distance = hypot($x - $cx, $y - $cy);
                $inner = min($inner, str_contains($region, $id) ? 1.0 - $distance : $distance - 1.0);
            }
            $sides[$region] = self::REGION_FILL * $inner;
        }

        return $sides;
    }

    /**
     * The lines of $text as a block inscribed in a circle of radius
     * $radius, the fewest lines first, or null when no block fits.
     *
     * @return list<string>|null
     */
    private function fit(string $text, float $fontSize, float $radius): ?array
    {
        $lineHeight = self::LINE_HEIGHT * $fontSize;
        for ($count = 1; $count * $lineHeight < 2.0 * $radius; ++$count) {
            $width = 2.0 * sqrt($radius ** 2 - ($count * $lineHeight / 2.0) ** 2);
            $block = $this->textMeasurer->wrap($text, $width, $fontSize, self::LINE_HEIGHT);
            if (\count($block->lines) <= $count && $block->width <= $width + 0.01) {
                return $block->lines;
            }
        }

        return null;
    }

    /**
     * Every region label in its circle, at the region font size, a size
     * smaller when it does not fit, and cut short with an ellipsis when it
     * does not fit at that size either.
     *
     * @param array<string, array{float, float}> $anchors
     * @param array<string, float>               $sides   in radii
     *
     * @return list<TextNode>
     */
    private function regionLabelNodes(VennDiagram $diagram, Theme $theme, array $anchors, array $sides, float $radius, float $inset, float $originX, float $originY): array
    {
        $nodes = [];
        foreach (VennDiagram::REGIONS as $region) {
            $label = $diagram->regionLabels[$region] ?? null;
            if (null === $label || !isset($anchors[$region])) {
                continue;
            }
            $room = max(0.0, $sides[$region] * $radius * $inset);
            $fontSize = self::REGION_SCALE * $theme->fontSize;
            $lines = $this->fit($label->text, $fontSize, $room);
            if (null === $lines) {
                $fontSize *= self::SMALLER;
                $lines = $this->fit($label->text, $fontSize, $room) ?? $this->ellipsized($label->text, $fontSize, $room);
            }
            $style = new TextStyle($theme->fontFamily, $fontSize, FontWeight::Normal, TextAnchor::Middle, $theme->inkOn($this->regionFill($region, $diagram, $theme)));
            $lineHeight = self::LINE_HEIGHT * $fontSize;
            [$x, $y] = $anchors[$region];
            $top = $originY + $y - \count($lines) * $lineHeight / 2.0;
            foreach ($lines as $index => $line) {
                // Each baseline sits so the line's x-height is centred in its line box.
                $nodes[] = new TextNode($originX + $x, $top + ($index + 0.5) * $lineHeight + 0.35 * $fontSize, $line, $style);
            }
        }

        return $nodes;
    }

    /**
     * The lines of a square-ish block inscribed in the circle, at least
     * one, each cut with an ellipsis to the block's width, the last one too
     * when lines were left out.
     *
     * @return list<string>
     */
    private function ellipsized(string $text, float $fontSize, float $radius): array
    {
        $lineHeight = self::LINE_HEIGHT * $fontSize;
        $count = max(1, (int) floor(sqrt(2.0) * $radius / $lineHeight));
        $width = 2.0 * sqrt(max(0.0, $radius ** 2 - ($count * $lineHeight / 2.0) ** 2));
        $lines = $this->textMeasurer->wrap($text, $width, $fontSize, self::LINE_HEIGHT)->lines;
        $kept = \array_slice($lines, 0, $count);
        $last = \count($kept) - 1;
        $result = [];
        foreach ($kept as $index => $line) {
            if (($index < $last || \count($kept) === \count($lines)) && $this->textMeasurer->measureLine($line, $fontSize)->width <= $width) {
                $result[] = $line;
                continue;
            }
            while ('' !== $line && $this->textMeasurer->measureLine($line.'…', $fontSize)->width > $width) {
                $line = mb_substr($line, 0, -1);
            }
            $result[] = rtrim($line).'…';
        }

        return $result;
    }

    /**
     * The set circles, filled, then outlined at full color (or in $stroke).
     *
     * @param array<string, array{float, float}> $centers relative to ($originX, $originY)
     *
     * @return list<NodeInterface>
     */
    private function circles(VennDiagram $diagram, Theme $theme, array $centers, float $radius, float $originX, float $originY, float $strokeWidth, ?string $stroke): array
    {
        $fills = [];
        $outlines = [];
        foreach ($diagram->sets as $index => $set) {
            [$cx, $cy] = $centers[$set->id];
            $accent = $theme->accentColors[$index % \count($theme->accentColors)];
            $fills[] = new CircleNode($originX + $cx, $originY + $cy, $radius, new ShapeStyle(fill: $accent, opacity: self::FILL_OPACITY));
            $outlines[] = new CircleNode($originX + $cx, $originY + $cy, $radius, new ShapeStyle(stroke: $stroke ?? $accent, strokeWidth: $strokeWidth));
        }

        return [...$fills, ...$outlines];
    }

    /**
     * Each set's name, wrapped over its circle's outer half (the whole
     * circle for C), and its cardinality, with the x of their center, their
     * styles and the depth of the band above and below the circles.
     *
     * @param array<string, array{float, float}> $centers
     *
     * @return array{array<string, array{float, LabelLines, ?LabelLines, TextStyle, TextStyle}>, float, float}
     */
    private function setLabels(VennDiagram $diagram, Theme $theme, array $centers, float $radius, float $scale, bool $withCounts, float $maxWidth = \PHP_FLOAT_MAX): array
    {
        $nameStyle = new TextStyle($theme->fontFamily, $scale * $theme->fontSize, FontWeight::Bold, TextAnchor::Middle, $theme->textColor);
        $countStyle = new TextStyle($theme->fontFamily, $scale * self::CARDINALITY_SCALE * $theme->fontSize, FontWeight::Normal, TextAnchor::Middle, $theme->mutedTextColor);
        $labels = [];
        $bands = ['top' => 0.0, 'bottom' => 0.0];
        $gap = $theme->spacingUnit;
        foreach ($diagram->sets as $set) {
            // A and B share the band above: each name takes the outer side of the middle, at least the
            // outer half of its circle, and more, outward, up to the wrap width when it needs it.
            $width = 'C' === $set->id
                ? min(max(2.0 * $radius, 6.0 * $theme->spacingUnit), 2.0 * $maxWidth)
                : min($maxWidth, max(1.6 * $radius - $gap, min(self::NAME_WRAP_UNITS * $theme->spacingUnit, $this->textMeasurer->measureLine($set->label, $nameStyle->fontSize, FontWeight::Bold)->width)));
            $x = match ($set->id) {
                'A' => -$gap - $width / 2.0,
                'B' => $gap + $width / 2.0,
                default => $centers['C'][0],
            };
            $name = LabelLines::of($this->textMeasurer, $set->label, $nameStyle, $width);
            $count = null === $set->cardinality || !$withCounts ? null : LabelLines::of($this->textMeasurer, '('.$set->cardinality.')', $countStyle);
            $labels[$set->id] = [$x, $name, $count, $nameStyle, $countStyle];
            $band = 'C' === $set->id ? 'bottom' : 'top';
            $bands[$band] = max($bands[$band], $name->height + ($count->height ?? 0.0));
        }

        return [$labels, $bands['top'], $bands['bottom']];
    }

    /**
     * The set names above the circles, their bottom at $topEdge, and C's
     * below them, its top at $bottomEdge.
     *
     * @param array<string, array{float, LabelLines, ?LabelLines, TextStyle, TextStyle}> $labels
     *
     * @return list<TextNode>
     */
    private function setLabelNodes(array $labels, float $originX, float $topEdge, float $bottomEdge): array
    {
        $nodes = [];
        foreach ($labels as $id => [$x, $name, $count, $nameStyle, $countStyle]) {
            $height = $name->height + ($count->height ?? 0.0);
            $top = 'C' === $id ? $bottomEdge : $topEdge - $height;
            $nodes = [...$nodes, ...$name->nodes($originX + $x, $top, $nameStyle)];
            if (null !== $count) {
                $nodes = [...$nodes, ...$count->nodes($originX + $x, $top + $name->height, $countStyle)];
            }
        }

        return $nodes;
    }

    /**
     * The color a region shows: the circles over it, painted in set order
     * at the fill opacity over the background.
     */
    private function regionFill(string $region, VennDiagram $diagram, Theme $theme): string
    {
        $fill = $theme->backgroundColor;
        foreach ($diagram->sets as $index => $set) {
            if (str_contains($region, $set->id)) {
                $fill = Contrast::over($theme->accentColors[$index % \count($theme->accentColors)], self::FILL_OPACITY, $fill);
            }
        }

        return $fill;
    }

    private function percentInsets(float $width, float $height, float $percent): Insets
    {
        return new Insets(
            $height * $percent / 100.0,
            $width * $percent / 100.0,
            $height * $percent / 100.0,
            $width * $percent / 100.0,
        );
    }

    /**
     * Approximate centroid of every addressable region, in circle-relative
     * coordinates (x = 0 at the arrangement center, y = 0 at the circles' top).
     *
     * @param array<string, array{float, float}> $centers circle centers keyed by set id
     *
     * @return array<string, array{float, float}>
     */
    private function regionAnchors(array $centers, float $radius): array
    {
        if (!isset($centers['C'])) {
            return [
                'A' => [$centers['A'][0] - self::EXCLUSIVE_OFFSET_TWO * $radius, $centers['A'][1]],
                'B' => [$centers['B'][0] + self::EXCLUSIVE_OFFSET_TWO * $radius, $centers['B'][1]],
                'AB' => [0.0, $centers['A'][1]],
            ];
        }

        $centroid = [
            ($centers['A'][0] + $centers['B'][0] + $centers['C'][0]) / 3.0,
            ($centers['A'][1] + $centers['B'][1] + $centers['C'][1]) / 3.0,
        ];

        $anchors = ['ABC' => $centroid];
        foreach (['A', 'B', 'C'] as $id) {
            $anchors[$id] = $this->awayFrom($centers[$id], $centroid, self::EXCLUSIVE_OFFSET_THREE * $radius);
        }
        foreach ([['A', 'B', 'C'], ['A', 'C', 'B'], ['B', 'C', 'A']] as [$first, $second, $opposite]) {
            $midpoint = [
                ($centers[$first][0] + $centers[$second][0]) / 2.0,
                ($centers[$first][1] + $centers[$second][1]) / 2.0,
            ];
            $anchors[$first.$second] = $this->awayFrom($midpoint, $centers[$opposite], self::PAIR_OFFSET_THREE * $radius);
        }

        return $anchors;
    }

    /**
     * Returns $point pushed $offset further away from $reference.
     *
     * @param array{float, float} $point
     * @param array{float, float} $reference
     *
     * @return array{float, float}
     */
    private function awayFrom(array $point, array $reference, float $offset): array
    {
        $dx = $point[0] - $reference[0];
        $dy = $point[1] - $reference[1];
        $length = sqrt($dx * $dx + $dy * $dy);
        if ($length <= 0.0) {
            return $point;
        }

        return [$point[0] + $offset * $dx / $length, $point[1] + $offset * $dy / $length];
    }
}
