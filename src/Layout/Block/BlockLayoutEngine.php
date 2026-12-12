<?php

declare(strict_types=1);

namespace Atelier\Diagram\Layout\Block;

use Atelier\Diagram\Block\BlockDiagram;
use Atelier\Diagram\Block\BlockGroup;
use Atelier\Diagram\Flow\FlowLine;
use Atelier\Diagram\Layout\Support\ArrowHeadFactory;
use Atelier\Diagram\Layout\Support\Channels;
use Atelier\Diagram\Layout\Support\ConnectionLabelArtist;
use Atelier\Diagram\Layout\Support\ElementStyle;
use Atelier\Diagram\Layout\Support\LabelLines;
use Atelier\Diagram\Layout\Support\PathData;
use Atelier\Diagram\Layout\Support\RectBuckets;
use Atelier\Diagram\Layout\Support\ThemeTextMeasurer;
use Atelier\Diagram\Layout\Support\TitleArtist;
use Atelier\Diagram\Model\ArrowHead;
use Atelier\Diagram\Model\LineStyle;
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
use Atelier\Layout\Geometry\RectIndex;
use Atelier\Layout\Text\FontWeight;
use Atelier\Layout\Text\TextMeasurerInterface;

/**
 * Lays out a block diagram on Mermaid's grid.
 *
 * The blocks, groups and spaces fill `columns` cells row by row, in source
 * order, each spanning its width; without `columns` they share one row. A
 * cell is as wide as the widest block per column it spans and as tall as
 * the tallest block, so every block of a grid has the same size, as in
 * Mermaid. A group is a block with a grid of its own inside, its label in
 * a header band above that grid.
 *
 * A link is a straight line between the centres of its blocks, as Mermaid
 * draws it, cut at their borders. When another block stands in the way,
 * it takes the shortest bent path through the gaps between cells instead.
 */
final class BlockLayoutEngine
{
    private readonly TitleArtist $titles;

    private readonly ArrowHeadFactory $arrowHeads;

    private readonly ConnectionLabelArtist $connectionLabels;

    public function __construct(
        private readonly TextMeasurerInterface $measurer = new ThemeTextMeasurer(),
    ) {
        $this->titles = new TitleArtist($this->measurer);
        $this->arrowHeads = new ArrowHeadFactory();
        $this->connectionLabels = new ConnectionLabelArtist($this->measurer);
    }

    public function layout(BlockDiagram $diagram, Theme $theme): Scene
    {
        $su = $theme->spacingUnit;
        $margin = 4.0 * $su;
        $padding = 1.5 * $su;
        $titleHeight = $this->titles->blockHeight($diagram->title, $theme);
        $groupTextStyle = new TextStyle($theme->fontFamily, 0.82 * $theme->fontSize, FontWeight::Normal, TextAnchor::Start, $theme->mutedTextColor);
        $labelStyle = new TextStyle($theme->fontFamily, 0.85 * $theme->fontSize, FontWeight::Normal, TextAnchor::Middle, $theme->textColor);

        /** @var array<string, array{float, float}> $sizes natural width and height of each block and group */
        $sizes = [];
        /** @var array<string, int> $widths */
        $widths = [];
        /** @var array<string, string|null> $groupOf */
        $groupOf = [];
        foreach ($diagram->nodes as $node) {
            $label = LabelLines::of($this->measurer, $node->label, new TextStyle($theme->fontFamily, $theme->fontSize, ElementStyle::weight($diagram->styles->forElement($node->id), FontWeight::Bold)));
            $sizes[$node->id] = [max(10.0 * $su, $label->width + 4.0 * $su), $label->height + 3.2 * $su];
            $widths[$node->id] = $node->width;
            $groupOf[$node->id] = $node->groupId;
        }
        /** @var array<string, BlockGroup> $groups */
        $groups = [];
        $headers = [];
        /** @var array<string, array{items: list<string|int>, cells: array<string, array{int, int, int}>, columns: int, rows: int}> $grids the root's grid, keyed '', and each group's */
        $grids = [];
        foreach ($diagram->groups as $group) {
            $groups[$group->id] = $group;
            $widths[$group->id] = $group->width;
            $groupOf[$group->id] = null;
            // A group shows its label when it has one of its own, as in Mermaid.
            $headers[$group->id] = $group->label === $group->id ? null : LabelLines::of($this->measurer, $group->label, $groupTextStyle);
            $grids[$group->id] = $this->cells($group->items(), $group->columns, $widths);
        }
        $grids[''] = $this->cells($diagram->items(), $diagram->columns, $widths);

        // Gaps are Mermaid's few pixels, widened where a link label stands in one.
        /** @var array<string, array<int, float>> $columnGaps */
        $columnGaps = [];
        /** @var array<string, array<int, float>> $rowGaps */
        $rowGaps = [];
        foreach ($grids as $key => $grid) {
            $columnGaps[$key] = array_fill(0, $grid['columns'] - 1, 2.0 * $su);
            $rowGaps[$key] = array_fill(0, $grid['rows'] - 1, 2.0 * $su);
        }
        foreach ($diagram->relationships as $relationship) {
            if (null === $relationship->label) {
                continue;
            }
            $shared = $this->sharedGrid($relationship->from, $relationship->to, $groupOf, $grids);
            if (null === $shared) {
                continue;
            }
            [$key, [$fromColumn, $fromRow, $fromSpan], [$toColumn, $toRow, $toSpan]] = $shared;
            $room = $this->connectionLabels->room($relationship->label->text, $theme, $labelStyle);
            if ($fromRow === $toRow) {
                // Side by side, the label stands in the column gap between them.
                $gap = $fromColumn < $toColumn ? $fromColumn + $fromSpan - 1 : $toColumn + $toSpan - 1;
                if ($gap + 1 === max($fromColumn, $toColumn)) {
                    $columnGaps[$key][$gap] = max($columnGaps[$key][$gap], $room->width + 1.5 * $su);
                }
            } elseif (1 === abs($fromRow - $toRow)) {
                // One row apart, straight or slanted, it stands in the row gap.
                $gap = min($fromRow, $toRow);
                $rowGaps[$key][$gap] = max($rowGaps[$key][$gap], $room->height + 1.5 * $su);
            }
        }

        /** @var array<string, array{float, float}> $cellSizes */
        $cellSizes = [];
        foreach ($groups as $id => $group) {
            $cellSizes[$id] = self::cellSize($grids[$id], $sizes, $columnGaps[$id]);
            $header = null === $headers[$id] ? 0.0 : $headers[$id]->height + $su;
            $sizes[$id] = [
                $grids[$id]['columns'] * $cellSizes[$id][0] + array_sum($columnGaps[$id]) + 2.0 * $padding,
                $grids[$id]['rows'] * $cellSizes[$id][1] + array_sum($rowGaps[$id]) + 2.0 * $padding + $header,
            ];
        }
        [$cellWidth, $cellHeight] = self::cellSize($grids[''], $sizes, $columnGaps['']);
        $gridWidth = $grids['']['columns'] * $cellWidth + array_sum($columnGaps['']);
        $gridHeight = $grids['']['rows'] * $cellHeight + array_sum($rowGaps['']);
        $gaps = [];
        foreach ($grids as $key => $grid) {
            $gaps[$key] = [$columnGaps[$key], $rowGaps[$key]];
        }
        $origin = new Point($margin, $margin + $titleHeight);

        // Links that bend round the outer blocks may pass the grid's edge:
        // the grid moves over to keep them off the title and the margin.
        $frames = $this->frames($grids, $gaps, $groups, $headers, $origin, $cellWidth, $cellHeight, $padding, $su);
        $connections = $this->connections($diagram, $frames, $groupOf, $su);
        [$left, $top, $right, $bottom] = self::extent($connections);
        $room = null === $diagram->title ? 1.5 * $su : 0.0;
        $shift = new Point(max(0.0, $origin->x - 1.5 * $su - $left), max(0.0, $origin->y - $room - $top));
        if ($shift->x > 0.0 || $shift->y > 0.0) {
            $origin = new Point($origin->x + $shift->x, $origin->y + $shift->y);
            $frames = $this->frames($grids, $gaps, $groups, $headers, $origin, $cellWidth, $cellHeight, $padding, $su);
            $connections = $this->connections($diagram, $frames, $groupOf, $su);
            [, , $right, $bottom] = self::extent($connections);
        }

        $width = max($origin->x + $gridWidth + $margin, $right + $margin, null === $diagram->title ? 0.0 : $this->titles->measure($diagram->title, $theme)->width + 2.0 * $margin);
        $height = max($origin->y + $gridHeight + $margin, $bottom + $margin);

        /** @var list<NodeInterface> $nodes */
        $nodes = [];
        if (null !== $diagram->title) {
            $nodes[] = $this->titles->node($diagram->title, $theme, $width / 2.0, $margin);
        }

        $clusterStyle = new ShapeStyle($theme->nodeFillColor, $theme->mutedTextColor, 0.8 * $theme->strokeWidth, LineStyle::Dashed, opacity: 0.7);
        /** @var array<string, Rect> $labelAvoidRects */
        $labelAvoidRects = [];
        foreach ($diagram->nodes as $node) {
            $labelAvoidRects[$node->id] = $frames[$node->id];
        }
        foreach ($diagram->groups as $group) {
            $frame = $frames[$group->id];
            $nodes[] = new RectNode($frame->x, $frame->y, $frame->width, $frame->height, $clusterStyle, 6.0);
            $header = $headers[$group->id];
            if (null !== $header) {
                $labelX = $frame->x + $padding;
                $labelY = $frame->y + 0.75 * $su;
                $labelAvoidRects['group.'.$group->id.'.label'] = new Rect($labelX - 0.5 * $su, $labelY - 0.25 * $su, $header->width + $su, $header->height + 0.5 * $su);
                $nodes = [...$nodes, ...$header->nodes($labelX, $labelY, $groupTextStyle)];
            }
        }

        $labelAvoidIndex = RectIndex::from($labelAvoidRects);
        /** @var list<NodeInterface> $relationshipLabelNodes */
        $relationshipLabelNodes = [];
        $head = 1.15 * $su;
        foreach ($diagram->relationships as $index => $relationship) {
            $dotted = FlowLine::Dotted === $relationship->line;
            // A dotted line keeps square ends: round caps would close its gaps up into dashes.
            $style = new ShapeStyle(
                stroke: $theme->edgeColor,
                strokeWidth: (FlowLine::Thick === $relationship->line ? 2.0 : 1.0) * $theme->strokeWidth,
                lineStyle: $dotted ? LineStyle::Dotted : LineStyle::Solid,
                strokeLineCap: $dotted ? null : StrokeLineCap::Round,
                strokeLineJoin: StrokeLineJoin::Round,
            );
            $connection = $connections[$index];
            $end = $connection->endPoint();
            // The shaft stops at the base of an arrowhead, which it would blunt.
            $points = $connection->points;
            $last = \count($points) - 1;
            $reach = hypot($points[$last]->x - $points[$last - 1]->x, $points[$last]->y - $points[$last - 1]->y);
            if (ArrowHead::Arrow === $relationship->head && $reach > $head) {
                $points[$last] = new Point($end->x - ($points[$last]->x - $points[$last - 1]->x) / $reach * $head, $end->y - ($points[$last]->y - $points[$last - 1]->y) / $reach * $head);
            }
            $nodes[] = 1 === $last
                ? new LineNode($points[0]->x, $points[0]->y, $points[1]->x, $points[1]->y, $style)
                : new PathNode(PathData::polyline($points), $style);
            $tip = $this->arrowHeads->node($relationship->head, $end->x, $end->y, $connection->tipTangent->x, $connection->tipTangent->y, $head, 0.45 * $su, $theme->edgeColor, $style->strokeWidth);
            if (null !== $tip) {
                $nodes[] = $tip;
            }
            if (null !== $relationship->label) {
                // Beside a straight across or down line, not over it, so
                // that the halo does not hide it; on a slanted one, which
                // it would bite into beside it.
                $slanted = abs($end->x - $points[0]->x) > 0.01 && abs($end->y - $points[0]->y) > 0.01 && 1 === $last;
                $relationshipLabelNodes = [...$relationshipLabelNodes, ...$this->connectionLabels->nodes($relationship->label->text, $connection, $labelAvoidIndex, $theme, $labelStyle, $slanted ? ConnectionLabelPlacement::Centered : ConnectionLabelPlacement::Above)];
            }
        }

        $blockStyle = new ShapeStyle($theme->nodeFillColor, $theme->mutedTextColor, 0.85 * $theme->strokeWidth);
        $textStyle = new TextStyle($theme->fontFamily, $theme->fontSize, FontWeight::Bold, TextAnchor::Middle, $theme->textColor);
        foreach ($diagram->nodes as $node) {
            $frame = $frames[$node->id];
            // The theme, then the block's classes and style on top.
            $styled = $diagram->styles->forElement($node->id);
            $ownLabel = ElementStyle::text($styled, $textStyle, $theme);
            $nodes[] = new RectNode($frame->x, $frame->y, $frame->width, $frame->height, ElementStyle::shape($styled, $blockStyle), 3.0);
            $label = LabelLines::of($this->measurer, $node->label, $ownLabel);
            $nodes = [...$nodes, ...$label->nodes($frame->x + $frame->width / 2.0, $frame->y + ($frame->height - $label->height) / 2.0, $ownLabel)];
        }

        return new Scene($width, $height, $theme->backgroundColor, [...$nodes, ...$relationshipLabelNodes], title: $diagram->title?->text);
    }

    /**
     * The grid two link ends share, the group's when both stand in one,
     * else the root's, and where each end stands in it: column, row, span.
     * Null for a group and a block of its own.
     *
     * @param array<string, string|null>                                                                                         $groupOf
     * @param array<string, array{items: list<string|int>, cells: array<string, array{int, int, int}>, columns: int, rows: int}> $grids
     *
     * @return array{string, array{int, int, int}, array{int, int, int}}|null
     */
    private function sharedGrid(string $from, string $to, array $groupOf, array $grids): ?array
    {
        if (null !== $groupOf[$from] && $groupOf[$from] === $groupOf[$to]) {
            return [$groupOf[$from], $grids[$groupOf[$from]]['cells'][$from], $grids[$groupOf[$from]]['cells'][$to]];
        }
        $fromItem = $groupOf[$from] ?? $from;
        $toItem = $groupOf[$to] ?? $to;

        return $fromItem === $toItem ? null : ['', $grids['']['cells'][$fromItem], $grids['']['cells'][$toItem]];
    }

    /**
     * The frame of every block and group, the grid starting at $origin.
     *
     * @param array<string, array{items: list<string|int>, cells: array<string, array{int, int, int}>, columns: int, rows: int}> $grids
     * @param array<string, array{array<int, float>, array<int, float>}>                                                         $gaps
     * @param array<string, BlockGroup>                                                                                          $groups
     * @param array<string, LabelLines|null>                                                                                     $headers
     *
     * @return array<string, Rect>
     */
    private function frames(array $grids, array $gaps, array $groups, array $headers, Point $origin, float $cellWidth, float $cellHeight, float $padding, float $su): array
    {
        $frames = self::place($grids[''], $gaps[''], $origin, $cellWidth, $cellHeight);
        foreach ($groups as $id => $group) {
            // A group fills its cells: its own cells grow to fill it.
            $frame = $frames[$id];
            $grid = $grids[$id];
            $header = null === $headers[$id] ? 0.0 : $headers[$id]->height + $su;
            $innerWidth = ($frame->width - 2.0 * $padding - array_sum($gaps[$id][0])) / $grid['columns'];
            $innerHeight = ($frame->height - 2.0 * $padding - $header - array_sum($gaps[$id][1])) / $grid['rows'];
            $frames = [...$frames, ...self::place($grid, $gaps[$id], new Point($frame->x + $padding, $frame->y + $padding + $header), $innerWidth, $innerHeight)];
        }

        return $frames;
    }

    /**
     * One connection per relationship, each kept off the lines of those
     * before it where it can be.
     *
     * @param array<string, Rect>        $frames
     * @param array<string, string|null> $groupOf
     *
     * @return list<OrthogonalConnection>
     */
    private function connections(BlockDiagram $diagram, array $frames, array $groupOf, float $su): array
    {
        $blocks = [];
        foreach ($diagram->nodes as $node) {
            $blocks[$node->id] = $frames[$node->id];
        }
        $index = RectBuckets::of($blocks, 10.0 * $su);
        // Bent paths run through the gaps, beside every block and group.
        $xs = [];
        $ys = [];
        foreach ($frames as $frame) {
            $xs[] = $frame->x - $su;
            $xs[] = $frame->x + $frame->width + $su;
            $ys[] = $frame->y - $su;
            $ys[] = $frame->y + $frame->height + $su;
        }
        $channels = [array_values(array_unique($xs)), array_values(array_unique($ys))];
        $connections = [];
        $used = ['h' => [], 'v' => []];
        foreach ($diagram->relationships as $relationship) {
            // A link to a group passes over the blocks inside it.
            $skip = array_fill_keys([$relationship->from, $relationship->to], true);
            foreach ($groupOf as $id => $group) {
                if (null !== $group && ($group === $relationship->from || $group === $relationship->to)) {
                    $skip[$id] = true;
                }
            }
            $outer = [$frames[$groupOf[$relationship->from] ?? $relationship->from], $frames[$groupOf[$relationship->to] ?? $relationship->to]];
            $connection = $this->connect($frames[$relationship->from], $frames[$relationship->to], $outer, $index, $skip, $channels, $used, $su);
            for ($i = 1; $i < \count($connection->points); ++$i) {
                $used = self::used($used, $connection->points[$i - 1], $connection->points[$i]);
            }
            $connections[] = $connection;
        }

        return $connections;
    }

    /**
     * Left, top, right and bottom of every point of $connections.
     *
     * @param list<OrthogonalConnection> $connections
     *
     * @return array{float, float, float, float}
     */
    private static function extent(array $connections): array
    {
        $extent = [\INF, \INF, -\INF, -\INF];
        foreach ($connections as $connection) {
            foreach ($connection->points as $point) {
                $extent = [min($extent[0], $point->x), min($extent[1], $point->y), max($extent[2], $point->x), max($extent[3], $point->y)];
            }
        }

        return $extent;
    }

    /**
     * Where each item of a grid stands, filled row by row as Mermaid fills
     * it, and the grid's columns and rows: every item on one row without
     * columns.
     *
     * @param list<string|int>   $items
     * @param array<string, int> $widths
     *
     * @return array{items: list<string|int>, cells: array<string, array{int, int, int}>, columns: int, rows: int}
     */
    private function cells(array $items, ?int $columns, array $widths): array
    {
        $columns ??= max(1, array_sum(array_map(static fn (string|int $item): int => \is_int($item) ? $item : $widths[$item], $items)));
        $cells = [];
        $row = 0;
        $column = 0;
        foreach ($items as $item) {
            $span = min(\is_int($item) ? $item : $widths[$item], $columns);
            // An item that does not fit what is left of a row starts the next.
            if ($column > 0 && $column + $span > $columns) {
                ++$row;
                $column = 0;
            }
            if (\is_string($item)) {
                $cells[$item] = [$column, $row, $span];
            }
            $column += $span;
        }

        return ['items' => $items, 'cells' => $cells, 'columns' => $columns, 'rows' => $row + 1];
    }

    /**
     * A cell as wide as the widest item per column it spans, the gaps it
     * spans taken off, and as tall as the tallest item.
     *
     * @param array{items: list<string|int>, cells: array<string, array{int, int, int}>, columns: int, rows: int} $grid
     * @param array<string, array{float, float}>                                                                  $sizes
     * @param array<int, float>                                                                                   $columnGaps
     *
     * @return array{float, float}
     */
    private static function cellSize(array $grid, array $sizes, array $columnGaps): array
    {
        $width = 0.0;
        $height = 0.0;
        foreach ($grid['cells'] as $id => [$column, , $span]) {
            $spanned = array_sum(\array_slice($columnGaps, $column, $span - 1));
            $width = max($width, ($sizes[$id][0] - $spanned) / $span);
            $height = max($height, $sizes[$id][1]);
        }

        return [$width, $height];
    }

    /**
     * The frame of each block and group of a grid.
     *
     * @param array{items: list<string|int>, cells: array<string, array{int, int, int}>, columns: int, rows: int} $grid
     * @param array{array<int, float>, array<int, float>}                                                         $gaps
     *
     * @return array<string, Rect>
     */
    private static function place(array $grid, array $gaps, Point $origin, float $cellWidth, float $cellHeight): array
    {
        $frames = [];
        foreach ($grid['cells'] as $id => [$column, $row, $span]) {
            $frames[$id] = new Rect(
                $origin->x + $column * $cellWidth + array_sum(\array_slice($gaps[0], 0, $column)),
                $origin->y + $row * $cellHeight + array_sum(\array_slice($gaps[1], 0, $row)),
                $span * $cellWidth + array_sum(\array_slice($gaps[0], $column, $span - 1)),
                $cellHeight,
            );
        }

        return $frames;
    }

    /**
     * Straight from centre to centre, cut at the borders, as in Mermaid;
     * when another block is in the way, the shortest path through the gaps
     * that misses every block. Candidates are tried shortest first, and
     * none longer than the best found.
     *
     * @param array{Rect, Rect}                                                                                       $outer    the frames of the items of the root grid holding either end
     * @param array<string, true>                                                                                     $skip     the blocks the link may pass over: its ends and what they hold
     * @param array{list<float>, list<float>}                                                                         $channels the x of the vertical gaps and the y of the horizontal ones
     * @param array{h: array<int, list<array{float, float, float}>>, v: array<int, list<array{float, float, float}>>} $used     the square segments of the links drawn before
     */
    private function connect(Rect $source, Rect $target, array $outer, RectBuckets $blocks, array $skip, array $channels, array $used, float $su): OrthogonalConnection
    {
        $bend = 5.0 * $su;
        $s = self::centre($source);
        $t = self::centre($target);

        // Facing blocks join where they overlap, square to their sides.
        $low = max($source->y, $target->y);
        $high = min($source->y + $source->height, $target->y + $target->height);
        if ($high - $low > 2.0 * $su) {
            $s = new Point($s->x, ($low + $high) / 2.0);
            $t = new Point($t->x, $s->y);
        }
        $low = max($source->x, $target->x);
        $high = min($source->x + $source->width, $target->x + $target->width);
        if ($high - $low > 2.0 * $su) {
            $s = new Point(($low + $high) / 2.0, $s->y);
            $t = new Point($s->x, $t->y);
        }

        $candidates = [[$s, $t], [$s, new Point($t->x, $s->y), $t], [$s, new Point($s->x, $t->y), $t]];
        // Bent paths through the gaps: out of one side, along a gap, into the other.
        foreach (Channels::between($channels[1], $s->y, $t->y) as $y) {
            $candidates[] = [$s, new Point($s->x, $y), new Point($t->x, $y), $t];
        }
        foreach (Channels::between($channels[0], $s->x, $t->x) as $x) {
            $candidates[] = [$s, new Point($x, $s->y), new Point($x, $t->y), $t];
        }
        $costs = array_map(static fn (array $points): float => self::length($points) + (\count($points) - 2) * $bend, $candidates);
        asort($costs);

        $best = null;
        $bestCost = \INF;
        foreach ($costs as $index => $cost) {
            if ($cost >= $bestCost - 0.01) {
                break;
            }
            $points = self::clipped($candidates[$index], $source, $target);
            if (null === $points || !self::clear($points, $blocks, $skip, 0.25 * $su)) {
                continue;
            }
            $cost += self::overlaps($points, $used) * 4.0 * $bend;
            if ($cost < $bestCost - 0.01) {
                $best = $points;
                $bestCost = $cost;
            }
        }
        $points = $best ?? self::clipped([$s, $t], $source, $target) ?? [$s, $t];

        $count = \count($points);
        $last = $points[$count - 2];
        $end = $points[$count - 1];
        $length = hypot($end->x - $last->x, $end->y - $last->y);
        $tangent = $length > 0.0 ? new Point(($end->x - $last->x) / $length, ($end->y - $last->y) / $length) : new Point(0.0, 1.0);
        $middle = intdiv($count - 1, 2);
        [$from, $to] = [$points[$middle], $points[$middle + 1]];
        if (2 === $count) {
            // A line out of a group or into one: its label stands between the group and the other end.
            $from = self::inside($outer[0], $from) ? self::exit($outer[0], $from, $to) ?? $from : $from;
            $to = self::inside($outer[1], $to) ? self::exit($outer[1], $to, $from) ?? $to : $to;
        }
        $label = new Point(($from->x + $to->x) / 2.0, ($from->y + $to->y) / 2.0);
        // A slanted line has no square segment: the label sits on a short one at its middle.
        $slanted = 2 === $count && abs($points[0]->x - $points[1]->x) > 0.01 && abs($points[0]->y - $points[1]->y) > 0.01;
        $segments = OrthogonalConnection::segmentsForPoints($slanted ? [new Point($label->x, $label->y - 0.5), new Point($label->x, $label->y + 0.5)] : (2 === $count ? [$from, $to] : $points));

        return new OrthogonalConnection(new Port($points[0], PortSide::Bottom), new Port($end, PortSide::Top), $points, $segments, $label, $tangent);
    }

    /**
     * The path cut where it leaves the source and enters the target; null
     * when it runs back into either.
     *
     * @param list<Point> $points
     *
     * @return non-empty-list<Point>|null
     */
    private static function clipped(array $points, Rect $source, Rect $target): ?array
    {
        $count = \count($points);
        $start = self::exit($source, $points[0], $points[1]);
        $end = self::exit($target, $points[$count - 1], $points[$count - 2]);
        if (null === $start || null === $end) {
            return null;
        }
        $path = [$start, ...\array_slice($points, 1, $count - 2), $end];
        // Past its first leg it keeps out of the source, before its last out of the target.
        for ($i = 1; $i < \count($path); ++$i) {
            if (($i > 1 && self::crosses($path[$i - 1], $path[$i], $source, 0.0)) || ($i < \count($path) - 1 && self::crosses($path[$i - 1], $path[$i], $target, 0.0))) {
                return null;
            }
        }

        return $path;
    }

    /**
     * Where the segment from $inside towards $toward leaves $rect; null
     * when $toward is inside it too.
     */
    private static function exit(Rect $rect, Point $inside, Point $toward): ?Point
    {
        if (self::inside($rect, $toward)) {
            return null;
        }
        $dx = $toward->x - $inside->x;
        $dy = $toward->y - $inside->y;
        $t = 1.0;
        if ($dx > 0.0) {
            $t = min($t, ($rect->x + $rect->width - $inside->x) / $dx);
        } elseif ($dx < 0.0) {
            $t = min($t, ($rect->x - $inside->x) / $dx);
        }
        if ($dy > 0.0) {
            $t = min($t, ($rect->y + $rect->height - $inside->y) / $dy);
        } elseif ($dy < 0.0) {
            $t = min($t, ($rect->y - $inside->y) / $dy);
        }

        return new Point($inside->x + $t * $dx, $inside->y + $t * $dy);
    }

    /**
     * Whether the path keeps $clearance off every block but those of $skip.
     *
     * @param list<Point>         $points
     * @param array<string, true> $skip
     */
    private static function clear(array $points, RectBuckets $blocks, array $skip, float $clearance): bool
    {
        for ($i = 1; $i < \count($points); ++$i) {
            foreach ($blocks->near($points[$i - 1], $points[$i], $clearance) as $id) {
                if (!isset($skip[$id]) && self::crosses($points[$i - 1], $points[$i], $blocks->rect($id), $clearance)) {
                    return false;
                }
            }
        }

        return true;
    }

    /**
     * Whether the segment $a $b passes through $rect grown by $clearance
     * (Liang-Barsky clipping).
     */
    private static function crosses(Point $a, Point $b, Rect $rect, float $clearance): bool
    {
        $t0 = 0.0;
        $t1 = 1.0;
        $dx = $b->x - $a->x;
        $dy = $b->y - $a->y;
        $edges = [
            [-$dx, $a->x - ($rect->x - $clearance)],
            [$dx, $rect->x + $rect->width + $clearance - $a->x],
            [-$dy, $a->y - ($rect->y - $clearance)],
            [$dy, $rect->y + $rect->height + $clearance - $a->y],
        ];
        foreach ($edges as [$p, $q]) {
            if (0.0 === $p) {
                if ($q <= 0.0) {
                    return false;
                }
                continue;
            }
            $r = $q / $p;
            if ($p < 0.0) {
                $t0 = max($t0, $r);
            } else {
                $t1 = min($t1, $r);
            }
        }

        return $t1 - $t0 > 1e-6;
    }

    /**
     * $used with the segment $a $b: a horizontal one by its rounded y, a
     * vertical one by its rounded x, as low end, high end and line.
     *
     * @param array{h: array<int, list<array{float, float, float}>>, v: array<int, list<array{float, float, float}>>} $used
     *
     * @return array{h: array<int, list<array{float, float, float}>>, v: array<int, list<array{float, float, float}>>}
     */
    private static function used(array $used, Point $a, Point $b): array
    {
        if (abs($a->y - $b->y) < 0.5) {
            $used['h'][(int) round($a->y)][] = [min($a->x, $b->x), max($a->x, $b->x), $a->y];
        } elseif (abs($a->x - $b->x) < 0.5) {
            $used['v'][(int) round($a->x)][] = [min($a->y, $b->y), max($a->y, $b->y), $a->x];
        }

        return $used;
    }

    /**
     * How many segments of $points run along a segment of $used.
     *
     * @param list<Point>                                                                                             $points
     * @param array{h: array<int, list<array{float, float, float}>>, v: array<int, list<array{float, float, float}>>} $used
     */
    private static function overlaps(array $points, array $used): int
    {
        $count = 0;
        for ($i = 1; $i < \count($points); ++$i) {
            [$a, $b] = [$points[$i - 1], $points[$i]];
            if (abs($a->y - $b->y) < 0.5) {
                [$kind, $at, $low, $high] = ['h', $a->y, min($a->x, $b->x), max($a->x, $b->x)];
            } elseif (abs($a->x - $b->x) < 0.5) {
                [$kind, $at, $low, $high] = ['v', $a->x, min($a->y, $b->y), max($a->y, $b->y)];
            } else {
                continue;
            }
            for ($key = (int) round($at) - 1; $key <= (int) round($at) + 1; ++$key) {
                foreach ($used[$kind][$key] ?? [] as [$from, $to, $line]) {
                    if (abs($line - $at) < 0.5 && min($high, $to) - max($low, $from) > 1.0) {
                        ++$count;
                    }
                }
            }
        }

        return $count;
    }

    private static function inside(Rect $rect, Point $point): bool
    {
        return $point->x > $rect->x && $point->x < $rect->x + $rect->width && $point->y > $rect->y && $point->y < $rect->y + $rect->height;
    }

    private static function centre(Rect $rect): Point
    {
        return new Point($rect->x + $rect->width / 2.0, $rect->y + $rect->height / 2.0);
    }

    /**
     * @param list<Point> $points
     */
    private static function length(array $points): float
    {
        $length = 0.0;
        for ($i = 1; $i < \count($points); ++$i) {
            $length += hypot($points[$i]->x - $points[$i - 1]->x, $points[$i]->y - $points[$i - 1]->y);
        }

        return $length;
    }
}
