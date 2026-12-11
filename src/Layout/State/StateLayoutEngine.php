<?php

declare(strict_types=1);

namespace Atelier\Diagram\Layout\State;

use Atelier\Diagram\Layout\Support\ArrowHeadFactory;
use Atelier\Diagram\Layout\Support\ElementStyle;
use Atelier\Diagram\Layout\Support\LayeredGraph;
use Atelier\Diagram\Layout\Support\PathData;
use Atelier\Diagram\Layout\Support\TitleArtist;
use Atelier\Diagram\Model\LineStyle;
use Atelier\Diagram\Model\StyleSheet;
use Atelier\Diagram\Scene\CircleNode;
use Atelier\Diagram\Scene\GroupNode;
use Atelier\Diagram\Scene\LineNode;
use Atelier\Diagram\Scene\NodeInterface;
use Atelier\Diagram\Scene\OrientedTextNode;
use Atelier\Diagram\Scene\PathNode;
use Atelier\Diagram\Scene\RectNode;
use Atelier\Diagram\Scene\Scene;
use Atelier\Diagram\Scene\Style\ShapeStyle;
use Atelier\Diagram\Scene\Style\TextAnchor;
use Atelier\Diagram\Scene\Style\TextStyle;
use Atelier\Diagram\Scene\TextNode;
use Atelier\Diagram\State\State;
use Atelier\Diagram\State\StateDiagram;
use Atelier\Diagram\State\StateKind;
use Atelier\Diagram\State\StateNote;
use Atelier\Diagram\Theme\Theme;
use Atelier\Layout\Alignment;
use Atelier\Layout\Element\TextBlock;
use Atelier\Layout\Geometry\Rect;
use Atelier\Layout\LayoutContext;
use Atelier\Layout\Text\CharWidthTextMeasurer;
use Atelier\Layout\Text\FontWeight;
use Atelier\Layout\Text\TextLayout;
use Atelier\Layout\Text\TextMeasurerInterface;

/**
 * Lays out a state diagram as a layered graph (Sugiyama-lite).
 *
 * 1. Longest-path layering from the initial/source states; cycles are
 *    broken by ignoring back edges found via DFS.
 * 2. A few barycenter sweeps reduce crossings within ranks.
 * 3. Ranks become rows (TopToBottom) or columns (LeftToRight); nodes are
 *    sized from label metrics + padding and centered per rank.
 * 4. Edges: straight between adjacent ranks, a curved side bow for back
 *    edges and longer spans, small arcs for self-loops; arrowheads are
 *    filled paths; labels sit at edge midpoints over a background halo.
 *
 * Deterministic: vertex declaration order breaks every tie.
 */
final class StateLayoutEngine
{
    private readonly TitleArtist $titles;
    private readonly ArrowHeadFactory $arrowHeads;

    public function __construct(
        private readonly TextMeasurerInterface $measurer = new CharWidthTextMeasurer(heightFactor: 1.4, ascentFactor: 0.92),
    ) {
        $this->titles = new TitleArtist($this->measurer);
        $this->arrowHeads = new ArrowHeadFactory();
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

        // 3. Rank.
        $graph = LayeredGraph::of($count, $edges);
        $back = $graph->backEdges;
        $rank = $graph->rank;

        // 4. Order within ranks.
        $layers = $graph->layers;

        // Notes join the rank of their state, right beside it.
        /** @var array<int, StateNote> $notes vertex index => note */
        $notes = [];
        foreach ($diagram->notes as $note) {
            $owner = $index[$note->state] ?? null;
            if (null === $owner) {
                continue;
            }
            $vertex = $count + \count($notes);
            $notes[$vertex] = $note;
            $rank[$vertex] = $rank[$owner];
            $layer = $layers[$rank[$owner]];
            $at = (int) array_search($owner, $layer, true);
            array_splice($layer, $note->left ? $at : $at + 1, 0, [$vertex]);
            $layers[$rank[$owner]] = $layer;
        }

        // 5. Size vertices (flow space: main = flow axis, cross = perpendicular).
        $mainExtent = [];
        $crossExtent = [];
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
                $metrics = $this->measurer->measureLine($state->label, $theme->fontSize, FontWeight::Bold);
                $header = $metrics->height + 1.6 * $su;
                $composites[$i] = [$innerNodes, $innerWidth, $innerHeight, $header];
                $w = max($innerWidth, $metrics->width + 4.0 * $su);
                $h = $innerHeight + $header;
            } elseif (null !== $state && StateKind::Choice === $state->kind) {
                $w = $h = 3.0 * $su;
            } elseif (null !== $state && StateKind::State !== $state->kind) {
                // Fork and join: a bar across the flow.
                $w = $tb ? 10.0 * $su : 0.8 * $su;
                $h = $tb ? 0.8 * $su : 10.0 * $su;
            } elseif (isset($labels[$i])) {
                $metrics = $this->measurer->measureLine($labels[$i], $theme->fontSize, ElementStyle::weight($styles->forElement($ids[$i])));
                $w = $metrics->width + 5.0 * $su;
                $h = $metrics->height + 3.0 * $su;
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
            $mainExtent[$i] = $tb ? $h : $w;
            $crossExtent[$i] = $tb ? $w : $h;
        }

        // 6. Coordinates in flow space.
        $labelFontSize = 0.85 * $theme->fontSize;
        $labelPadX = 1.0 * $theme->spacingUnit;
        $labelPadY = 0.6 * $theme->spacingUnit;
        $labelMainReserve = 0.0;
        $labelContext = new LayoutContext(textMeasurer: $this->measurer);
        foreach ($diagram->transitions as $transition) {
            if (null === $transition->label) {
                continue;
            }
            $layout = $this->edgeLabelLayout('state.transition.reserve', $transition->label->text, $labelFontSize, $theme, $labelContext);
            $labelMainReserve = max($labelMainReserve, $tb ? $layout->contentHeight + 2.0 * $labelPadY : $layout->contentWidth + 2.0 * $labelPadX);
        }

        $rankGap = max(7.0 * $su, $labelMainReserve + 4.0 * $su);
        $nodeGap = 4.0 * $su;
        // A self-loop bulges on the cross+ side: the next vertex of the rank
        // keeps clear of it, label included.
        /** @var array<int, float> $gapAfter */
        $gapAfter = [];
        foreach ($selfLoops as [$u, $label]) {
            $reserve = 5.0 * $su;
            if (null !== $label) {
                $layout = $this->edgeLabelLayout('state.self.reserve', $label, $labelFontSize, $theme, $labelContext);
                $reserve += ($tb ? $layout->contentWidth : $layout->contentHeight) + 2.0 * $su;
            }
            $gapAfter[$u] = max($gapAfter[$u] ?? $nodeGap, $reserve);
        }
        $rankCrossWidth = [];
        foreach ($layers as $r => $layer) {
            $width = 0.0;
            foreach ($layer as $k => $i) {
                $width += $crossExtent[$i] + ($k > 0 ? $gapAfter[$layer[$k - 1]] ?? $nodeGap : 0.0);
            }
            $rankCrossWidth[$r] = $width;
        }
        $contentCross = [] === $rankCrossWidth ? 0.0 : max($rankCrossWidth);

        $mainCenter = [];
        $crossCenter = [];
        /** @var array<int, float> $rankEnd where each rank ends on the main axis */
        $rankEnd = [];
        $mainCursor = 0.0;
        foreach ($layers as $r => $layer) {
            $rankMain = 0.0;
            foreach ($layer as $i) {
                $rankMain = max($rankMain, $mainExtent[$i]);
            }
            $crossCursor = ($contentCross - $rankCrossWidth[$r]) / 2.0;
            foreach ($layer as $i) {
                $mainCenter[$i] = $mainCursor + $rankMain / 2.0;
                $crossCenter[$i] = $crossCursor + $crossExtent[$i] / 2.0;
                $crossCursor += $crossExtent[$i] + ($gapAfter[$i] ?? $nodeGap);
            }
            $rankEnd[$r] = $mainCursor + $rankMain;
            $mainCursor += $rankMain + $rankGap;
        }
        $contentMain = $mainCursor - $rankGap;

        // 7. Emit scene nodes. A reversed flow is the same arrangement with
        // the main axis mirrored.
        $originX = $margin;
        $originY = $margin + $this->titles->blockHeight($diagram->title, $theme);
        $point = static function (float $main, float $cross) use ($tb, $reversed, $contentMain, $originX, $originY): array {
            $main = $reversed ? $contentMain - $main : $main;

            return $tb ? [$originX + $cross, $originY + $main] : [$originX + $main, $originY + $cross];
        };

        $edgeStyle = ShapeStyle::stroked($theme->nodeStrokeColor, $theme->strokeWidth);
        $arrowLength = 1.25 * $su;
        $arrowHalfWidth = 0.5 * $su;
        $maxCross = $contentCross;

        /** @var list<NodeInterface> $edgeNodes */
        $edgeNodes = [];
        /** @var list<NodeInterface> $labelNodes */
        $labelNodes = [];
        /** @var list<array{0: int, 1: int, 2: string|null}> $backEdges */
        $backEdges = [];

        foreach ($edges as $e => [$u, $v, $label]) {
            if (isset($back[$e]) || $rank[$v] <= $rank[$u]) {
                // Back and same-rank edges are routed last, beyond everything else.
                $backEdges[] = [$u, $v, $label];
                continue;
            }
            if ($rank[$u] + 1 === $rank[$v]) {
                // Adjacent ranks: straight line.
                $s = [$mainCenter[$u] + $mainExtent[$u] / 2.0, $crossCenter[$u]];
                $t = [$mainCenter[$v] - $mainExtent[$v] / 2.0, $crossCenter[$v]];
                [$sx, $sy] = $point($s[0], $s[1]);
                [$tx, $ty] = $point($t[0], $t[1]);
                $edgeNodes[] = new LineNode($sx, $sy, $tx, $ty, $edgeStyle);
                $edgeNodes[] = $this->arrowHeads->arrow($tx, $ty, $tx - $sx, $ty - $sy, $arrowLength, $arrowHalfWidth, $theme->nodeStrokeColor);
                if (null !== $label) {
                    $angle = $tb ? null : rad2deg(atan2($ty - $sy, $tx - $sx));
                    if (null !== $angle && abs($angle) > 90.0) {
                        // Keep the label upright on a right-to-left edge.
                        $angle += $angle > 0.0 ? -180.0 : 180.0;
                    }
                    $labelNodes = [...$labelNodes, ...$this->edgeLabel($label, ($sx + $tx) / 2.0, ($sy + $ty) / 2.0, $theme, $angle)];
                }
                continue;
            }
            // Longer span: curve bowing to the cross+ side of the straight line.
            $s = [$mainCenter[$u] + $mainExtent[$u] / 2.0, $crossCenter[$u]];
            $t = [$mainCenter[$v] - $mainExtent[$v] / 2.0, $crossCenter[$v]];
            $bow = max($crossCenter[$u], $crossCenter[$v]) + 4.0 * $su;
            $c1 = [$s[0] + ($t[0] - $s[0]) / 3.0, $bow];
            $c2 = [$s[0] + 2.0 * ($t[0] - $s[0]) / 3.0, $bow];
            $maxCross = max($maxCross, $bow);

            [$sx, $sy] = $point($s[0], $s[1]);
            [$c1x, $c1y] = $point($c1[0], $c1[1]);
            [$c2x, $c2y] = $point($c2[0], $c2[1]);
            [$tx, $ty] = $point($t[0], $t[1]);
            $edgeNodes[] = new PathNode(PathData::cubic($sx, $sy, $c1x, $c1y, $c2x, $c2y, $tx, $ty), $edgeStyle);
            $edgeNodes[] = $this->arrowHeads->arrow($tx, $ty, $tx - $c2x, $ty - $c2y, $arrowLength, $arrowHalfWidth, $theme->nodeStrokeColor);
            if (null !== $label) {
                // Cubic midpoint (t = 0.5).
                $mx = ($sx + 3.0 * $c1x + 3.0 * $c2x + $tx) / 8.0;
                $my = ($sy + 3.0 * $c1y + 3.0 * $c2y + $ty) / 8.0;
                $labelNodes = [...$labelNodes, ...$this->edgeLabel($label, $mx, $my, $theme)];
            }
        }

        // Self-loops: small arc on the node's cross+ side.
        $loopDepth = 4.0 * $su;
        foreach ($selfLoops as [$u, $label]) {
            $mc = $mainCenter[$u];
            $edge = $crossCenter[$u] + $crossExtent[$u] / 2.0;
            $q = $mainExtent[$u] / 4.0;
            [$sx, $sy] = $point($mc - $q, $edge);
            [$c1x, $c1y] = $point($mc - $q - $su, $edge + $loopDepth);
            [$c2x, $c2y] = $point($mc + $q + $su, $edge + $loopDepth);
            [$tx, $ty] = $point($mc + $q, $edge);
            $edgeNodes[] = new PathNode(PathData::cubic($sx, $sy, $c1x, $c1y, $c2x, $c2y, $tx, $ty), $edgeStyle);
            $edgeNodes[] = $this->arrowHeads->arrow($tx, $ty, $tx - $c2x, $ty - $c2y, $arrowLength, $arrowHalfWidth, $theme->nodeStrokeColor);

            $apex = $edge + 0.75 * $loopDepth;
            if (null !== $label) {
                $layout = $this->edgeLabelLayout('state.self.reserve', $label, 0.85 * $theme->fontSize, $theme, $labelContext);
                $labelCrossExtent = ($tb ? $layout->contentWidth : $layout->contentHeight) + $su;
                $labelCross = $apex + $su + $labelCrossExtent / 2.0;
                [$lx, $ly] = $point($mc, $labelCross);
                $labelNodes = [...$labelNodes, ...$this->edgeLabel($label, $lx, $ly, $theme)];
                $maxCross = max($maxCross, $labelCross + $labelCrossExtent / 2.0);
            } else {
                $maxCross = max($maxCross, $edge + $loopDepth);
            }
        }

        // Back and same-rank edges: bow around the cross+ side of all content
        // laid out so far, each one a step further out.
        foreach ($backEdges as [$u, $v, $label]) {
            $s = [$mainCenter[$u], $crossCenter[$u] + $crossExtent[$u] / 2.0];
            $t = [$mainCenter[$v], $crossCenter[$v] + $crossExtent[$v] / 2.0];
            $labelHalf = 0.0;
            if (null !== $label) {
                $layout = $this->edgeLabelLayout('state.back.reserve', $label, 0.85 * $theme->fontSize, $theme, $labelContext);
                $labelHalf = ($tb ? $layout->contentWidth : $layout->contentHeight) / 2.0 + 0.5 * $su;
            }
            // Choose the bow so the curve apex (cubic at t = 0.5) clears the
            // content laid out so far, label included.
            $apex = $maxCross + 3.0 * $su + $labelHalf;
            $bow = (8.0 * $apex - $s[1] - $t[1]) / 6.0;
            $maxCross = $apex + $labelHalf;
            [$sx, $sy] = $point($s[0], $s[1]);
            [$c1x, $c1y] = $point($s[0], $bow);
            [$c2x, $c2y] = $point($t[0], $bow);
            [$tx, $ty] = $point($t[0], $t[1]);
            if ($this->bowCrossesVertex($s, $t, $bow, [$u, $v], $mainCenter, $crossCenter, $mainExtent, $crossExtent)) {
                // The arch would cut through a vertex on its way (a note, a
                // neighbour, a tall composite): leave and enter through the
                // gap after each end's rank, where no vertex stands, and run
                // the lane beyond all content between them.
                $sm = $rankEnd[$rank[$u]] + 1.5 * $su;
                $tm = $rankEnd[$rank[$v]] + 1.5 * $su;
                $s = [$mainCenter[$u] + $mainExtent[$u] / 2.0, $crossCenter[$u] + $crossExtent[$u] / 4.0];
                $t = [$mainCenter[$v] + $mainExtent[$v] / 2.0, $crossCenter[$v] + $crossExtent[$v] / 4.0];
                $points = array_map(static fn (array $flow): array => $point($flow[0], $flow[1]), [$s, [$sm, $s[1]], [$sm, $apex], [$tm, $apex], [$tm, $t[1]], $t]);
                $edgeNodes[] = new PathNode(self::roundedPolyline($points, 0.75 * $su), $edgeStyle);
                [$sx, $sy] = $points[0];
                [$c2x, $c2y] = $points[4];
                [$tx, $ty] = $points[5];
                $labelMain = ($sm + $tm) / 2.0;
                $labelCross = $apex;
            } else {
                $edgeNodes[] = new PathNode(PathData::cubic($sx, $sy, $c1x, $c1y, $c2x, $c2y, $tx, $ty), $edgeStyle);
                $labelMain = ($s[0] + $t[0]) / 2.0;
                $labelCross = $apex;
            }
            $edgeNodes[] = $this->arrowHeads->arrow($tx, $ty, $tx - $c2x, $ty - $c2y, $arrowLength, $arrowHalfWidth, $theme->nodeStrokeColor);
            if (null !== $label) {
                [$lx, $ly] = $point($labelMain, $labelCross);
                $labelNodes = [...$labelNodes, ...$this->edgeLabel($label, $lx, $ly, $theme)];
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
            [$cx, $cy] = $point($mainCenter[$i], $crossCenter[$i]);
            $w = $tb ? $crossExtent[$i] : $mainExtent[$i];
            $h = $tb ? $mainExtent[$i] : $crossExtent[$i];

            if (isset($notes[$i])) {
                [$ox, $oy] = $point($mainCenter[$index[$notes[$i]->state]], $crossCenter[$index[$notes[$i]->state]]);
                $edgeNodes[] = new LineNode($ox, $oy, $cx, $cy, $noteLinkStyle);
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
                $shapeNodes[] = new CircleNode($cx, $cy, 0.75 * $su, ShapeStyle::filled($theme->nodeStrokeColor));
                continue;
            }
            if (StateDiagram::FINAL === $ids[$i]) {
                $shapeNodes[] = new CircleNode($cx, $cy, $su, new ShapeStyle(fill: $theme->backgroundColor, stroke: $theme->nodeStrokeColor, strokeWidth: $theme->strokeWidth));
                $shapeNodes[] = new CircleNode($cx, $cy, 0.5 * $su, ShapeStyle::filled($theme->nodeStrokeColor));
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
                $shapeNodes[] = new RectNode($cx - $w / 2.0, $cy - $h / 2.0, $w, $h, ElementStyle::shape($styled, ShapeStyle::filled($theme->nodeStrokeColor)), 0.3 * $su);
                continue;
            }
            if (isset($composites[$i])) {
                [$innerNodes, $innerWidth, , $header] = $composites[$i];
                $left = $cx - $w / 2.0;
                $top = $cy - $h / 2.0;
                $shapeNodes[] = new RectNode($left, $top, $w, $h, new ShapeStyle(fill: $theme->backgroundColor, stroke: $theme->nodeStrokeColor, strokeWidth: $theme->strokeWidth), 0.75 * $su);
                $shapeNodes[] = new LineNode($left, $top + $header, $left + $w, $top + $header, ShapeStyle::stroked($theme->nodeStrokeColor, $theme->strokeWidth));
                $metrics = $this->measurer->measureLine($labels[$i], $theme->fontSize, FontWeight::Bold);
                $shapeNodes[] = new TextNode($cx, $top + ($header - $metrics->height) / 2.0 + $metrics->ascent, $labels[$i], new TextStyle($theme->fontFamily, $theme->fontSize, FontWeight::Bold, TextAnchor::Middle, $theme->textColor));
                $shapeNodes[] = new GroupNode($innerNodes, translateX: $left + ($w - $innerWidth) / 2.0, translateY: $top + $header);
                continue;
            }
            $shapeNodes[] = new RectNode($cx - $w / 2.0, $cy - $h / 2.0, $w, $h, ElementStyle::shape($styled, $boxStyle), 0.75 * $su);
            $ownText = ElementStyle::text($styled, $textStyle);
            $metrics = $this->measurer->measureLine($labels[$i], $theme->fontSize, $ownText->fontWeight);
            $textNodes[] = new TextNode($cx, $cy - $metrics->height / 2.0 + $metrics->ascent, $labels[$i], $ownText);
        }

        // Scene dimensions and optional title.
        $contentWidth = $tb ? $maxCross : $contentMain;
        $contentHeight = $tb ? $contentMain : $maxCross;
        $width = $contentWidth + 2.0 * $margin;
        $height = $originY + $contentHeight + $margin;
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
     * points in a row are equal.
     *
     * @param list<array{0: float, 1: float}> $points
     */
    private static function roundedPolyline(array $points, float $radius): string
    {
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
     * Samples the back-edge arch in flow space against every other vertex.
     *
     * @param array{0: float, 1: float} $s
     * @param array{0: float, 1: float} $t
     * @param list<int>                 $ends        the two vertices the edge joins
     * @param array<int, float>         $mainCenter
     * @param array<int, float>         $crossCenter
     * @param array<int, float>         $mainExtent
     * @param array<int, float>         $crossExtent
     */
    private function bowCrossesVertex(array $s, array $t, float $bow, array $ends, array $mainCenter, array $crossCenter, array $mainExtent, array $crossExtent): bool
    {
        for ($step = 1; $step < 20; ++$step) {
            $p = $step / 20.0;
            $q = 1.0 - $p;
            $main = ($q ** 3 + 3.0 * $q * $q * $p) * $s[0] + (3.0 * $q * $p * $p + $p ** 3) * $t[0];
            $cross = $q ** 3 * $s[1] + 3.0 * $q * $p * ($q + $p) * $bow + $p ** 3 * $t[1];
            foreach ($mainCenter as $vertex => $center) {
                if (\in_array($vertex, $ends, true)) {
                    continue;
                }
                if (abs($main - $center) < $mainExtent[$vertex] / 2.0 && abs($cross - $crossCenter[$vertex]) < $crossExtent[$vertex] / 2.0) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * Builds an edge label centered on (cx, cy). Straight left-to-right edges
     * can use rotated text with an outline; curved/top-down labels keep a halo.
     *
     * @return list<NodeInterface>
     */
    private function edgeLabel(string $text, float $cx, float $cy, Theme $theme, ?float $angleDegrees = null): array
    {
        $fontSize = 0.85 * $theme->fontSize;
        $padX = 1.0 * $theme->spacingUnit;
        $padY = 0.6 * $theme->spacingUnit;
        $textStyle = new TextStyle($theme->fontFamily, $fontSize, anchor: TextAnchor::Middle, fill: $theme->mutedTextColor);
        $context = new LayoutContext(textMeasurer: $this->measurer);
        $layout = $this->edgeLabelLayout('state.transition.label', $text, $fontSize, $theme, $context);
        $frameX = $cx - $layout->frame->width / 2.0;
        $haloX = $cx - $layout->contentWidth / 2.0;
        $y = $cy - $layout->contentHeight / 2.0;

        if (null !== $angleDegrees && 1 === \count($layout->lines)) {
            $line = $layout->lines[0];

            return [
                new OrientedTextNode(
                    $cx,
                    $cy - $layout->contentHeight / 2.0 + ($line->baseline - $layout->frame->y),
                    $line->text,
                    $textStyle,
                    $angleDegrees,
                    $theme->backgroundColor,
                    0.7 * $theme->spacingUnit,
                ),
            ];
        }

        $nodes = [
            new RectNode(
                $haloX - $padX,
                $y - $padY,
                $layout->contentWidth + 2.0 * $padX,
                $layout->contentHeight + 2.0 * $padY,
                ShapeStyle::filled($theme->backgroundColor),
                cornerRadius: 0.45 * $theme->spacingUnit,
            ),
        ];
        $rendered = $this->edgeLabelLayout('state.transition.label.rendered', $text, $fontSize, $theme, $context, $frameX, $y);
        foreach ($rendered->lines as $line) {
            $nodes[] = new TextNode($line->frame->x + $line->frame->width / 2.0, $line->baseline, $line->text, $textStyle);
        }

        return $nodes;
    }

    private function edgeLabelLayout(string $id, string $text, float $fontSize, Theme $theme, LayoutContext $context, float $x = 0.0, float $y = 0.0): TextLayout
    {
        return TextBlock::of($id, $text, $fontSize)
            ->weight(FontWeight::Normal)
            ->lineHeight(1.16)
            ->breakWords()
            ->align(Alignment::Center, Alignment::Start)
            ->layout($context, new Rect($x, $y, 16.0 * $theme->spacingUnit, 1_000_000.0));
    }
}
