<?php

declare(strict_types=1);

namespace Atelier\Diagram\Layout\Flow;

use Atelier\Diagram\Flow\Flowchart;
use Atelier\Diagram\Flow\FlowLine;
use Atelier\Diagram\Flow\FlowNode;
use Atelier\Diagram\Flow\FlowShape;
use Atelier\Diagram\Layout\Graph\Graph;
use Atelier\Diagram\Layout\Graph\GraphClusters;
use Atelier\Diagram\Layout\Graph\GraphLayout;
use Atelier\Diagram\Layout\Support\ArrowHeadFactory;
use Atelier\Diagram\Layout\Support\ConnectionLabelArtist;
use Atelier\Diagram\Layout\Support\LabelLines;
use Atelier\Diagram\Layout\Support\LabelSpace;
use Atelier\Diagram\Layout\Support\PathData;
use Atelier\Diagram\Layout\Support\ThemeTextMeasurer;
use Atelier\Diagram\Layout\Support\TitleArtist;
use Atelier\Diagram\Model\LineStyle;
use Atelier\Diagram\Model\Style;
use Atelier\Diagram\Scene\CircleNode;
use Atelier\Diagram\Scene\LineNode;
use Atelier\Diagram\Scene\NodeInterface;
use Atelier\Diagram\Scene\PathNode;
use Atelier\Diagram\Scene\RectNode;
use Atelier\Diagram\Scene\Scene;
use Atelier\Diagram\Scene\Style\ShapeStyle;
use Atelier\Diagram\Scene\Style\StrokeLineCap;
use Atelier\Diagram\Scene\Style\StrokeLineJoin;
use Atelier\Diagram\Scene\Style\TextAnchor;
use Atelier\Diagram\Scene\Style\TextStyle;
use Atelier\Diagram\Theme\Theme;
use Atelier\Layout\Connection\ConnectionLabelPlacement;
use Atelier\Layout\Connection\OrthogonalConnection;
use Atelier\Layout\Connection\Port;
use Atelier\Layout\Connection\PortSide;
use Atelier\Layout\Geometry\Point;
use Atelier\Layout\Geometry\Rect;
use Atelier\Layout\Geometry\Size;
use Atelier\Layout\Text\FontWeight;
use Atelier\Layout\Text\TextMeasurerInterface;

/**
 * Lays out a flowchart as ranked shapes joined by orthogonal edges.
 *
 * GraphLayout ranks, places and routes; this engine sizes the shapes, ends
 * the edges on their outlines, places the labels and draws.
 */
final class FlowchartLayoutEngine
{
    /** Mermaid's flowchart wrapping width, 200px, in spacing units. */
    private const float WRAP_UNITS = 25.0;

    private const float DIAMOND_WRAP_UNITS = 16.0;

    /** A diamond at most this many times as wide as it is tall. */
    private const float DIAMOND_MAX_ASPECT = 2.4;

    private readonly TitleArtist $titles;

    private readonly ArrowHeadFactory $arrowHeads;

    private readonly ConnectionLabelArtist $connectionLabels;

    private readonly GraphLayout $graphs;

    public function __construct(
        private readonly TextMeasurerInterface $measurer = new ThemeTextMeasurer(),
    ) {
        $this->titles = new TitleArtist($this->measurer);
        $this->arrowHeads = new ArrowHeadFactory();
        $this->connectionLabels = new ConnectionLabelArtist($this->measurer);
        $this->graphs = new GraphLayout();
    }

    public function layout(Flowchart $flowchart, Theme $theme): Scene
    {
        $su = $theme->spacingUnit;
        $margin = 4.0 * $su;
        $arrangement = $this->arrange($flowchart, $theme);
        $frames = $arrangement->frames;
        $width = $arrangement->width;
        $height = $arrangement->height;

        /** @var list<NodeInterface> $nodes */
        $nodes = [];
        // The title is centred once routing has settled the width.
        $titleAt = \count($nodes);

        $clusterStyle = new ShapeStyle($theme->backgroundColor, $theme->mutedTextColor, $theme->strokeWidth, opacity: 0.85);
        $clusterTextStyle = self::clusterTextStyle($theme);
        foreach ($arrangement->clusters as $id => $cluster) {
            // The theme, then the subgraph's classes and style on top.
            $styled = $flowchart->styles->forElement((string) $id);
            $ownStyle = null === $styled ? $clusterStyle : new ShapeStyle(
                $styled->fill() ?? $clusterStyle->fill,
                $styled->stroke() ?? $clusterStyle->stroke,
                $styled->strokeWidth() ?? $clusterStyle->strokeWidth,
                true === $styled->dashed() ? LineStyle::Dashed : LineStyle::Solid,
                opacity: null === $styled->fill() ? $clusterStyle->opacity : null,
            );
            $nodes[] = new RectNode($cluster->x, $cluster->y, $cluster->width, $cluster->height, $ownStyle, 6.0);
            // The title has room of its own above the cluster's contents;
            // an edge crossing it is drawn over it.
            $title = $arrangement->clusterTitles[$id];
            $nodes = [...$nodes, ...$arrangement->titleLines[$id]->nodes($title->x, $title->y, null === $styled?->color() ? $clusterTextStyle : new TextStyle($theme->fontFamily, $clusterTextStyle->fontSize, FontWeight::Bold, TextAnchor::Start, $styled->color()))];
        }

        /** @var list<NodeInterface> $edgeLabelNodes */
        $edgeLabelNodes = array_merge([], ...$arrangement->labels);
        $edgeIndex = 0;
        foreach ($flowchart->edges as $index => $edge) {
            $connection = $arrangement->connections[$index];
            $start = $connection->startPoint();
            $end = $connection->endPoint();
            $weight = FlowLine::Thick === $edge->line ? 2.0 : 1.0;
            $styled = $flowchart->styles->forLink($edgeIndex++);
            $stroke = $styled?->stroke() ?? $theme->edgeColor;
            $lineStyle = FlowLine::Dotted === $edge->line ? LineStyle::Dotted : LineStyle::Solid;
            $edgeStyle = new ShapeStyle(
                stroke: $stroke,
                strokeWidth: $styled?->strokeWidth() ?? $weight * $theme->strokeWidth,
                lineStyle: match ($styled?->dashed()) {
                    true => LineStyle::Dashed,
                    false => LineStyle::Solid,
                    null => $lineStyle,
                },
                strokeLineCap: StrokeLineCap::Round,
                strokeLineJoin: StrokeLineJoin::Round,
            );
            if ($connection->isStraight()) {
                $nodes[] = new LineNode($start->x, $start->y, $end->x, $end->y, $edgeStyle);
            } else {
                $nodes[] = new PathNode(PathData::connection($connection), $edgeStyle);
            }
            $head = $this->arrowHeads->node($edge->head, $end->x, $end->y, $connection->tipTangent->x, $connection->tipTangent->y, (0.9 + 0.25 * $weight) * $su, (0.35 + 0.1 * $weight) * $su, $stroke, $theme->strokeWidth);
            if (null !== $head) {
                $nodes[] = $head;
            }
        }

        if (null !== $flowchart->title) {
            array_splice($nodes, $titleAt, 0, [$this->titles->node($flowchart->title, $theme, $width / 2.0, $margin)]);
        }

        foreach ($flowchart->nodes as $node) {
            // The theme, then the node's classes and style on top.
            $styled = $flowchart->styles->forElement($node->id);
            $nodeStyle = new ShapeStyle(
                $styled?->fill() ?? $theme->nodeFillColor,
                $styled?->stroke() ?? $theme->nodeStrokeColor,
                $styled?->strokeWidth() ?? $theme->strokeWidth,
                true === $styled?->dashed() ? LineStyle::Dashed : LineStyle::Solid,
            );
            // A fill without a text color gets whichever theme ink reads on it.
            $fill = $styled?->fill();
            $textStyle = new TextStyle($theme->fontFamily, $theme->fontSize, self::weight($styled), TextAnchor::Middle, $styled?->color() ?? (null === $fill ? $theme->textColor : $theme->inkOn($fill)));
            $frame = $frames[$node->id];
            $nodes = [...$nodes, ...$this->shapeNodes($node->shape, $frame, $nodeStyle, $su)];
            $label = $arrangement->nodeLabels[$node->id];
            $textTop = $frame->y + ($frame->height - $label->height) / 2.0 + (FlowShape::Cylinder === $node->shape ? 0.5 * $su : 0.0);
            $nodes = [...$nodes, ...$label->nodes($frame->x + $frame->width / 2.0, $textTop, $textStyle)];
        }

        return new Scene($width, $height, $theme->backgroundColor, [...$nodes, ...$edgeLabelNodes], title: $flowchart->title?->text);
    }

    /**
     * Where every node and edge goes, before anything is drawn.
     *
     * @internal
     */
    public function arrange(Flowchart $flowchart, Theme $theme): FlowchartArrangement
    {
        $su = $theme->spacingUnit;
        $margin = 4.0 * $su;
        $hasEdgeLabels = [] !== array_filter($flowchart->edges, static fn ($edge): bool => null !== $edge->label);
        $labelStyle = new TextStyle($theme->fontFamily, 0.85 * $theme->fontSize, FontWeight::Normal, TextAnchor::Middle, $theme->textColor);
        $labelRoom = [];
        foreach ($flowchart->edges as $index => $edge) {
            if (null !== $edge->label) {
                $labelRoom[$index] = $this->connectionLabels->room($edge->label->text, $theme, $labelStyle);
            }
        }

        /** @var array<string, LabelLines> $nodeLabels */
        $nodeLabels = [];
        $sizes = [];
        foreach ($flowchart->nodes as $node) {
            $nodeLabels[$node->id] = $this->nodeLabel($node, $theme, self::weight($flowchart->styles->forElement($node->id)));
            $sizes[$node->id] = $this->nodeSize($node, $nodeLabels[$node->id], $theme);
        }

        $clusters = self::clusters($flowchart);
        $clusterTextStyle = self::clusterTextStyle($theme);
        $titleMetrics = [];
        $titleSizes = [];
        foreach ($clusters->labels as $id => $label) {
            $metrics = $titleMetrics[$id] = LabelLines::of($this->measurer, $label, $clusterTextStyle);
            $titleSizes[$id] = new Size($metrics->width, $metrics->height);
        }

        $graph = new Graph(
            $sizes,
            array_map(static fn ($edge): array => [$edge->from, $edge->to], $flowchart->edges),
            $flowchart->direction,
            $labelRoom,
            $clusters,
            $titleSizes,
            // The router widens the gaps its bends and labels need.
            nodeGap: ($hasEdgeLabels ? 4.5 : 3.0) * $su,
            rankGap: 7.0 * $su,
        );
        $placed = $this->graphs->arrange($graph, $su, $margin, $margin + $this->titles->blockHeight($flowchart->title, $theme), 360.0, 220.0);
        $frames = $placed->frames;
        $connections = $placed->connections;

        $shapes = [];
        foreach ($flowchart->nodes as $node) {
            $shapes[$node->id] = $node->shape;
        }
        $onOutlines = [];
        foreach ($flowchart->edges as $index => $edge) {
            $onOutlines[] = $this->onOutlines($connections[$index], $shapes[$edge->from], $frames[$edge->from], $shapes[$edge->to], $frames[$edge->to], $su);
        }

        // Labels keep clear of the nodes, the cluster titles and borders,
        // the other edges and the labels placed before them.
        $space = LabelSpace::of($frames, 8.0 * $su)->within(new Rect(0.0, 0.0, $placed->width, $placed->height));
        foreach ($onOutlines as $index => $connection) {
            $space->addPath($connection->points, $index);
        }
        foreach ($placed->clusters as $id => $frame) {
            $space->add($placed->clusterTitles[$id]);
            foreach (self::borders($frame) as $border) {
                $space->add($border);
            }
        }
        $labels = [];
        $labelFrames = [];
        foreach ($flowchart->edges as $index => $edge) {
            if (null === $edge->label) {
                continue;
            }
            $color = $flowchart->styles->forLink($index)?->color();
            $label = $this->connectionLabels->place($edge->label->text, $onOutlines[$index], $space, $theme, null === $color ? $labelStyle : new TextStyle($labelStyle->fontFamily, $labelStyle->fontSize, $labelStyle->fontWeight, $labelStyle->anchor, $color), $edge->from === $edge->to ? ConnectionLabelPlacement::Below : ConnectionLabelPlacement::Centered, $index);
            $labels[$index] = $label['nodes'];
            $space->add($labelFrames[$index] = $label['frame']);
        }

        return new FlowchartArrangement($placed->width, $placed->height, $frames, $onOutlines, $placed->clusters, $placed->clusterTitles, $labels, $labelFrames, $placed->passes, $nodeLabels, $titleMetrics);
    }

    /**
     * The flowchart's subgraphs as clusters.
     *
     * @internal
     */
    public static function clusters(Flowchart $flowchart): GraphClusters
    {
        return GraphClusters::of(
            array_map(static fn (FlowNode $node): string => $node->id, $flowchart->nodes),
            array_map(static fn ($subgraph): array => ['id' => $subgraph->id, 'label' => $subgraph->label, 'parent' => $subgraph->parentId, 'nodes' => array_map(strval(...), $subgraph->nodeIds)], $flowchart->subgraphs),
        );
    }

    /**
     * The four sides of a frame as thin rects.
     *
     * @return list<Rect>
     */
    private static function borders(Rect $frame): array
    {
        return [
            new Rect($frame->x, $frame->y - 1.0, $frame->width, 2.0),
            new Rect($frame->x + $frame->width - 1.0, $frame->y, 2.0, $frame->height),
            new Rect($frame->x, $frame->y + $frame->height - 1.0, $frame->width, 2.0),
            new Rect($frame->x - 1.0, $frame->y, 2.0, $frame->height),
        ];
    }

    /**
     * The label broken at each "\n" and wrapped as Mermaid wraps it, at 200px
     * on the default theme. A diamond wraps narrower, or it grows long and flat.
     */
    private function nodeLabel(FlowNode $node, Theme $theme, FontWeight $weight): LabelLines
    {
        $maxWidth = (FlowShape::Diamond === $node->shape ? self::DIAMOND_WRAP_UNITS : self::WRAP_UNITS) * $theme->spacingUnit;

        return LabelLines::of($this->measurer, $node->label, new TextStyle($theme->fontFamily, $theme->fontSize, $weight), $maxWidth);
    }

    private function nodeSize(FlowNode $node, LabelLines $label, Theme $theme): Size
    {
        $su = $theme->spacingUnit;
        $width = max(10.0 * $su, $label->width + 5.0 * $su, $theme->minNodeWidth ?? 0.0);
        $height = max($label->height + 3.0 * $su, $theme->minNodeHeight ?? 0.0);

        switch ($node->shape) {
            case FlowShape::Rectangle:
            case FlowShape::Rounded:
                break;
            case FlowShape::Subroutine:
                $width += 2.0 * $su;
                break;
            case FlowShape::Stadium:
            case FlowShape::Hexagon:
                $width += $height / 2.0;
                break;
            case FlowShape::Cylinder:
                $height += 2.0 * $su;
                break;
            case FlowShape::Circle:
                // The corners of a label on several lines reach past its width.
                $width = $height = max($label->width + 3.0 * $su, $height, hypot($label->width, $label->height) + 2.0 * $su);
                break;
            case FlowShape::Diamond:
                // The label box must fit inside the rhombus: tw / w + th / h <= 1.
                $tw = $label->width;
                $th = $label->height;
                $height = max($th + 4.0 * $su, $theme->minNodeHeight ?? 0.0);
                $width = $tw / (1.0 - $th / $height) + 2.0 * $su;
                if ($width > self::DIAMOND_MAX_ASPECT * $height) {
                    // Too flat: the smallest rhombus of that aspect the label fits,
                    // from tw·h / (h − th) + 2su = aspect·h.
                    $b = self::DIAMOND_MAX_ASPECT * $th + $tw + 2.0 * $su;
                    $height = ($b + sqrt($b * $b - 8.0 * self::DIAMOND_MAX_ASPECT * $su * $th)) / (2.0 * self::DIAMOND_MAX_ASPECT);
                    $width = self::DIAMOND_MAX_ASPECT * $height;
                }
                $width = max(10.0 * $su, $width, $theme->minNodeWidth ?? 0.0);
                break;
        }

        return new Size($width, $height);
    }

    /**
     * The same connection with each end moved in from its node's frame to
     * the shape's outline, along the leg that reaches it.
     */
    private function onOutlines(OrthogonalConnection $connection, FlowShape $fromShape, Rect $from, FlowShape $toShape, Rect $to, float $su): OrthogonalConnection
    {
        $start = self::inward($connection->start, $fromShape, $from, $su);
        $end = self::inward($connection->end, $toShape, $to, $su);
        $points = [$start, ...\array_slice($connection->points, 1, -1), $end];

        return new OrthogonalConnection(
            new Port($start, $connection->start->side),
            new Port($end, $connection->end->side),
            $points,
            OrthogonalConnection::segmentsForPoints($points),
            $connection->labelPoint,
            $connection->tipTangent,
        );
    }

    /**
     * Where a port on the frame meets the outline of the shape drawn in it.
     */
    private static function inward(Port $port, FlowShape $shape, Rect $frame, float $su): Point
    {
        $vertical = PortSide::Top === $port->side || PortSide::Bottom === $port->side;
        // Half the side the port is on, half the frame across it, and how far the port is off the side's middle.
        [$half, $depth, $offset] = $vertical
            ? [$frame->width / 2.0, $frame->height / 2.0, abs($port->point->x - $frame->x - $frame->width / 2.0)]
            : [$frame->height / 2.0, $frame->width / 2.0, abs($port->point->y - $frame->y - $frame->height / 2.0)];
        $offset = min($offset, $half);

        $inset = match ($shape) {
            FlowShape::Diamond => $depth * $offset / $half,
            FlowShape::Circle => self::arcInset($half, $offset),
            FlowShape::Stadium => $vertical
                ? self::arcInset($depth, max(0.0, $offset - ($half - $depth)))
                : self::arcInset($half, $offset),
            // The slanted sides span a quarter of the height across and half of it down.
            FlowShape::Hexagon => $vertical ? max(0.0, $offset - ($half - $depth / 2.0)) * 2.0 : $offset / 2.0,
            FlowShape::Cylinder => $vertical ? self::ellipseInset($half, min($su, $frame->height / 5.0), $offset) : 0.0,
            default => 0.0,
        };

        return match ($port->side) {
            PortSide::Top => new Point($port->point->x, $port->point->y + $inset),
            PortSide::Bottom => new Point($port->point->x, $port->point->y - $inset),
            PortSide::Left => new Point($port->point->x + $inset, $port->point->y),
            PortSide::Right => new Point($port->point->x - $inset, $port->point->y),
        };
    }

    /**
     * How far a circular arc of the given radius lies inside the line it
     * touches, at the given distance from the touching point.
     */
    private static function arcInset(float $radius, float $offset): float
    {
        return $radius - sqrt(max(0.0, $radius * $radius - $offset * $offset));
    }

    private static function ellipseInset(float $rx, float $ry, float $offset): float
    {
        return $ry * (1.0 - sqrt(max(0.0, 1.0 - ($offset / $rx) ** 2)));
    }

    private static function clusterTextStyle(Theme $theme): TextStyle
    {
        return new TextStyle($theme->fontFamily, 0.85 * $theme->fontSize, FontWeight::Bold, TextAnchor::Start, $theme->mutedTextColor);
    }

    private static function weight(?Style $style): FontWeight
    {
        return true === $style?->bold() ? FontWeight::Bold : FontWeight::Normal;
    }

    /**
     * @return list<NodeInterface>
     */
    private function shapeNodes(FlowShape $shape, Rect $frame, ShapeStyle $style, float $su): array
    {
        $x = $frame->x;
        $y = $frame->y;
        $w = $frame->width;
        $h = $frame->height;
        $n = PathData::number(...);

        switch ($shape) {
            case FlowShape::Rectangle:
                return [new RectNode($x, $y, $w, $h, $style, 4.0)];
            case FlowShape::Rounded:
                return [new RectNode($x, $y, $w, $h, $style, min($h / 2.0, 1.5 * $su))];
            case FlowShape::Stadium:
                return [new RectNode($x, $y, $w, $h, $style, $h / 2.0)];
            case FlowShape::Circle:
                return [new CircleNode($x + $w / 2.0, $y + $h / 2.0, min($w, $h) / 2.0, $style)];
            case FlowShape::Subroutine:
                $rule = ShapeStyle::stroked((string) $style->stroke, $style->strokeWidth);

                return [
                    new RectNode($x, $y, $w, $h, $style, 4.0),
                    new LineNode($x + $su, $y, $x + $su, $y + $h, $rule),
                    new LineNode($x + $w - $su, $y, $x + $w - $su, $y + $h, $rule),
                ];
            case FlowShape::Diamond:
                return [new PathNode(\sprintf(
                    'M %s %s L %s %s L %s %s L %s %s Z',
                    $n($x + $w / 2.0), $n($y),
                    $n($x + $w), $n($y + $h / 2.0),
                    $n($x + $w / 2.0), $n($y + $h),
                    $n($x), $n($y + $h / 2.0),
                ), $style)];
            case FlowShape::Hexagon:
                $inset = $h / 4.0;

                return [new PathNode(\sprintf(
                    'M %s %s L %s %s L %s %s L %s %s L %s %s L %s %s Z',
                    $n($x + $inset), $n($y),
                    $n($x + $w - $inset), $n($y),
                    $n($x + $w), $n($y + $h / 2.0),
                    $n($x + $w - $inset), $n($y + $h),
                    $n($x + $inset), $n($y + $h),
                    $n($x), $n($y + $h / 2.0),
                ), $style)];
            case FlowShape::Cylinder:
                $rx = $w / 2.0;
                $ry = min($su, $h / 5.0);

                return [new PathNode(\sprintf(
                    'M %1$s %2$s A %3$s %4$s 0 0 1 %5$s %2$s A %3$s %4$s 0 0 1 %1$s %2$s V %6$s A %3$s %4$s 0 0 0 %5$s %6$s V %2$s',
                    $n($x), $n($y + $ry), $n($rx), $n($ry), $n($x + $w), $n($y + $h - $ry),
                ), $style)];
        }
    }
}
