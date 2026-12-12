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
use Atelier\Layout\Alignment;
use Atelier\Layout\Element\TextBlock;
use Atelier\Layout\Geometry\BoxModel;
use Atelier\Layout\Geometry\Insets;
use Atelier\Layout\Geometry\Rect;
use Atelier\Layout\LayoutContext;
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
 * at approximate region centroids. When the diagram opts in, a set ->
 * color legend sits at the bottom left.
 */
final class VennLayoutEngine
{
    /** Circle radius, in theme spacing units (grown to fit wide region labels). */
    private const float RADIUS_UNITS = 10.0;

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

        // Radius from theme spacing, grown for label pressure without letting
        // long prose turn the whole Venn into a text billboard.
        $radius = self::RADIUS_UNITS * $unit;
        foreach ($diagram->regionLabels as $label) {
            $width = min(12.0 * $unit, $this->textMeasurer->measureLine($label->text, $theme->fontSize)->width);
            $radius = max($radius, $width / 2.0 + $unit);
        }

        $distance = self::CENTER_DISTANCE_FACTOR * $radius;
        $isTriple = 3 === \count($diagram->sets);
        $rowOffset = $distance * sqrt(3.0) / 2.0;

        // Relative coordinates: x = 0 at the arrangement center, y = 0 at the top of the circles.
        $centers = [
            'A' => [-$distance / 2.0, $radius],
            'B' => [$distance / 2.0, $radius],
        ];
        if ($isTriple) {
            $centers['C'] = [0.0, $radius + $rowOffset];
        }
        $circlesHeight = $isTriple ? 2.0 * $radius + $rowOffset : 2.0 * $radius;
        $regionAnchors = $this->regionAnchors($centers, $radius);
        [$setLabels, $topBand, $bottomBand] = $this->setLabels($diagram, $theme, $centers, $radius);

        // Horizontal extent: circles plus anything text might overhang, all symmetric about x = 0.
        $halfWidth = $distance / 2.0 + $radius;
        foreach ($setLabels as [$x, $name, $count]) {
            $halfWidth = max($halfWidth, abs($x) + max($name->width, $count->width ?? 0.0) / 2.0);
        }
        foreach ($diagram->regionLabels as $region => $label) {
            $width = min($this->regionBoxWidth($isTriple, $radius, $unit), $this->textMeasurer->measureLine($label->text, 0.86 * $theme->fontSize)->width);
            $halfWidth = max($halfWidth, abs($regionAnchors[$region][0]) + $width / 2.0);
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
        $nodes = [...$nodes, ...$this->setLabelNodes($setLabels, $theme, $offsetX, $circlesTop - $labelGap, $circlesBottom + $labelGap)];

        $regionFontSize = 0.86 * $theme->fontSize;
        $regionBoxHeight = 3.4 * $this->textMeasurer->measureLine('M', $theme->fontSize)->height;
        foreach (VennDiagram::REGIONS as $region) {
            $label = $diagram->regionLabels[$region] ?? null;
            if (null === $label) {
                continue;
            }
            [$x, $y] = $regionAnchors[$region];
            $boxWidth = $this->regionBoxWidth($isTriple, $radius, $unit);
            $nodes = [...$nodes, ...$this->regionNodes($region, $label->text, $regionFontSize, new Rect($offsetX + $x - $boxWidth / 2.0, $circlesTop + $y - $regionBoxHeight / 2.0, $boxWidth, $regionBoxHeight), $diagram, $theme, false)];
        }

        if (null !== $legend) {
            $nodes = [...$nodes, ...$this->legends->nodes($legend, $theme, $margin, $legendTop)];
        }

        return new Scene($canvasWidth, $canvasHeight, $theme->backgroundColor, $nodes, title: $diagram->title?->text);
    }

    /**
     * The schematic fitted to a fixed canvas: the set names keep their
     * bands outside the circles, which shrink to leave them room.
     */
    private function layoutTargeted(VennDiagram $diagram, Theme $theme, float $canvasWidth, float $canvasHeight): Scene
    {
        $outer = new Rect(0.0, 0.0, $canvasWidth, $canvasHeight);
        $content = (new BoxModel($outer, $this->percentInsets($canvasWidth, $canvasHeight, $diagram->paddingPercent)))->contentRect();
        $isTriple = 3 === \count($diagram->sets);
        $distanceFactor = self::CENTER_DISTANCE_FACTOR;
        // The circles are 2 + d wide and, for three sets, 2 + d * sqrt(3) / 2 high, in radii.
        $heightFactor = $isTriple ? 2.0 + $distanceFactor * sqrt(3.0) / 2.0 : 2.0;
        $labelGap = self::LABEL_GAP_UNITS * $theme->spacingUnit;
        $fit = static fn (float $bands): float => max(0.0, min($content->width / (2.0 + $distanceFactor), ($content->height - $bands) / $heightFactor));
        $relative = static function (float $radius) use ($distanceFactor, $isTriple): array {
            $distance = $distanceFactor * $radius;
            $centers = ['A' => [-$distance / 2.0, $radius], 'B' => [$distance / 2.0, $radius]];
            if ($isTriple) {
                $centers['C'] = [0.0, $radius + $distance * sqrt(3.0) / 2.0];
            }

            return $centers;
        };

        // The bands depend on how the names wrap, which depends on the radius: measured at the radius
        // without them, then again at the radius they leave.
        $radius = $fit(0.0);
        // Each name keeps to its own half of the canvas.
        $maxWidth = $content->width / 2.0 - $theme->spacingUnit;
        [, $topBand, $bottomBand] = $this->setLabels($diagram, $theme, $relative($radius), $radius, $maxWidth);
        $radius = $fit($topBand + $labelGap + ($isTriple ? $bottomBand + $labelGap : 0.0));
        $centers = $relative($radius);
        [$setLabels, $topBand, $bottomBand] = $this->setLabels($diagram, $theme, $centers, $radius, $maxWidth);

        $circlesHeight = $heightFactor * $radius;
        $used = $topBand + $labelGap + $circlesHeight + ($isTriple ? $labelGap + $bottomBand : 0.0);
        $circlesTop = $content->y + ($content->height - $used) / 2.0 + $topBand + $labelGap;
        $centerX = $content->x + $content->width / 2.0;
        $strokeWidth = $diagram->circleStrokeWidth > 0.0 ? $diagram->circleStrokeWidth : $theme->strokeWidth;

        $nodes = $this->circles($diagram, $theme, $centers, $radius, $centerX, $circlesTop, $strokeWidth, $diagram->circleStrokeWidth > 0.0 ? $theme->nodeStrokeColor : null);
        $nodes = [...$nodes, ...$this->setLabelNodes($setLabels, $theme, $centerX, $circlesTop - $labelGap, $circlesTop + $circlesHeight + $labelGap)];

        $regionAnchors = $this->regionAnchors($centers, $radius);
        foreach (VennDiagram::REGIONS as $region) {
            $label = $diagram->regionLabels[$region] ?? null;
            if (null === $label || !isset($regionAnchors[$region])) {
                continue;
            }
            [$x, $y] = $regionAnchors[$region];
            $boxWidth = min($radius, $this->regionBoxWidth($isTriple, $radius, 1_000.0));
            // Two sets leave a region as tall as the radius; three, half of it.
            $boxHeight = $isTriple ? $radius / 2.0 : $radius;
            $safe = $this->insetBy(new Rect($centerX + $x - $boxWidth / 2.0, $circlesTop + $y - $boxHeight / 2.0, $boxWidth, $boxHeight), $diagram->innerPaddingPercent);
            $nodes = [...$nodes, ...$this->regionNodes($region, $label->text, $theme->fontSize, $safe, $diagram, $theme, true)];
        }

        return new Scene($canvasWidth, $canvasHeight, $theme->backgroundColor, $nodes, title: $diagram->title?->text);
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
     * circle for C), and its cardinality, with the x of their center and
     * the depth of the band above and below the circles.
     *
     * @param array<string, array{float, float}> $centers
     *
     * @return array{array<string, array{float, LabelLines, ?LabelLines}>, float, float}
     */
    private function setLabels(VennDiagram $diagram, Theme $theme, array $centers, float $radius, float $maxWidth = \PHP_FLOAT_MAX): array
    {
        $nameStyle = new TextStyle($theme->fontFamily, $theme->fontSize, FontWeight::Bold, TextAnchor::Middle, $theme->textColor);
        $countStyle = new TextStyle($theme->fontFamily, self::CARDINALITY_SCALE * $theme->fontSize, FontWeight::Normal, TextAnchor::Middle, $theme->mutedTextColor);
        $labels = [];
        $bands = ['top' => 0.0, 'bottom' => 0.0];
        $gap = $theme->spacingUnit;
        foreach ($diagram->sets as $set) {
            // A and B share the band above: each name takes the outer side of the middle, at least the
            // outer half of its circle, and more, outward, up to the wrap width when it needs it.
            $width = 'C' === $set->id ? 2.0 * $radius : max(1.6 * $radius - $gap, min(self::NAME_WRAP_UNITS * $theme->spacingUnit, $this->textMeasurer->measureLine($set->label, $theme->fontSize, FontWeight::Bold)->width));
            $width = min($width, $maxWidth);
            $x = match ($set->id) {
                'A' => -$gap - $width / 2.0,
                'B' => $gap + $width / 2.0,
                default => $centers['C'][0],
            };
            $name = LabelLines::of($this->textMeasurer, $set->label, $nameStyle, $width);
            $count = null === $set->cardinality ? null : LabelLines::of($this->textMeasurer, '('.$set->cardinality.')', $countStyle);
            $labels[$set->id] = [$x, $name, $count];
            $band = 'C' === $set->id ? 'bottom' : 'top';
            $bands[$band] = max($bands[$band], $name->height + ($count->height ?? 0.0));
        }

        return [$labels, $bands['top'], $bands['bottom']];
    }

    /**
     * The set names above the circles, their bottom at $topEdge, and C's
     * below them, its top at $bottomEdge.
     *
     * @param array<string, array{float, LabelLines, ?LabelLines}> $labels
     *
     * @return list<TextNode>
     */
    private function setLabelNodes(array $labels, Theme $theme, float $originX, float $topEdge, float $bottomEdge): array
    {
        $nameStyle = new TextStyle($theme->fontFamily, $theme->fontSize, FontWeight::Bold, TextAnchor::Middle, $theme->textColor);
        $countStyle = new TextStyle($theme->fontFamily, self::CARDINALITY_SCALE * $theme->fontSize, FontWeight::Normal, TextAnchor::Middle, $theme->mutedTextColor);
        $nodes = [];
        foreach ($labels as $id => [$x, $name, $count]) {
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
     * How wide a region label may be: with two sets, 0.9 radius, which
     * keeps a gap between the crescents' labels and the lens's.
     */
    private function regionBoxWidth(bool $isTriple, float $radius, float $unit): float
    {
        return $isTriple ? max(5.0 * $unit, min(12.0 * $unit, 0.85 * $radius)) : 0.9 * $radius;
    }

    /**
     * A region's label, centered in $box, in the ink that reads on the region.
     *
     * @return list<TextNode>
     */
    private function regionNodes(string $region, string $text, float $fontSize, Rect $box, VennDiagram $diagram, Theme $theme, bool $breakWords): array
    {
        $style = new TextStyle($theme->fontFamily, $fontSize, FontWeight::Normal, TextAnchor::Middle, $theme->inkOn($this->regionFill($region, $diagram, $theme)));
        $block = TextBlock::of('venn.region.'.$region, $text, $fontSize)
            ->lineHeight(self::LINE_HEIGHT)
            ->align(Alignment::Center, Alignment::Center);
        if ($breakWords) {
            $block = $block->breakWords();
        }
        $nodes = [];
        foreach ($block->layout(new LayoutContext(textMeasurer: $this->textMeasurer), $box)->lines as $line) {
            $nodes[] = new TextNode($line->frame->x + $line->frame->width / 2.0, $line->baseline, $line->text, $style);
        }

        return $nodes;
    }

    private function insetBy(Rect $box, float $percent): Rect
    {
        return (new BoxModel($box, $this->percentInsets($box->width, $box->height, $percent)))->contentRect();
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

        return [$point[0] + $offset * $dx / $length, $point[1] + $offset * $dy / $length];
    }
}
