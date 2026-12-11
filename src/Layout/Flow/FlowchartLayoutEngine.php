<?php

declare(strict_types=1);

namespace Atelier\Diagram\Layout\Flow;

use Atelier\Diagram\Flow\Flowchart;
use Atelier\Diagram\Flow\FlowLine;
use Atelier\Diagram\Flow\FlowNode;
use Atelier\Diagram\Flow\FlowShape;
use Atelier\Diagram\Layout\Support\ArrowHeadFactory;
use Atelier\Diagram\Layout\Support\ConnectionLabelArtist;
use Atelier\Diagram\Layout\Support\LabelLines;
use Atelier\Diagram\Layout\Support\LayeredGraph;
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
use Atelier\Layout\Connection\OrthogonalConnection;
use Atelier\Layout\Connection\Port;
use Atelier\Layout\Connection\PortSide;
use Atelier\Layout\Geometry\Bounds;
use Atelier\Layout\Geometry\Insets;
use Atelier\Layout\Geometry\Point;
use Atelier\Layout\Geometry\Rect;
use Atelier\Layout\Geometry\RectIndex;
use Atelier\Layout\Geometry\Size;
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
    /** Placement passes at most; a pass that changes nothing ends the loop. */
    public const int MAX_PASSES = 8;

    /** Mermaid's flowchart wrapping width, 200px, in spacing units. */
    private const float WRAP_UNITS = 25.0;

    private const float DIAMOND_WRAP_UNITS = 16.0;

    /** A diamond at most this many times as wide as it is tall. */
    private const float DIAMOND_MAX_ASPECT = 2.4;

    /** Room before and after a cluster's title, in spacing units. */
    private const float TITLE_BEFORE = 1.0;
    private const float TITLE_AFTER = 1.5;

    private readonly TitleArtist $titles;

    private readonly ArrowHeadFactory $arrowHeads;

    private readonly ConnectionLabelArtist $connectionLabels;

    private readonly FlowRouter $router;

    public function __construct(
        private readonly TextMeasurerInterface $measurer = new ThemeTextMeasurer(),
    ) {
        $this->titles = new TitleArtist($this->measurer);
        $this->arrowHeads = new ArrowHeadFactory();
        $this->connectionLabels = new ConnectionLabelArtist($this->measurer);
        $this->router = new FlowRouter();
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
        $padding = 1.5 * $su;
        $hasEdgeLabels = [] !== array_filter($flowchart->edges, static fn ($edge): bool => null !== $edge->label);
        // The router widens the gaps its bends and labels need.
        $rankGap = 7.0 * $su;
        $nodeGap = ($hasEdgeLabels ? 4.5 : 3.0) * $su;
        $leftToRight = $flowchart->direction->isHorizontal();
        $labelStyle = new TextStyle($theme->fontFamily, 0.85 * $theme->fontSize, FontWeight::Normal, TextAnchor::Middle, $theme->textColor);
        $labelRoom = [];
        $labelReach = [];
        foreach ($flowchart->edges as $index => $edge) {
            if (null !== $edge->label) {
                $room = $labelRoom[$index] = $this->connectionLabels->room($edge->label->text, $theme, $labelStyle);
                $labelReach[$index] = $leftToRight ? [$room->width, $room->height] : [$room->height, $room->width];
            }
        }
        $titleHeight = $this->titles->blockHeight($flowchart->title, $theme);

        /** @var array<string, LabelLines> $nodeLabels */
        $nodeLabels = [];
        /** @var array<string, array{w: float, h: float}> $sizes */
        $sizes = [];
        foreach ($flowchart->nodes as $node) {
            $nodeLabels[$node->id] = $this->nodeLabel($node, $theme, self::weight($flowchart->styles->forElement($node->id)));
            $sizes[$node->id] = $this->nodeSize($node, $nodeLabels[$node->id], $theme);
        }

        $clusters = FlowClusters::of($flowchart);
        $ranked = $this->ranked($flowchart, $clusters);
        $rankOf = [];
        foreach ($ranked as $rank => $ids) {
            foreach ($ids as $id) {
                $rankOf[$id] = $rank;
            }
        }
        $edgeEnds = array_map(static fn ($edge): array => [$edge->from, $edge->to], $flowchart->edges);
        $across = [];
        $along = [];
        foreach ($sizes as $id => $size) {
            $across[$id] = $leftToRight ? $size['h'] : $size['w'];
            $along[$id] = $leftToRight ? $size['w'] : $size['h'];
        }
        $centres = RankPlacement::centres($ranked, $across, $edgeEnds, $nodeGap);
        $thickness = [];
        foreach ($ranked as $rank => $ids) {
            $thickness[$rank] = max([0.0, ...array_map(static fn (string $id): float => $along[$id], $ids)]);
        }
        $gaps = array_fill(0, \count($ranked) - 1, $rankGap);

        // Each cluster keeps its title above its contents and a padding on
        // the other sides, [left, top, right, bottom], and is at least wide
        // enough for its title. Edges between its own nodes stay inside it,
        // which can take more room: that comes back from routing.
        $clusterTextStyle = self::clusterTextStyle($theme);
        $titleMetrics = [];
        $insets = [];
        foreach ($clusters->labels as $id => $label) {
            $metrics = $titleMetrics[$id] = LabelLines::of($this->measurer, $label, $clusterTextStyle);
            $insets[$id] = [$padding, $metrics->height + 1.5 * $su, $padding, $padding];
        }
        $extra = array_map(static fn (): array => [0.0, 0.0, 0.0, 0.0], $insets);
        // On the right of each cluster, the room its title needs past its
        // contents: placement keeps it free, so the frame can widen into it.
        $titleRoom = array_map(static fn (): float => 0.0, $insets);
        $clusterRanks = $clusters->ranks($rankOf);
        $members = array_map(static fn (array $ids): array => array_fill_keys($ids, true), $clusters->members);

        $top = $margin + $titleHeight;
        // Nodes, then everything the edges reach, settle where the margins
        // ask: a gap grows when its bends need more room, a cluster when
        // its edges do, and the drawing moves when a lane runs out past the
        // nodes.
        $origin = [$margin, $top];
        $width = $height = 0.0;
        $frames = [];
        $connections = [];
        $clusterFrames = [];
        $titles = [];
        $passes = 0;
        while ($passes < self::MAX_PASSES) {
            ++$passes;
            $roomAcross = [];
            $roomAlong = [];
            foreach ($insets as $id => $sides) {
                $room = array_map(static fn (float $inset, float $more): float => $inset + $more, $sides, $extra[$id]);
                $room[2] += $titleRoom[$id];
                $roomAcross[$id] = $leftToRight ? [$room[1], $room[3]] : [$room[0], $room[2]];
                $roomAlong[$id] = $leftToRight ? [$room[0], $room[2]] : [$room[1], $room[3]];
            }
            $placed = $clusters->separated($ranked, $centres, $across, $roomAcross, $nodeGap);

            // Clusters opening at a rank take room before it, closing ones after it.
            $before = $after = array_fill(0, \count($ranked), 0.0);
            foreach ($clusterRanks as $id => [$first, $last]) {
                $before[$first] += $roomAlong[$id][0];
                $after[$last] += $roomAlong[$id][1];
            }

            $frames = [];
            $rankSpans = [];
            $crossOrigin = $leftToRight ? $origin[1] : $origin[0];
            $start = ($leftToRight ? $origin[0] : $origin[1]) + $before[0];
            foreach ($ranked as $rank => $ids) {
                $rankSpans[] = [$start - $before[$rank], $start + $thickness[$rank] + $after[$rank]];
                foreach ($ids as $id) {
                    $main = self::snapped($start + ($thickness[$rank] - $along[$id]) / 2.0);
                    $cross = self::snapped($crossOrigin + $placed[$id] - $across[$id] / 2.0);
                    $frames[$id] = $leftToRight
                        ? new Rect($main, $cross, $sizes[$id]['w'], $sizes[$id]['h'])
                        : new Rect($cross, $main, $sizes[$id]['w'], $sizes[$id]['h']);
                }
                $start += $thickness[$rank] + $after[$rank] + ($gaps[$rank] ?? 0.0) + ($before[$rank + 1] ?? 0.0);
            }

            $obstacles = [];
            foreach ($clusters->spans($placed, $across, $roomAcross) as $id => [$low, $high]) {
                $obstacles[] = [$crossOrigin + $low, $crossOrigin + $high, $clusterRanks[$id][0], $clusterRanks[$id][1], $members[$id]];
            }
            $routed = $this->router->route($edgeEnds, $frames, $rankOf, $rankSpans, $flowchart->direction, $su, $labelReach, $obstacles);
            $connections = $routed['connections'];

            $settled = true;
            foreach ($routed['gaps'] as $gap => $room) {
                if ($room > $gaps[$gap] + 0.01) {
                    $gaps[$gap] = $room;
                    $settled = false;
                }
            }

            [$clusterFrames, $needed, $titles, $titleNeeds] = $this->clusterFrames($clusters, $frames, $connections, $edgeEnds, $labelRoom, $insets, $extra, $titleMetrics, $su);
            foreach ($needed as $id => $sides) {
                if (max(array_map(static fn (float $now, float $before): float => abs($now - $before), $sides, $extra[$id])) > 0.5) {
                    $extra[$id] = $sides;
                    $settled = false;
                }
            }
            foreach ($titleNeeds as $id => $more) {
                if (abs($more - $titleRoom[$id]) > 0.5) {
                    $titleRoom[$id] = $more;
                    $settled = false;
                }
            }

            // The drawing moves by whole snapping steps, so that the nodes
            // land where this pass put them and the next pass agrees.
            $bounds = self::extent([...array_values($frames), ...array_values($clusterFrames)], $connections);
            $width = max(360.0, $bounds->width + 2.0 * $margin);
            $height = max(220.0, $top + $bounds->height + $margin);
            $shift = [self::snapped(($width - $bounds->width) / 2.0 - $bounds->x), self::snapped($top - $bounds->y)];
            if (0.0 !== $shift[0] || 0.0 !== $shift[1]) {
                $origin = [$origin[0] + $shift[0], $origin[1] + $shift[1]];
                $settled = false;
            }
            if ($settled) {
                break;
            }
        }

        $shapes = [];
        foreach ($flowchart->nodes as $node) {
            $shapes[$node->id] = $node->shape;
        }
        $onOutlines = [];
        foreach ($flowchart->edges as $index => $edge) {
            $onOutlines[] = $this->onOutlines($connections[$index], $shapes[$edge->from], $frames[$edge->from], $shapes[$edge->to], $frames[$edge->to], $su);
        }

        // Labels keep clear of the nodes, the cluster titles and borders,
        // and the labels placed before them.
        $avoid = $frames;
        $outermostFirst = array_reverse($clusters->deepestFirst());
        $clusterFrames = array_combine($outermostFirst, array_map(static fn (string $id): Rect => $clusterFrames[$id], $outermostFirst));
        foreach ($clusterFrames as $id => $frame) {
            $avoid['subgraph.'.$id.'.title'] = $titles[$id];
            foreach (self::borders($frame) as $side => $border) {
                $avoid['subgraph.'.$id.'.'.$side] = $border;
            }
        }
        $labels = [];
        $labelFrames = [];
        foreach ($flowchart->edges as $index => $edge) {
            if (null === $edge->label) {
                continue;
            }
            $color = $flowchart->styles->forLink($index)?->color();
            $placed = $this->connectionLabels->placed($edge->label->text, $onOutlines[$index], RectIndex::from($avoid), $theme, null === $color ? $labelStyle : new TextStyle($labelStyle->fontFamily, $labelStyle->fontSize, $labelStyle->fontWeight, $labelStyle->anchor, $color));
            $labels[$index] = $placed['nodes'];
            $labelFrames[$index] = $avoid['edge.'.$index.'.label'] = $placed['frame'];
        }

        return new FlowchartArrangement($width, $height, $frames, $onOutlines, $clusterFrames, $titles, $labels, $labelFrames, $passes, $nodeLabels, $titleMetrics);
    }

    /**
     * Each cluster's frame, innermost first: around its nodes, its child
     * clusters and the edges between its own nodes, labels included, with
     * its title above. Also how far those edges reach past the nodes on
     * each side, the room the cluster must keep for them.
     *
     * @param array<string, Rect>                                          $frames
     * @param list<OrthogonalConnection>                                   $connections
     * @param list<array{0: string, 1: string}>                            $edges
     * @param array<int, Size>                                             $labels
     * @param array<string, array{0: float, 1: float, 2: float, 3: float}> $insets      [left, top, right, bottom]
     * @param array<string, array{0: float, 1: float, 2: float, 3: float}> $extra       room kept so far for edges
     * @param array<string, LabelLines>                                    $titles
     *
     * @return array{0: array<string, Rect>, 1: array<string, array{0: float, 1: float, 2: float, 3: float}>, 2: array<string, Rect>, 3: array<string, float>}
     */
    private function clusterFrames(FlowClusters $clusters, array $frames, array $connections, array $edges, array $labels, array $insets, array $extra, array $titles, float $su): array
    {
        $clusterFrames = [];
        $needed = [];
        $titleFrames = [];
        $titleNeeds = [];
        foreach ($clusters->deepestFirst() as $id) {
            $contents = [];
            foreach ($clusters->members[$id] as $member) {
                if ($id === $clusters->paths[$member][\count($clusters->paths[$member]) - 1]) {
                    $contents[] = $frames[$member];
                }
            }
            foreach ($clusters->children[$id] as $child) {
                $contents[] = $clusterFrames[$child];
            }
            $nodes = self::extent($contents, []);

            /** @var list<Rect> $reach */
            $reach = $contents;
            foreach ($edges as $index => [$from, $to]) {
                if ($clusters->holdsBoth($id, $from, $to)) {
                    foreach ($connections[$index]->points as $point) {
                        $reach[] = new Rect($point->x, $point->y, 0.0, 0.0);
                    }
                    if (isset($labels[$index])) {
                        $middle = $connections[$index]->segmentAt(intdiv(\count($connections[$index]->segments), 2));
                        $reach[] = new Rect(($middle->start->x + $middle->end->x - $labels[$index]->width) / 2.0, ($middle->start->y + $middle->end->y - $labels[$index]->height) / 2.0, $labels[$index]->width, $labels[$index]->height);
                    }
                }
            }
            $edgesToo = self::extent($reach, []);
            $needed[$id] = [
                $nodes->x - $edgesToo->x,
                $nodes->y - $edgesToo->y,
                $edgesToo->x + $edgesToo->width - $nodes->x - $nodes->width,
                $edgesToo->y + $edgesToo->height - $nodes->y - $nodes->height,
            ];

            [$left, $top, $right, $bottom] = array_map(static fn (float $inset, float $more): float => $inset + $more, $insets[$id], $extra[$id]);
            $frame = Bounds::of(
                Bounds::expand($edgesToo, new Insets($insets[$id][1], $insets[$id][2], $insets[$id][3], $insets[$id][0])),
                Bounds::expand($nodes, new Insets($top, $right, $bottom, $left)),
            );
            // The title goes as far left as the edges crossing its room
            // allow, and the cluster widens on the right to hold it.
            $title = $titleFrames[$id] = self::titleFrame($frame, $titles[$id], $connections, $su);
            $titleNeeds[$id] = max(0.0, $title->x + $title->width + self::TITLE_AFTER * $su - $frame->x - $frame->width);
            $clusterFrames[$id] = new Rect($frame->x, $frame->y, $frame->width + $titleNeeds[$id], $frame->height);
        }

        return [$clusterFrames, $needed, $titleFrames, $titleNeeds];
    }

    /**
     * Where a cluster's title goes in the room above its contents: as far
     * left as the edges crossing that room allow.
     *
     * @param list<OrthogonalConnection> $connections
     */
    private static function titleFrame(Rect $frame, LabelLines $metrics, array $connections, float $su): Rect
    {
        $y = $frame->y + 0.75 * $su;
        $x = $frame->x + self::TITLE_BEFORE * $su;
        $crossings = [];
        foreach ($connections as $connection) {
            foreach ($connection->segments as $segment) {
                if (min($segment->start->y, $segment->end->y) <= $y + $metrics->height && max($segment->start->y, $segment->end->y) >= $y) {
                    $crossings[] = [min($segment->start->x, $segment->end->x) - 0.5 * $su, max($segment->start->x, $segment->end->x) + 0.5 * $su];
                }
            }
        }
        sort($crossings);
        foreach ($crossings as [$low, $high]) {
            if ($high >= $x && $low <= $x + $metrics->width) {
                $x = $high;
            }
        }

        return new Rect($x, $y, $metrics->width, $metrics->height);
    }

    /**
     * The four sides of a frame as thin rects.
     *
     * @return array<string, Rect>
     */
    private static function borders(Rect $frame): array
    {
        return [
            'top' => new Rect($frame->x, $frame->y - 1.0, $frame->width, 2.0),
            'right' => new Rect($frame->x + $frame->width - 1.0, $frame->y, 2.0, $frame->height),
            'bottom' => new Rect($frame->x, $frame->y + $frame->height - 1.0, $frame->width, 2.0),
            'left' => new Rect($frame->x - 1.0, $frame->y, 2.0, $frame->height),
        ];
    }

    /**
     * Ranks follow the flow; each rank is ordered to keep edges from crossing.
     * Bottom-to-top and right-to-left flows are the same ranks in reverse.
     *
     * @return non-empty-list<list<string>>
     */
    private function ranked(Flowchart $flowchart, FlowClusters $clusters): array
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
            $ranked[] = $clusters->grouped(array_map(static fn (int $vertex): string => $ids[$vertex], $layer));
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

    /**
     * Box around the nodes and every point of the edges.
     *
     * @param list<Rect>                 $frames
     * @param list<OrthogonalConnection> $connections
     */
    private static function extent(array $frames, array $connections): Rect
    {
        [$left, $top, $right, $bottom] = [\INF, \INF, -\INF, -\INF];
        foreach ($frames as $frame) {
            [$left, $top] = [min($left, $frame->x), min($top, $frame->y)];
            [$right, $bottom] = [max($right, $frame->x + $frame->width), max($bottom, $frame->y + $frame->height)];
        }
        foreach ($connections as $connection) {
            foreach ($connection->points as $point) {
                [$left, $top] = [min($left, $point->x), min($top, $point->y)];
                [$right, $bottom] = [max($right, $point->x), max($bottom, $point->y)];
            }
        }

        return new Rect($left, $top, $right - $left, $bottom - $top);
    }

    private static function clusterTextStyle(Theme $theme): TextStyle
    {
        return new TextStyle($theme->fontFamily, 0.85 * $theme->fontSize, FontWeight::Bold, TextAnchor::Start, $theme->mutedTextColor);
    }

    private static function snapped(float $value): float
    {
        return round($value * 2.0) / 2.0;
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
