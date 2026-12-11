<?php

declare(strict_types=1);

namespace Atelier\Diagram\Layout\Flow;

use Atelier\Diagram\Exception\RuntimeException;
use Atelier\Diagram\Flow\Flowchart;
use Atelier\Diagram\Flow\FlowLine;
use Atelier\Diagram\Flow\FlowNode;
use Atelier\Diagram\Flow\FlowShape;
use Atelier\Diagram\Layout\Support\ArrowHeadFactory;
use Atelier\Diagram\Layout\Support\ConnectionLabelArtist;
use Atelier\Diagram\Layout\Support\LabelLines;
use Atelier\Diagram\Layout\Support\LayeredGraph;
use Atelier\Diagram\Layout\Support\PathData;
use Atelier\Diagram\Layout\Support\RankRouter;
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
use Atelier\Layout\Alignment;
use Atelier\Layout\Element\Frame;
use Atelier\Layout\Element\Grid;
use Atelier\Layout\Geometry\Bounds;
use Atelier\Layout\Geometry\Insets;
use Atelier\Layout\Geometry\Rect;
use Atelier\Layout\Geometry\RectIndex;
use Atelier\Layout\LayoutContext;
use Atelier\Layout\LayoutSolver;
use Atelier\Layout\Text\FontWeight;
use Atelier\Layout\Text\TextMeasurerInterface;

/**
 * Lays out a flowchart as ranked shapes joined by orthogonal edges.
 *
 * Ranking and in-rank ordering come from LayeredGraph; this engine sizes the
 * shapes, places each rank and routes the edges around the nodes in between.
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

    private readonly RankRouter $router;

    public function __construct(
        private readonly TextMeasurerInterface $measurer = new ThemeTextMeasurer(),
    ) {
        $this->titles = new TitleArtist($this->measurer);
        $this->arrowHeads = new ArrowHeadFactory();
        $this->connectionLabels = new ConnectionLabelArtist($this->measurer);
        $this->router = new RankRouter();
    }

    public function layout(Flowchart $flowchart, Theme $theme): Scene
    {
        $su = $theme->spacingUnit;
        $margin = 4.0 * $su;
        $hasEdgeLabels = [] !== array_filter($flowchart->edges, static fn ($edge): bool => null !== $edge->label);
        $rankGap = ($hasEdgeLabels ? 10.0 : 7.0) * $su;
        $nodeGap = ($hasEdgeLabels ? 4.5 : 3.0) * $su;
        $titleHeight = $this->titles->blockHeight($flowchart->title, $theme);
        $leftToRight = $flowchart->direction->isHorizontal();

        /** @var array<string, LabelLines> $labels */
        $labels = [];
        /** @var array<string, array{w: float, h: float}> $sizes */
        $sizes = [];
        foreach ($flowchart->nodes as $node) {
            $labels[$node->id] = $this->nodeLabel($node, $theme, self::weight($flowchart->styles->forElement($node->id)));
            $sizes[$node->id] = $this->nodeSize($node, $labels[$node->id], $theme);
        }
        $clusterTextStyle = new TextStyle($theme->fontFamily, 0.85 * $theme->fontSize, FontWeight::Bold, TextAnchor::Start, $theme->mutedTextColor);
        /** @var array<string, LabelLines> $clusterLabels */
        $clusterLabels = [];
        $clusterLabelExtra = 0.0;
        foreach ($flowchart->subgraphs as $subgraph) {
            $clusterLabels[$subgraph->id] = LabelLines::of($this->measurer, $subgraph->label, $clusterTextStyle);
            $clusterLabelExtra = max($clusterLabelExtra, $clusterLabels[$subgraph->id]->height - LabelLines::LINE_HEIGHT * $clusterTextStyle->fontSize);
        }

        $ranked = $this->ranked($flowchart);
        $rankCount = \count($ranked);
        $rankMaxWidth = [];
        $rankMaxHeight = [];
        $rankSumWidth = [];
        $rankSumHeight = [];
        foreach ($ranked as $rank => $ids) {
            $rankMaxWidth[$rank] = 0.0;
            $rankMaxHeight[$rank] = 0.0;
            $rankSumWidth[$rank] = max(0, \count($ids) - 1) * $nodeGap;
            $rankSumHeight[$rank] = max(0, \count($ids) - 1) * $nodeGap;
            foreach ($ids as $id) {
                $rankMaxWidth[$rank] = max($rankMaxWidth[$rank], $sizes[$id]['w']);
                $rankMaxHeight[$rank] = max($rankMaxHeight[$rank], $sizes[$id]['h']);
                $rankSumWidth[$rank] += $sizes[$id]['w'];
                $rankSumHeight[$rank] += $sizes[$id]['h'];
            }
        }

        if ($leftToRight) {
            $contentWidth = array_sum($rankMaxWidth) + max(0, $rankCount - 1) * $rankGap;
            $contentHeight = max(1.0, max($rankSumHeight));
        } else {
            $contentWidth = max(1.0, max($rankSumWidth));
            $contentHeight = array_sum($rankMaxHeight) + max(0, $rankCount - 1) * $rankGap;
        }

        $clusterLabelHeadroom = [] === $flowchart->subgraphs ? 0.0 : 2.0 * $su + $clusterLabelExtra;
        $width = max(360.0, $contentWidth + 2.0 * $margin);
        $height = max(220.0, $contentHeight + 2.0 * $margin + $titleHeight + $clusterLabelHeadroom);
        $contentLeft = ($width - $contentWidth) / 2.0;
        $contentTop = $margin + $titleHeight + $clusterLabelHeadroom;

        /** @var list<NodeInterface> $nodes */
        $nodes = [];
        // The title is centred once routing has settled the width.
        $titleAt = \count($nodes);

        /** @var array<string, Rect> $frames */
        $frames = [];
        $solver = new LayoutSolver(new LayoutContext(snapStep: 0.5));
        foreach ($ranked as $rank => $ids) {
            if ($leftToRight) {
                $x = $contentLeft + array_sum(\array_slice($rankMaxWidth, 0, $rank)) + $rank * $rankGap;
                $grid = Grid::columns('rank.'.$rank, 1)
                    ->gap(0.0, $nodeGap)
                    ->align(Alignment::Center, Alignment::Center);
                foreach ($ids as $id) {
                    $grid = $grid->add(Frame::preferred('node.'.$id, $sizes[$id]['w'], $sizes[$id]['h']));
                }
                $result = $solver->solve($grid, new Rect($x, $contentTop, $rankMaxWidth[$rank], $contentHeight));
            } else {
                $y = $contentTop + array_sum(\array_slice($rankMaxHeight, 0, $rank)) + $rank * $rankGap;
                $grid = Grid::columns('rank.'.$rank, \count($ids))
                    ->gap($nodeGap)
                    ->align(Alignment::Center, Alignment::Center);
                foreach ($ids as $id) {
                    $grid = $grid->add(Frame::preferred('node.'.$id, $sizes[$id]['w'], $sizes[$id]['h']));
                }
                $result = $solver->solve($grid, new Rect($contentLeft, $y, $contentWidth, $rankMaxHeight[$rank]));
            }

            foreach ($ids as $id) {
                $frame = $result->frameOf('node.'.$id);
                if (null !== $frame) {
                    $frames[$id] = $frame;
                }
            }
        }

        $clusterStyle = new ShapeStyle($theme->backgroundColor, $theme->mutedTextColor, $theme->strokeWidth, opacity: 0.85);
        $labelAvoidRects = $frames;
        /** @var list<NodeInterface> $clusterLabelNodes */
        $clusterLabelNodes = [];
        $subgraphs = $flowchart->subgraphs;
        usort($subgraphs, static fn ($a, $b): int => $a->depth <=> $b->depth);
        foreach ($subgraphs as $subgraph) {
            $label = $clusterLabels[$subgraph->id];
            $cluster = $this->clusterFrame($subgraph->nodeIds, $frames, $su, $label->height - LabelLines::LINE_HEIGHT * $clusterTextStyle->fontSize);
            // The theme, then the subgraph's classes and style on top.
            $styled = $flowchart->styles->forElement($subgraph->id);
            $ownStyle = null === $styled ? $clusterStyle : new ShapeStyle(
                $styled->fill() ?? $clusterStyle->fill,
                $styled->stroke() ?? $clusterStyle->stroke,
                $styled->strokeWidth() ?? $clusterStyle->strokeWidth,
                true === $styled->dashed() ? LineStyle::Dashed : LineStyle::Solid,
                opacity: null === $styled->fill() ? $clusterStyle->opacity : null,
            );
            $nodes[] = new RectNode($cluster->x, $cluster->y, $cluster->width, $cluster->height, $ownStyle, 6.0);
            $labelPaddingX = 0.75 * $su;
            $labelPaddingY = 0.3 * $su;
            $labelFrame = new Rect(
                $cluster->x + $su - $labelPaddingX,
                $cluster->y + 0.65 * $su,
                $label->width + 2.0 * $labelPaddingX,
                $label->height + 2.0 * $labelPaddingY,
            );
            $labelAvoidRects['subgraph.'.$subgraph->id.'.label'] = $labelFrame;
            $clusterLabelNodes[] = new RectNode($labelFrame->x, $labelFrame->y, $labelFrame->width, $labelFrame->height, ShapeStyle::filled($theme->backgroundColor), 0.4 * $su);
            $clusterLabelNodes = [...$clusterLabelNodes, ...$label->nodes($labelFrame->x + $labelPaddingX, $labelFrame->y + $labelPaddingY, null === $styled?->color() ? $clusterTextStyle : new TextStyle($theme->fontFamily, $clusterTextStyle->fontSize, FontWeight::Bold, TextAnchor::Start, $styled->color()))];
        }

        $labelStyle = new TextStyle($theme->fontFamily, 0.85 * $theme->fontSize, FontWeight::Normal, TextAnchor::Middle, $theme->textColor);
        $labelAvoidIndex = RectIndex::from($labelAvoidRects);
        /** @var list<NodeInterface> $edgeLabelNodes */
        $edgeLabelNodes = [];
        $lanes = 0;
        $edgeIndex = 0;
        foreach ($flowchart->edges as $edge) {
            $connection = $this->router->connect($edge->from, $edge->to, $frames, $su, $flowchart->direction, $lanes);
            $start = $connection->startPoint();
            $end = $connection->endPoint();
            foreach ($connection->points as $point) {
                $width = max($width, $point->x + $margin);
                $height = max($height, $point->y + $margin);
            }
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

            if (null !== $edge->label) {
                $edgeLabelNodes = [
                    ...$edgeLabelNodes,
                    ...$this->connectionLabels->nodes($edge->label->text, $connection, $labelAvoidIndex, $theme, null === $styled?->color() ? $labelStyle : new TextStyle($labelStyle->fontFamily, $labelStyle->fontSize, $labelStyle->fontWeight, $labelStyle->anchor, $styled->color())),
                ];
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
            $label = $labels[$node->id];
            $textTop = $frame->y + ($frame->height - $label->height) / 2.0 + (FlowShape::Cylinder === $node->shape ? 0.5 * $su : 0.0);
            $nodes = [...$nodes, ...$label->nodes($frame->x + $frame->width / 2.0, $textTop, $textStyle)];
        }

        return new Scene($width, $height, $theme->backgroundColor, [...$nodes, ...$clusterLabelNodes, ...$edgeLabelNodes], title: $flowchart->title?->text);
    }

    /**
     * @param non-empty-list<string> $nodeIds
     * @param array<string, Rect>    $frames
     * @param float                  $labelExtra the height of the label's lines past the first
     */
    private function clusterFrame(array $nodeIds, array $frames, float $su, float $labelExtra): Rect
    {
        // Every subgraph node id is a placed node (Flowchart's constructor
        // rejects unknown ids) and nodeIds is non-empty, so the lookup below
        // always succeeds and there is at least one rect. The throw asserts
        // that invariant loudly rather than silently dropping the cluster if
        // it is ever violated.
        $rects = array_map(
            static fn (string $nodeId): Rect => $frames[$nodeId]
                ?? throw new RuntimeException(\sprintf('Flowchart subgraph references unplaced node "%s".', $nodeId)),
            $nodeIds,
        );

        $bounds = Bounds::of(...$rects);

        $padding = 1.5 * $su;
        $labelReserve = 4.5 * $su + $labelExtra;
        $cluster = Bounds::expand($bounds, new Insets($labelReserve, $padding, $padding, $padding));

        return new Rect(
            max(0.0, $cluster->x),
            max(0.0, $cluster->y),
            $cluster->width,
            $cluster->height,
        );
    }

    /**
     * Ranks follow the flow; each rank is ordered to keep edges from crossing.
     * Bottom-to-top and right-to-left flows are the same ranks in reverse.
     *
     * @return non-empty-list<list<string>>
     */
    private function ranked(Flowchart $flowchart): array
    {
        $ids = array_map(static fn (FlowNode $node): string => $node->id, $flowchart->nodes);
        $index = array_flip($ids);

        $edges = [];
        foreach ($flowchart->edges as $edge) {
            if ($edge->from !== $edge->to) {
                $edges[] = [$index[$edge->from], $index[$edge->to]];
            }
        }

        $graph = LayeredGraph::of(\count($ids), $edges);
        if ($flowchart->direction->isReversed()) {
            $graph = $graph->reversed();
        }

        $ranked = [];
        foreach ($graph->layers as $layer) {
            $ranked[] = array_map(static fn (int $vertex): string => $ids[$vertex], $layer);
        }

        return [] === $ranked ? [$ids] : $ranked;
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

    /**
     * @return array{w: float, h: float}
     */
    private function nodeSize(FlowNode $node, LabelLines $label, Theme $theme): array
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

        return ['w' => $width, 'h' => $height];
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
