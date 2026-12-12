<?php

declare(strict_types=1);

namespace Atelier\Diagram\Layout\State;

use Atelier\Diagram\Layout\Graph\Graph;
use Atelier\Diagram\Layout\Graph\GraphLayout;
use Atelier\Diagram\Layout\Support\ArrowHeadFactory;
use Atelier\Diagram\Layout\Support\ConnectionLabelArtist;
use Atelier\Diagram\Layout\Support\ElementStyle;
use Atelier\Diagram\Layout\Support\LabelLines;
use Atelier\Diagram\Layout\Support\LabelSpace;
use Atelier\Diagram\Layout\Support\LayeredGraph;
use Atelier\Diagram\Layout\Support\Outline;
use Atelier\Diagram\Layout\Support\PathData;
use Atelier\Diagram\Layout\Support\ThemeTextMeasurer;
use Atelier\Diagram\Layout\Support\TitleArtist;
use Atelier\Diagram\Model\LineStyle;
use Atelier\Diagram\Model\StyleSheet;
use Atelier\Diagram\Scene\CircleNode;
use Atelier\Diagram\Scene\GroupNode;
use Atelier\Diagram\Scene\LineNode;
use Atelier\Diagram\Scene\NodeInterface;
use Atelier\Diagram\Scene\PathNode;
use Atelier\Diagram\Scene\RectNode;
use Atelier\Diagram\Scene\Scene;
use Atelier\Diagram\Scene\Style\ShapeStyle;
use Atelier\Diagram\Scene\Style\StrokeLineJoin;
use Atelier\Diagram\Scene\Style\TextAnchor;
use Atelier\Diagram\Scene\Style\TextStyle;
use Atelier\Diagram\Scene\TextNode;
use Atelier\Diagram\State\State;
use Atelier\Diagram\State\StateDiagram;
use Atelier\Diagram\State\StateKind;
use Atelier\Diagram\State\StateNote;
use Atelier\Diagram\Theme\Theme;
use Atelier\Layout\Connection\ConnectionLabelPlacement;
use Atelier\Layout\Connection\Port;
use Atelier\Layout\Geometry\Point;
use Atelier\Layout\Geometry\Rect;
use Atelier\Layout\Geometry\Size;
use Atelier\Layout\Text\FontWeight;
use Atelier\Layout\Text\TextMeasurerInterface;

/**
 * Lays out a state diagram as a layered graph (Sugiyama-lite).
 *
 * 1. Longest-path layering from the initial/source states; cycles are
 *    broken by ignoring back edges found via DFS.
 * 2. A few barycenter sweeps reduce crossings within ranks.
 * 3. Ranks become rows (TopToBottom) or columns (LeftToRight); nodes are
 *    sized from label metrics + padding and placed as in a flowchart.
 * 4. Edges are routed as in a flowchart (see GraphRouter) and drawn with
 *    rounded corners; labels sit on a free stretch of their edge, over a
 *    background halo.
 *
 * Deterministic: vertex declaration order breaks every tie.
 */
final class StateLayoutEngine
{
    private readonly TitleArtist $titles;
    private readonly ArrowHeadFactory $arrowHeads;
    private readonly GraphLayout $graphs;
    private readonly ConnectionLabelArtist $connectionLabels;

    public function __construct(
        private readonly TextMeasurerInterface $measurer = new ThemeTextMeasurer(),
    ) {
        $this->titles = new TitleArtist($this->measurer);
        $this->arrowHeads = new ArrowHeadFactory();
        $this->graphs = new GraphLayout();
        $this->connectionLabels = new ConnectionLabelArtist($this->measurer);
    }

    public function layout(StateDiagram $diagram, Theme $theme): Scene
    {
        [$nodes, $width, $height] = $this->arrange($diagram, $theme, 4.0 * $theme->spacingUnit, $diagram->styles);

        return new Scene($width, $height, $theme->backgroundColor, $nodes, title: $diagram->title?->text);
    }

    /**
     * Lays out one scope: the root diagram, or the inside of a composite
     * state, which is arranged on its own and then placed as a single box.
     * $styles are those of the root diagram, which name states at any depth.
     *
     * @return array{0: list<NodeInterface>, 1: float, 2: float} nodes, width, height
     */
    private function arrange(StateDiagram $diagram, Theme $theme, float $margin, StyleSheet $styles): array
    {
        $tb = !$diagram->direction->isHorizontal();
        $reversed = $diagram->direction->isReversed();
        $su = $theme->spacingUnit;

        // 1. Vertices: initial pseudo-state, states in declaration order, final pseudo-state.
        $usesInitial = false;
        $usesFinal = false;
        foreach ($diagram->transitions as $transition) {
            $usesInitial = $usesInitial || StateDiagram::INITIAL === $transition->from;
            $usesFinal = $usesFinal || StateDiagram::FINAL === $transition->to;
        }

        /** @var list<string> $ids */
        $ids = [];
        /** @var array<int, string> $labels vertex index => state label */
        $labels = [];
        /** @var array<int, State> $states vertex index => declared state */
        $states = [];
        if ($usesInitial) {
            $ids[] = StateDiagram::INITIAL;
        }
        foreach ($diagram->states as $state) {
            $labels[\count($ids)] = $state->label;
            $states[\count($ids)] = $state;
            $ids[] = $state->id;
        }
        if ($usesFinal) {
            $ids[] = StateDiagram::FINAL;
        }
        $index = array_flip($ids);
        $count = \count($ids);

        // 2. Split transitions into proper edges and self-loops.
        /** @var list<array{0: int, 1: int, 2: string|null}> $edges */
        $edges = [];
        /** @var list<array{0: int, 1: string|null}> $selfLoops */
        $selfLoops = [];
        foreach ($diagram->transitions as $transition) {
            $u = $index[$transition->from];
            $v = $index[$transition->to];
            $label = $transition->label?->text;
            if ($u === $v) {
                $selfLoops[] = [$u, $label];
            } else {
                $edges[] = [$u, $v, $label];
            }
        }

        // 3. Rank, then order within ranks; a reversed flow is the same
        // ranks backwards. Top to bottom, a note joins the rank of its
        // state, right beside it. Left to right, the side of a state is the
        // rank before or after it, as in Mermaid, which links the note to
        // its state by an edge: the note goes there, next to the nodes
        // joined to the state's neighbours in its own rank.
        $graph = LayeredGraph::of($count, $edges);
        if ($diagram->direction->isReversed()) {
            $graph = $graph->reversed();
        }
        $layers = array_values($graph->layers);
        $rankOf = [];
        foreach ($layers as $r => $layer) {
            foreach ($layer as $vertex) {
                $rankOf[$vertex] = $r;
            }
        }
        /** @var array<int, StateNote> $notes vertex index => note */
        $notes = [];
        // What joins two neighbouring ranks: the transitions, and the links of the notes put so far.
        $links = array_map(static fn (array $edge): array => [$edge[0], $edge[1]], $edges);
        foreach ($diagram->notes as $note) {
            $owner = $index[$note->state] ?? null;
            if (null === $owner) {
                continue;
            }
            $vertex = $count + \count($notes);
            $notes[$vertex] = $note;
            if ($tb) {
                $layer = $layers[$rankOf[$owner]];
                $at = (int) array_search($owner, $layer, true);
                array_splice($layer, $note->left ? $at : $at + 1, 0, [$vertex]);
                $layers[$rankOf[$owner]] = $layer;
                $rankOf[$vertex] = $rankOf[$owner];
                continue;
            }
            $rank = $rankOf[$owner] + ($note->left ? -1 : 1);
            if ($rank < 0) {
                array_unshift($layers, []);
                $rankOf = array_map(static fn (int $r): int => $r + 1, $rankOf);
                $rank = 0;
            } elseif ($rank === \count($layers)) {
                $layers[] = [];
            }
            $layers[$rank] = self::besideRank($layers[$rank], $layers[$rankOf[$owner]], $owner, $vertex, $links);
            $rankOf[$vertex] = $rank;
            $links[] = [$vertex, $owner];
        }

        // 4. Size vertices.
        $sizes = [];
        /** @var array<int, array{0: list<NodeInterface>, 1: float, 2: float, 3: float}> $composites inner nodes, inner width, inner height, header height */
        $composites = [];
        $noteFontSize = 0.85 * $theme->fontSize;
        for ($i = 0; $i < $count + \count($notes); ++$i) {
            $state = $states[$i] ?? null;
            if (isset($notes[$i])) {
                $w = 0.0;
                $h = 1.4 * $su;
                foreach (explode("\n", $notes[$i]->text) as $row) {
                    $metrics = $this->measurer->measureLine($row, $noteFontSize);
                    $w = max($w, $metrics->width + 2.0 * $su);
                    $h += $metrics->height;
                }
            } elseif (null !== $state && null !== $state->composite) {
                [$innerNodes, $innerWidth, $innerHeight] = $this->arrange($state->composite, $theme, 2.0 * $su, $styles);
                $label = LabelLines::of($this->measurer, $state->label, new TextStyle($theme->fontFamily, $theme->fontSize, FontWeight::Bold));
                $header = $label->height + 1.6 * $su;
                $composites[$i] = [$innerNodes, $innerWidth, $innerHeight, $header];
                $w = max($innerWidth, $label->width + 4.0 * $su);
                $h = $innerHeight + $header;
            } elseif (null !== $state && StateKind::Choice === $state->kind) {
                $w = $h = 3.0 * $su;
            } elseif (null !== $state && StateKind::State !== $state->kind) {
                // Fork and join: a bar across the flow.
                $w = $tb ? 10.0 * $su : 0.8 * $su;
                $h = $tb ? 0.8 * $su : 10.0 * $su;
            } elseif (isset($labels[$i])) {
                $label = LabelLines::of($this->measurer, $labels[$i], new TextStyle($theme->fontFamily, $theme->fontSize, ElementStyle::weight($styles->forElement($ids[$i]))));
                $w = $label->width + 5.0 * $su;
                $h = $label->height + 3.0 * $su;
                if (null !== $theme->minNodeWidth) {
                    $w = max($w, $theme->minNodeWidth);
                }
                if (null !== $theme->minNodeHeight) {
                    $h = max($h, $theme->minNodeHeight);
                }
            } else {
                // Initial: small filled circle. Final: double circle, slightly larger.
                $w = $h = StateDiagram::INITIAL === $ids[$i] ? 1.5 * $su : 2.0 * $su;
            }
            $sizes['v'.$i] = new Size($w, $h);
        }

        // 5. Place and route as a graph: edges leave and enter along the
        // flow, bend between ranks and skip ranks in free channels; a
        // self-loop goes round the state's far side.
        $labelStyle = new TextStyle($theme->fontFamily, 0.85 * $theme->fontSize, FontWeight::Normal, TextAnchor::Middle, $theme->mutedTextColor);
        $graphEdges = [];
        $labelRoom = [];
        foreach ($diagram->transitions as $position => $transition) {
            $graphEdges[] = ['v'.$index[$transition->from], 'v'.$index[$transition->to]];
            if (null !== $transition->label) {
                $labelRoom[$position] = $this->connectionLabels->room($transition->label->text, $theme, $labelStyle);
            }
        }
        // Left to right, a note's link is routed as an edge, from the note on the left, to it on the right.
        /** @var array<int, int> $noteEdges note vertex => edge position */
        $noteEdges = [];
        if (!$tb) {
            foreach ($notes as $vertex => $note) {
                $noteEdges[$vertex] = \count($graphEdges);
                $graphEdges[] = $note->left ? ['v'.$vertex, 'v'.$index[$note->state]] : ['v'.$index[$note->state], 'v'.$vertex];
            }
        }
        $top = $margin + $this->titles->blockHeight($diagram->title, $theme);
        $placed = $this->graphs->arrange(
            new Graph($sizes, $graphEdges, $diagram->direction, $labelRoom, layers: array_map(static fn (array $layer): array => array_map(static fn (int $vertex): string => 'v'.$vertex, $layer), $layers), nodeGap: 4.0 * $su, rankGap: 6.0 * $su, attached: array_map(static fn (int $vertex, StateNote $note): array => ['v'.$vertex, 'v'.$index[$note->state]], array_keys($notes), $notes)),
            $su,
            $margin,
            $top,
        );
        $frames = $placed->frames;
        // An edge at a choice, or at the start or end, stops on the diamond
        // or the circle drawn in the frame, not on the frame.
        $outlines = [];
        for ($i = 0; $i < $count; ++$i) {
            if (StateDiagram::INITIAL === $ids[$i] || StateDiagram::FINAL === $ids[$i]) {
                $frame = $frames['v'.$i];
                $outlines[$ids[$i]] = static fn (Port $port): float => Outline::circle($port, $frame);
            } elseif (isset($states[$i]) && StateKind::Choice === $states[$i]->kind) {
                $frame = $frames['v'.$i];
                $outlines[$ids[$i]] = static fn (Port $port): float => Outline::diamond($port, $frame);
            }
        }
        $connections = [];
        foreach ($diagram->transitions as $position => $transition) {
            $connections[$position] = Outline::clipped($placed->connections[$position], $outlines[$transition->from] ?? null, $outlines[$transition->to] ?? null);
        }

        $edgeStyle = new ShapeStyle(stroke: $theme->edgeColor, strokeWidth: $theme->strokeWidth, strokeLineJoin: StrokeLineJoin::Round);
        /** @var list<NodeInterface> $edgeNodes */
        $edgeNodes = [];
        /** @var list<NodeInterface> $labelNodes */
        $labelNodes = [];
        $space = LabelSpace::of($frames, 8.0 * $su)->within(new Rect(0.0, 0.0, $placed->width, $placed->height));
        // A note's link, drawn under the state and the note: labels keep
        // off it.
        $looped = [];
        foreach ($diagram->transitions as $transition) {
            if ($transition->from === $transition->to) {
                $looped[$transition->from] = true;
            }
        }
        $links = [];
        foreach ($notes as $vertex => $note) {
            $links[$vertex] = isset($noteEdges[$vertex])
                ? Outline::clipped($placed->connections[$noteEdges[$vertex]], $note->left ? null : ($outlines[$note->state] ?? null), $note->left ? ($outlines[$note->state] ?? null) : null)->points
                : self::link($frames['v'.$index[$note->state]], $frames['v'.$vertex], !$note->left && isset($looped[$note->state]));
            $space->addPath($links[$vertex], -1);
        }
        foreach ($connections as $position => $connection) {
            $space->addPath($connection->points, $position);
            $end = $connection->endPoint();
            $edgeNodes[] = new PathNode(self::roundedPolyline(array_map(static fn (Point $point): array => [$point->x, $point->y], $connection->points), 0.75 * $su), $edgeStyle);
            $edgeNodes[] = $this->arrowHeads->arrow($end->x, $end->y, $connection->tipTangent->x, $connection->tipTangent->y, 1.25 * $su, 0.5 * $su, $theme->edgeColor);
        }
        foreach ($diagram->transitions as $position => $transition) {
            if (null !== $transition->label) {
                $label = $this->connectionLabels->place($transition->label->text, $connections[$position], $space, $theme, $labelStyle, $transition->from === $transition->to ? ConnectionLabelPlacement::Below : ConnectionLabelPlacement::Centered, $position);
                $space->add($label['frame']);
                $labelNodes = [...$labelNodes, ...$label['nodes']];
            }
        }

        // State shapes and labels.
        $boxStyle = new ShapeStyle(fill: $theme->nodeFillColor, stroke: $theme->nodeStrokeColor, strokeWidth: $theme->strokeWidth);
        $textStyle = new TextStyle($theme->fontFamily, $theme->fontSize, anchor: TextAnchor::Middle, fill: $theme->textColor);
        /** @var list<NodeInterface> $shapeNodes */
        $shapeNodes = [];
        /** @var list<NodeInterface> $textNodes */
        $textNodes = [];
        $noteStyle = new ShapeStyle(fill: $theme->nodeFillColor, stroke: $theme->mutedTextColor, strokeWidth: max(1.0, 0.75 * $theme->strokeWidth));
        $noteTextStyle = new TextStyle($theme->fontFamily, $noteFontSize, anchor: TextAnchor::Middle, fill: $theme->textColor);
        $noteLinkStyle = new ShapeStyle(stroke: $theme->mutedTextColor, strokeWidth: max(1.0, 0.75 * $theme->strokeWidth), lineStyle: LineStyle::Dashed);
        for ($i = 0; $i < $count + \count($notes); ++$i) {
            $frame = $frames['v'.$i];
            $cx = $frame->x + $frame->width / 2.0;
            $cy = $frame->y + $frame->height / 2.0;
            $w = $frame->width;
            $h = $frame->height;

            if (isset($notes[$i])) {
                $edgeNodes[] = 2 === \count($links[$i])
                    ? new LineNode($links[$i][0]->x, $links[$i][0]->y, $links[$i][1]->x, $links[$i][1]->y, $noteLinkStyle)
                    : new PathNode(self::roundedPolyline(array_map(static fn (Point $point): array => [$point->x, $point->y], $links[$i]), 0.75 * $su), $noteLinkStyle);
                $shapeNodes[] = new RectNode($cx - $w / 2.0, $cy - $h / 2.0, $w, $h, $noteStyle, 2.0);
                $rowTop = $cy - $h / 2.0 + 0.7 * $su;
                foreach (explode("\n", $notes[$i]->text) as $row) {
                    $metrics = $this->measurer->measureLine($row, $noteFontSize);
                    $textNodes[] = new TextNode($cx, $rowTop + $metrics->ascent, $row, $noteTextStyle);
                    $rowTop += $metrics->height;
                }
                continue;
            }
            if (StateDiagram::INITIAL === $ids[$i]) {
                $shapeNodes[] = new CircleNode($cx, $cy, 0.75 * $su, ShapeStyle::filled($theme->edgeColor));
                continue;
            }
            if (StateDiagram::FINAL === $ids[$i]) {
                $shapeNodes[] = new CircleNode($cx, $cy, $su, new ShapeStyle(fill: $theme->backgroundColor, stroke: $theme->edgeColor, strokeWidth: $theme->strokeWidth));
                $shapeNodes[] = new CircleNode($cx, $cy, 0.5 * $su, ShapeStyle::filled($theme->edgeColor));
                continue;
            }
            $kind = $states[$i]->kind;
            // The theme, then the state's classes and style on top.
            $styled = $styles->forElement($ids[$i]);
            if (StateKind::Choice === $kind) {
                $shapeNodes[] = new PathNode(\sprintf(
                    'M %s %s L %s %s L %s %s L %s %s Z',
                    PathData::number($cx), PathData::number($cy - $h / 2.0),
                    PathData::number($cx + $w / 2.0), PathData::number($cy),
                    PathData::number($cx), PathData::number($cy + $h / 2.0),
                    PathData::number($cx - $w / 2.0), PathData::number($cy),
                ), ElementStyle::shape($styled, $boxStyle));
                continue;
            }
            if (StateKind::State !== $kind) {
                $shapeNodes[] = new RectNode($cx - $w / 2.0, $cy - $h / 2.0, $w, $h, ElementStyle::shape($styled, ShapeStyle::filled($theme->edgeColor)), 0.3 * $su);
                continue;
            }
            if (isset($composites[$i])) {
                [$innerNodes, $innerWidth, , $header] = $composites[$i];
                $left = $cx - $w / 2.0;
                $top = $cy - $h / 2.0;
                $shapeNodes[] = new RectNode($left, $top, $w, $h, new ShapeStyle(fill: $theme->backgroundColor, stroke: $theme->nodeStrokeColor, strokeWidth: $theme->strokeWidth), 0.75 * $su);
                $shapeNodes[] = new LineNode($left, $top + $header, $left + $w, $top + $header, ShapeStyle::stroked($theme->nodeStrokeColor, $theme->strokeWidth));
                $headerStyle = new TextStyle($theme->fontFamily, $theme->fontSize, FontWeight::Bold, TextAnchor::Middle, $theme->textColor);
                $label = LabelLines::of($this->measurer, $labels[$i], $headerStyle);
                $shapeNodes = [...$shapeNodes, ...$label->nodes($cx, $top + ($header - $label->height) / 2.0, $headerStyle)];
                $shapeNodes[] = new GroupNode($innerNodes, translateX: $left + ($w - $innerWidth) / 2.0, translateY: $top + $header);
                continue;
            }
            $shapeNodes[] = new RectNode($cx - $w / 2.0, $cy - $h / 2.0, $w, $h, ElementStyle::shape($styled, $boxStyle), 0.75 * $su);
            $ownText = ElementStyle::text($styled, $textStyle, $theme);
            $label = LabelLines::of($this->measurer, $labels[$i], $ownText);
            $textNodes = [...$textNodes, ...$label->nodes($cx, $cy - $label->height / 2.0, $ownText)];
        }

        // Scene dimensions and optional title.
        $width = $placed->width;
        $height = $placed->height;
        /** @var list<NodeInterface> $titleNodes */
        $titleNodes = [];
        if (null !== $diagram->title) {
            $width = max($width, $this->titles->measure($diagram->title, $theme)->width + 2.0 * $margin);
            $titleNodes[] = $this->titles->node($diagram->title, $theme, $width / 2.0, $margin);
        }

        return [[
            ...$titleNodes,
            ...$edgeNodes,
            ...$shapeNodes,
            ...$textNodes,
            ...$labelNodes,
        ], $width, $height];
    }

    /**
     * Joins the points with straight segments, rounding each corner; no two
     * points in a row are equal, and points along a straight stretch are
     * passed by.
     *
     * @param list<array{0: float, 1: float}> $points
     */
    private static function roundedPolyline(array $points, float $radius): string
    {
        // A point on the straight line between its neighbours is no corner.
        $kept = [$points[0]];
        for ($k = 1, $last = \count($points) - 1; $k < $last; ++$k) {
            [$px, $py] = $kept[\count($kept) - 1];
            [$nx, $ny] = $points[$k + 1];
            [$cx, $cy] = $points[$k];
            if (abs(($cx - $px) * ($ny - $py) - ($cy - $py) * ($nx - $px)) > 0.01) {
                $kept[] = $points[$k];
            }
        }
        $kept[] = $points[\count($points) - 1];
        $points = $kept;
        $data = \sprintf('M %s %s', PathData::number($points[0][0]), PathData::number($points[0][1]));
        $last = \count($points) - 1;
        for ($k = 1; $k < $last; ++$k) {
            [$px, $py] = $points[$k - 1];
            [$cx, $cy] = $points[$k];
            [$nx, $ny] = $points[$k + 1];
            $in = hypot($cx - $px, $cy - $py);
            $out = hypot($nx - $cx, $ny - $cy);
            $r = min($radius, $in / 2.0, $out / 2.0);
            $data .= \sprintf(
                ' L %s %s Q %s %s %s %s',
                PathData::number($cx - ($cx - $px) / $in * $r), PathData::number($cy - ($cy - $py) / $in * $r),
                PathData::number($cx), PathData::number($cy),
                PathData::number($cx + ($nx - $cx) / $out * $r), PathData::number($cy + ($ny - $cy) / $out * $r),
            );
        }

        return $data.\sprintf(' L %s %s', PathData::number($points[$last][0]), PathData::number($points[$last][1]));
    }

    /**
     * A note's link, top to bottom: from the middle of its state to the
     * middle of the note, or, past the state's self-loops, which then keep
     * to the far half of the side facing the note, from the near end of
     * that side to the near part of the note.
     *
     * @return list<Point>
     */
    private static function link(Rect $owner, Rect $note, bool $pastLoops): array
    {
        if (!$pastLoops) {
            return [new Point($owner->x + $owner->width / 2.0, $owner->y + $owner->height / 2.0), new Point($note->x + $note->width / 2.0, $note->y + $note->height / 2.0)];
        }

        return [new Point($owner->right(), $owner->y + 0.2 * $owner->height), new Point($note->x, $note->y + 0.3 * $note->height)];
    }

    /**
     * $layer with the note $vertex of $owner, a node of $ownerLayer, put in
     * it where its link crosses the fewest of the $links between the two
     * ranks; of those places, the one before the first node whose
     * neighbours in $ownerLayer sit further along it than $owner.
     *
     * @param list<int>                   $layer
     * @param list<int>                   $ownerLayer
     * @param list<array{0: int, 1: int}> $links
     *
     * @return list<int>
     */
    private static function besideRank(array $layer, array $ownerLayer, int $owner, int $vertex, array $links): array
    {
        $position = array_flip($ownerLayer);
        $here = array_flip($layer);
        // Each link between the two ranks, as [place in $layer, place in $ownerLayer].
        $between = [];
        $neighbours = [];
        foreach ($links as [$from, $to]) {
            foreach ([[$from, $to], [$to, $from]] as [$near, $far]) {
                if (isset($here[$near], $position[$far])) {
                    $between[] = [$here[$near], $position[$far]];
                    $neighbours[$here[$near]][] = $position[$far];
                }
            }
        }
        $preferred = \count($layer);
        foreach ($layer as $slot => $_node) {
            $along = isset($neighbours[$slot]) ? array_sum($neighbours[$slot]) / \count($neighbours[$slot]) : $slot * \count($ownerLayer) / \count($layer);
            if ($along >= $position[$owner]) {
                $preferred = $slot;
                break;
            }
        }
        $best = null;
        $at = $preferred;
        for ($slot = 0; $slot <= \count($layer); ++$slot) {
            $crossings = 0;
            foreach ($between as [$near, $far]) {
                // Put at $slot, the note comes before the node now there.
                if (($near - $slot + 0.5) * ($far - $position[$owner]) < 0) {
                    ++$crossings;
                }
            }
            $score = [$crossings, abs($slot - $preferred)];
            if (null === $best || $score < $best) {
                [$best, $at] = [$score, $slot];
            }
        }
        array_splice($layer, $at, 0, [$vertex]);

        return $layer;
    }
}
