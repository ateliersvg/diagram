<?php

declare(strict_types=1);

namespace Atelier\Diagram\Layout\Block;

use Atelier\Diagram\Block\BlockDiagram;
use Atelier\Diagram\Block\BlockGroup;
use Atelier\Diagram\Block\BlockRelationship;
use Atelier\Diagram\Layout\Support\ArrowHeadFactory;
use Atelier\Diagram\Layout\Support\ConnectionLabelArtist;
use Atelier\Diagram\Layout\Support\ElementStyle;
use Atelier\Diagram\Layout\Support\LabelLines;
use Atelier\Diagram\Layout\Support\PathData;
use Atelier\Diagram\Layout\Support\ThemeTextMeasurer;
use Atelier\Diagram\Layout\Support\TitleArtist;
use Atelier\Diagram\Model\LineStyle;
use Atelier\Diagram\Scene\LineNode;
use Atelier\Diagram\Scene\NodeInterface;
use Atelier\Diagram\Scene\PathNode;
use Atelier\Diagram\Scene\RectNode;
use Atelier\Diagram\Scene\Scene;
use Atelier\Diagram\Scene\Style\ShapeStyle;
use Atelier\Diagram\Scene\Style\TextAnchor;
use Atelier\Diagram\Scene\Style\TextStyle;
use Atelier\Diagram\Theme\Theme;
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
        $hasRelationshipLabels = [] !== array_filter($diagram->relationships, static fn (BlockRelationship $relationship): bool => null !== $relationship->label);
        $gap = ($hasRelationshipLabels ? 12.0 : 5.0) * $su;
        $padding = 1.5 * $su;
        $titleHeight = $this->titles->blockHeight($diagram->title, $theme);
        $groupTextStyle = new TextStyle($theme->fontFamily, 0.82 * $theme->fontSize, FontWeight::Normal, TextAnchor::Start, $theme->mutedTextColor);

        /** @var array<string, array{float, float}> $sizes natural width and height of each block and group */
        $sizes = [];
        $labels = [];
        foreach ($diagram->nodes as $node) {
            $labels[$node->id] = LabelLines::of($this->measurer, $node->label, new TextStyle($theme->fontFamily, $theme->fontSize, ElementStyle::weight($diagram->styles->forElement($node->id), FontWeight::Bold)));
            $sizes[$node->id] = [max(10.0 * $su, $labels[$node->id]->width + 4.0 * $su), $labels[$node->id]->height + 3.2 * $su];
        }
        $widths = [];
        foreach ($diagram->nodes as $node) {
            $widths[$node->id] = $node->width;
        }
        /** @var array<string, BlockGroup> $groups */
        $groups = [];
        $headers = [];
        foreach ($diagram->groups as $group) {
            $groups[$group->id] = $group;
            $widths[$group->id] = $group->width;
            // A group shows its label when it has one of its own, as in Mermaid.
            $headers[$group->id] = $group->label === $group->id ? null : LabelLines::of($this->measurer, $group->label, $groupTextStyle);
            $header = null === $headers[$group->id] ? 0.0 : $headers[$group->id]->height + $su;
            [$cellWidth, $cellHeight, $columns, $rows] = $this->grid($group->items(), $group->columns, $sizes, $widths, $gap);
            $sizes[$group->id] = [
                $columns * $cellWidth + ($columns - 1) * $gap + 2.0 * $padding,
                $rows * $cellHeight + ($rows - 1) * $gap + 2.0 * $padding + $header,
            ];
        }

        [$cellWidth, $cellHeight, $columns, $rows] = $this->grid($diagram->items(), $diagram->columns, $sizes, $widths, $gap);
        $origin = new Point($margin, $margin + $titleHeight);

        // Links that bend round the outer blocks may pass the grid's edge:
        // the grid moves over to keep them off the title and the margin.
        $frames = $this->frames($diagram, $groups, $headers, $sizes, $widths, $origin, $cellWidth, $cellHeight, $columns, $gap, $padding, $su);
        $connections = $this->connections($diagram, $frames, $gap, $su);
        [$left, $top, $right, $bottom] = self::extent($connections);
        $shift = new Point(max(0.0, $origin->x - 1.5 * $su - $left), max(0.0, $origin->y - 1.5 * $su - $top));
        if ($shift->x > 0.0 || $shift->y > 0.0) {
            $origin = new Point($origin->x + $shift->x, $origin->y + $shift->y);
            $frames = $this->frames($diagram, $groups, $headers, $sizes, $widths, $origin, $cellWidth, $cellHeight, $columns, $gap, $padding, $su);
            $connections = $this->connections($diagram, $frames, $gap, $su);
            [, , $right, $bottom] = self::extent($connections);
        }

        $width = max($origin->x + $columns * $cellWidth + ($columns - 1) * $gap + $margin, $right + $margin, null === $diagram->title ? 0.0 : $this->titles->measure($diagram->title, $theme)->width + 2.0 * $margin);
        $height = max($origin->y + $rows * $cellHeight + ($rows - 1) * $gap + $margin, $bottom + $margin);

        /** @var list<NodeInterface> $nodes */
        $nodes = [];
        if (null !== $diagram->title) {
            $nodes[] = $this->titles->node($diagram->title, $theme, $width / 2.0, $margin);
        }

        $clusterStyle = new ShapeStyle($theme->nodeFillColor, $theme->mutedTextColor, 0.8 * $theme->strokeWidth, LineStyle::Dashed, opacity: 0.7);
        /** @var array<string, Rect> $blocks */
        $blocks = [];
        foreach ($diagram->nodes as $node) {
            $blocks[$node->id] = $frames[$node->id];
        }
        $labelAvoidRects = $blocks;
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
        $style = ShapeStyle::stroked($theme->edgeColor, $theme->strokeWidth);
        $labelStyle = new TextStyle($theme->fontFamily, 0.85 * $theme->fontSize, FontWeight::Normal, TextAnchor::Middle, $theme->textColor);
        foreach ($diagram->relationships as $index => $relationship) {
            $connection = $connections[$index];
            $start = $connection->startPoint();
            $end = $connection->endPoint();
            $nodes[] = $connection->isStraight()
                ? new LineNode($start->x, $start->y, $end->x, $end->y, $style)
                : new PathNode(PathData::connection($connection), $style);
            $nodes[] = $this->arrowHeads->arrow($end->x, $end->y, $connection->tipTangent->x, $connection->tipTangent->y, 1.15 * $su, 0.45 * $su, $theme->edgeColor);
            if (null !== $relationship->label) {
                $relationshipLabelNodes = [...$relationshipLabelNodes, ...$this->connectionLabels->nodes($relationship->label->text, $connection, $labelAvoidIndex, $theme, $labelStyle)];
            }
        }

        $blockStyle = new ShapeStyle($theme->nodeFillColor, $theme->mutedTextColor, 0.85 * $theme->strokeWidth);
        $textStyle = new TextStyle($theme->fontFamily, $theme->fontSize, FontWeight::Bold, TextAnchor::Middle, $theme->textColor);
        foreach ($diagram->nodes as $node) {
            $frame = $blocks[$node->id];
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
     * The frame of every block and group, the grid starting at $origin.
     *
     * @param array<string, BlockGroup>          $groups
     * @param array<string, LabelLines|null>     $headers
     * @param array<string, array{float, float}> $sizes
     * @param array<string, int>                 $widths
     *
     * @return array<string, Rect>
     */
    private function frames(BlockDiagram $diagram, array $groups, array $headers, array $sizes, array $widths, Point $origin, float $cellWidth, float $cellHeight, int $columns, float $gap, float $padding, float $su): array
    {
        $frames = [];
        foreach ($this->place($diagram->items(), $columns, $widths, $origin, $cellWidth, $cellHeight, $gap) as $id => $frame) {
            $frames[$id] = $frame;
            if (!isset($groups[$id])) {
                continue;
            }
            // A group fills its cells: its own cells grow to fill it.
            $group = $groups[$id];
            $header = null === $headers[$id] ? 0.0 : $headers[$id]->height + $su;
            [, , $innerColumns, $innerRows] = $this->grid($group->items(), $group->columns, $sizes, $widths, $gap);
            $innerWidth = ($frame->width - 2.0 * $padding - ($innerColumns - 1) * $gap) / $innerColumns;
            $innerHeight = ($frame->height - 2.0 * $padding - $header - ($innerRows - 1) * $gap) / $innerRows;
            $inner = new Point($frame->x + $padding, $frame->y + $padding + $header);
            $frames = [...$frames, ...$this->place($group->items(), $innerColumns, $widths, $inner, $innerWidth, $innerHeight, $gap)];
        }

        return $frames;
    }

    /**
     * One connection per relationship, each kept off the lines of those
     * before it where it can be.
     *
     * @param array<string, Rect> $frames
     *
     * @return list<OrthogonalConnection>
     */
    private function connections(BlockDiagram $diagram, array $frames, float $gap, float $su): array
    {
        $blocks = [];
        foreach ($diagram->nodes as $node) {
            $blocks[$node->id] = $frames[$node->id];
        }
        $connections = [];
        $used = [];
        foreach ($diagram->relationships as $relationship) {
            $connection = $this->connect($relationship->from, $relationship->to, $blocks, $used, $gap, $su);
            for ($i = 1; $i < \count($connection->points); ++$i) {
                $used[] = [$connection->points[$i - 1], $connection->points[$i]];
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
     * The cell size, columns and rows of a grid: a cell as wide as the
     * widest item per column it spans, as tall as the tallest item.
     *
     * @param list<string|int>                   $items
     * @param array<string, array{float, float}> $sizes
     * @param array<string, int>                 $widths
     *
     * @return array{float, float, int, int}
     */
    private function grid(array $items, ?int $columns, array $sizes, array $widths, float $gap): array
    {
        $spans = array_map(static fn (string|int $item): int => \is_int($item) ? $item : $widths[$item], $items);
        $columns ??= array_sum($spans);
        $cellWidth = 0.0;
        $cellHeight = 0.0;
        foreach ($items as $index => $item) {
            if (\is_string($item)) {
                $span = min($spans[$index], $columns);
                $cellWidth = max($cellWidth, ($sizes[$item][0] - ($span - 1) * $gap) / $span);
                $cellHeight = max($cellHeight, $sizes[$item][1]);
            }
        }

        return [$cellWidth, $cellHeight, $columns, $this->rows($spans, $columns)];
    }

    /**
     * @param list<int> $spans
     */
    private function rows(array $spans, int $columns): int
    {
        $row = 0;
        $column = 0;
        foreach ($spans as $span) {
            $span = min($span, $columns);
            // An item that does not fit what is left of a row starts the next.
            if ($column > 0 && $column + $span > $columns) {
                ++$row;
                $column = 0;
            }
            $column += $span;
        }

        return $row + 1;
    }

    /**
     * The frame of each block and group of a grid, filled row by row.
     *
     * @param list<string|int>   $items
     * @param array<string, int> $widths
     *
     * @return array<string, Rect>
     */
    private function place(array $items, int $columns, array $widths, Point $origin, float $cellWidth, float $cellHeight, float $gap): array
    {
        $frames = [];
        $row = 0;
        $column = 0;
        foreach ($items as $item) {
            $span = min(\is_int($item) ? $item : $widths[$item], $columns);
            if ($column > 0 && $column + $span > $columns) {
                ++$row;
                $column = 0;
            }
            if (\is_string($item)) {
                $frames[$item] = new Rect(
                    $origin->x + $column * ($cellWidth + $gap),
                    $origin->y + $row * ($cellHeight + $gap),
                    $span * $cellWidth + ($span - 1) * $gap,
                    $cellHeight,
                );
            }
            $column += $span;
        }

        return $frames;
    }

    /**
     * Straight from centre to centre, cut at the borders, as in Mermaid;
     * when another block is in the way, the shortest path through the gaps
     * that misses every block.
     *
     * @param array<string, Rect>       $blocks
     * @param list<array{Point, Point}> $used   the segments of the links drawn before
     */
    private function connect(string $from, string $to, array $blocks, array $used, float $gap, float $su): OrthogonalConnection
    {
        $source = $blocks[$from];
        $target = $blocks[$to];
        $others = array_values(array_filter($blocks, static fn (string $id): bool => $id !== $from && $id !== $to, \ARRAY_FILTER_USE_KEY));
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

        $candidates = [[$s, $t]];
        // Bent paths through the gaps: out of one side, along a gap, into the other.
        $xs = [];
        $ys = [];
        foreach ($blocks as $block) {
            $xs[] = $block->x - $gap / 2.0;
            $xs[] = $block->x + $block->width + $gap / 2.0;
            $ys[] = $block->y - $gap / 2.0;
            $ys[] = $block->y + $block->height + $gap / 2.0;
        }
        foreach (array_unique($ys) as $y) {
            $candidates[] = [$s, new Point($s->x, $y), new Point($t->x, $y), $t];
        }
        foreach (array_unique($xs) as $x) {
            $candidates[] = [$s, new Point($x, $s->y), new Point($x, $t->y), $t];
        }
        $candidates[] = [$s, new Point($t->x, $s->y), $t];
        $candidates[] = [$s, new Point($s->x, $t->y), $t];

        $best = null;
        $bestLength = \INF;
        foreach ($candidates as $points) {
            $points = self::clipped($points, $source, $target);
            if (null === $points || !self::clear($points, $others, 0.25 * $su)) {
                continue;
            }
            $length = self::length($points) + (\count($points) - 2) * $gap + self::overlaps($points, $used) * 4.0 * $gap;
            if ($length < $bestLength - 0.01) {
                $best = $points;
                $bestLength = $length;
            }
        }
        $points = $best ?? self::clipped([$s, $t], $source, $target) ?? [$s, $t];

        $count = \count($points);
        $last = $points[$count - 2];
        $end = $points[$count - 1];
        $length = hypot($end->x - $last->x, $end->y - $last->y);
        $tangent = $length > 0.0 ? new Point(($end->x - $last->x) / $length, ($end->y - $last->y) / $length) : new Point(0.0, 1.0);
        $middle = intdiv($count - 1, 2);
        $label = new Point(($points[$middle]->x + $points[$middle + 1]->x) / 2.0, ($points[$middle]->y + $points[$middle + 1]->y) / 2.0);
        $segments = 2 === $count ? OrthogonalConnection::segmentsForPoints([$points[0], new Point($points[0]->x, $points[1]->y)]) : OrthogonalConnection::segmentsForPoints($points);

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
     * @param list<Point> $points
     * @param list<Rect>  $blocks
     */
    private static function clear(array $points, array $blocks, float $clearance): bool
    {
        for ($i = 1; $i < \count($points); ++$i) {
            foreach ($blocks as $block) {
                if (self::crosses($points[$i - 1], $points[$i], $block, $clearance)) {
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
     * How many segments of $points run along a segment of $used.
     *
     * @param list<Point>               $points
     * @param list<array{Point, Point}> $used
     */
    private static function overlaps(array $points, array $used): int
    {
        $count = 0;
        for ($i = 1; $i < \count($points); ++$i) {
            [$a, $b] = [$points[$i - 1], $points[$i]];
            foreach ($used as [$c, $d]) {
                $horizontal = abs($a->y - $b->y) < 0.5 && abs($c->y - $d->y) < 0.5 && abs($a->y - $c->y) < 0.5
                    && min(max($a->x, $b->x), max($c->x, $d->x)) - max(min($a->x, $b->x), min($c->x, $d->x)) > 1.0;
                $vertical = abs($a->x - $b->x) < 0.5 && abs($c->x - $d->x) < 0.5 && abs($a->x - $c->x) < 0.5
                    && min(max($a->y, $b->y), max($c->y, $d->y)) - max(min($a->y, $b->y), min($c->y, $d->y)) > 1.0;
                if ($horizontal || $vertical) {
                    ++$count;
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
