<?php

declare(strict_types=1);

namespace Atelier\Diagram\Layout\Architecture;

use Atelier\Diagram\Architecture\ArchitectureDiagram;
use Atelier\Diagram\Architecture\ArchitectureNode;
use Atelier\Diagram\Architecture\ArchitectureNodeKind;
use Atelier\Diagram\Architecture\ArchitectureRelationship;
use Atelier\Diagram\Architecture\ArchitectureSide;
use Atelier\Diagram\Layout\Support\ArrowHeadFactory;
use Atelier\Diagram\Layout\Support\ConnectionLabelArtist;
use Atelier\Diagram\Layout\Support\PathData;
use Atelier\Diagram\Layout\Support\ThemeTextMeasurer;
use Atelier\Diagram\Layout\Support\TitleArtist;
use Atelier\Diagram\Scene\LineNode;
use Atelier\Diagram\Scene\NodeInterface;
use Atelier\Diagram\Scene\PathNode;
use Atelier\Diagram\Scene\RectNode;
use Atelier\Diagram\Scene\Scene;
use Atelier\Diagram\Scene\Style\ShapeStyle;
use Atelier\Diagram\Scene\Style\TextAnchor;
use Atelier\Diagram\Scene\Style\TextStyle;
use Atelier\Diagram\Scene\TextNode;
use Atelier\Diagram\Theme\Theme;
use Atelier\Layout\Connection\OrthogonalConnection;
use Atelier\Layout\Connection\Port;
use Atelier\Layout\Connection\PortSide;
use Atelier\Layout\Geometry\Point;
use Atelier\Layout\Geometry\Rect;
use Atelier\Layout\Geometry\RectIndex;
use Atelier\Layout\Text\FontWeight;
use Atelier\Layout\Text\TextMeasurerInterface;

final class ArchitectureLayoutEngine
{
    private readonly ArrowHeadFactory $arrowHeads;

    private readonly TitleArtist $titleArtist;

    private readonly ConnectionLabelArtist $connectionLabels;

    public function __construct(
        private readonly TextMeasurerInterface $measurer = new ThemeTextMeasurer(),
    ) {
        $this->arrowHeads = new ArrowHeadFactory();
        $this->titleArtist = new TitleArtist($this->measurer);
        $this->connectionLabels = new ConnectionLabelArtist($this->measurer);
    }

    public function layout(ArchitectureDiagram $diagram, Theme $theme): Scene
    {
        $su = $theme->spacingUnit;
        $margin = 4.0 * $su;
        $hasRelationshipLabels = [] !== array_filter($diagram->relationships, static fn (ArchitectureRelationship $relationship): bool => null !== $relationship->label);
        $groupGap = ($hasRelationshipLabels ? 13.0 : 6.0) * $su;
        $nodeGap = ($hasRelationshipLabels ? 10.0 : 5.0) * $su;
        $groupPadding = 2.0 * $su;
        $groupHeaderHeight = 3.25 * $su;
        $nodeHeight = 7.25 * $su;
        $titleBlockHeight = $this->titleArtist->blockHeight($diagram->title, $theme);

        $nodeWidth = 17.0 * $su;
        foreach ($diagram->nodes as $node) {
            $labelWidth = $this->measurer->measureLine($node->label->text, $theme->fontSize, FontWeight::Bold)->width;
            $kindWidth = $this->measurer->measureLine($this->kindLabel($node->kind), 0.78 * $theme->fontSize)->width;
            $nodeWidth = max($nodeWidth, $labelWidth + 4.0 * $su, $kindWidth + 4.0 * $su);
        }

        // A unit is a group with its services, or a service of no group.
        /** @var array<string, string> $unitOf */
        $unitOf = [];
        /** @var array<string, list<string>> $members */
        $members = [];
        foreach ($diagram->groups as $group) {
            foreach ($diagram->nodes as $node) {
                if ($node->groupId === $group->id) {
                    $unitOf[$node->id] = 'group:'.$group->id;
                    $members['group:'.$group->id][] = $node->id;
                }
            }
        }
        foreach ($diagram->nodes as $node) {
            if (!isset($unitOf[$node->id])) {
                $unitOf[$node->id] = 'node:'.$node->id;
                $members['node:'.$node->id] = [$node->id];
            }
        }

        // Cells inside each unit, then units on a grid, both from the edge sides.
        $inner = [];
        $inside = [];
        $between = [];
        foreach ($diagram->relationships as $relationship) {
            $offset = self::offset($relationship);
            if ($unitOf[$relationship->from] === $unitOf[$relationship->to]) {
                $inside[] = [$relationship->from, $relationship->to, $offset];
            } else {
                $between[] = [$unitOf[$relationship->from], $unitOf[$relationship->to], $offset];
            }
        }
        $unitSizes = [];
        foreach ($members as $unit => $ids) {
            $inner[$unit] = self::grid($ids, $inside);
            $columns = 1;
            $rows = 1;
            foreach ($inner[$unit] as [$column, $row]) {
                $columns = max($columns, $column + 1);
                $rows = max($rows, $row + 1);
            }
            $unitSizes[$unit] = str_starts_with($unit, 'group:')
                ? [$columns * $nodeWidth + ($columns - 1) * $nodeGap + 2.0 * $groupPadding, $rows * $nodeHeight + ($rows - 1) * $nodeGap + 2.0 * $groupPadding + $groupHeaderHeight]
                : [$nodeWidth, $nodeHeight];
        }
        $outer = self::grid(array_keys($members), $between);
        $columnWidths = [];
        $rowHeights = [];
        foreach ($outer as $unit => [$column, $row]) {
            $columnWidths[$column] = max($columnWidths[$column] ?? 0.0, $unitSizes[$unit][0]);
            $rowHeights[$row] = max($rowHeights[$row] ?? 0.0, $unitSizes[$unit][1]);
        }
        $columnX = self::starts($columnWidths, $groupGap);
        $rowY = self::starts($rowHeights, $groupGap);

        $origin = [$margin, $margin + $titleBlockHeight];
        /** @var array<string, Rect> $groupFrames */
        $groupFrames = [];
        /** @var array<string, Rect> $nodeFrames */
        $nodeFrames = [];
        foreach ($outer as $unit => [$column, $row]) {
            [$unitWidth, $unitHeight] = $unitSizes[$unit];
            $x = $origin[0] + $columnX[$column] + ($columnWidths[$column] - $unitWidth) / 2.0;
            $y = $origin[1] + $rowY[$row] + ($rowHeights[$row] - $unitHeight) / 2.0;
            $cellsAt = [$x, $y];
            if (str_starts_with($unit, 'group:')) {
                $groupFrames[substr($unit, 6)] = new Rect($x, $y, $unitWidth, $unitHeight);
                $cellsAt = [$x + $groupPadding, $y + $groupHeaderHeight + $groupPadding];
            }
            foreach ($inner[$unit] as $id => [$cellColumn, $cellRow]) {
                $nodeFrames[$id] = new Rect($cellsAt[0] + $cellColumn * ($nodeWidth + $nodeGap), $cellsAt[1] + $cellRow * ($nodeHeight + $nodeGap), $nodeWidth, $nodeHeight);
            }
        }

        $headers = [];
        foreach ($groupFrames as $groupId => $frame) {
            $headers[$groupId] = new Rect($frame->x, $frame->y, $frame->width, $groupHeaderHeight);
        }
        $connections = $this->connections($diagram, $nodeFrames, $headers, $groupFrames, $nodeGap, $su);

        // Edges bending round the outer services may pass the grid's edge: everything moves over.
        [$left, $top, $right, $bottom] = self::extent([...$nodeFrames, ...$groupFrames], $connections);
        $dx = $margin - $left;
        $dy = $margin + $titleBlockHeight - $top;
        $width = max($right + $dx + $margin, null === $diagram->title ? 0.0 : $this->titleArtist->measure($diagram->title, $theme)->width + 2.0 * $margin);
        $height = $bottom + $dy + $margin;
        $move = static fn (Rect $rect): Rect => new Rect($rect->x + $dx, $rect->y + $dy, $rect->width, $rect->height);
        $nodeFrames = array_map($move, $nodeFrames);
        $groupFrames = array_map($move, $groupFrames);
        $headers = array_map($move, $headers);
        $connections = array_map(static fn (array $connection): array => [...$connection, 'connection' => self::moved($connection['connection'], $dx, $dy)], $connections);

        /** @var list<NodeInterface> $nodes */
        $nodes = [];
        if (null !== $diagram->title) {
            $nodes[] = $this->titleArtist->node($diagram->title, $theme, $width / 2.0, $margin);
        }

        $labelAvoidRects = $nodeFrames;
        foreach ($diagram->groups as $group) {
            if (isset($groupFrames[$group->id])) {
                $nodes = [...$nodes, ...$this->groupNodes($groupFrames[$group->id], $group->label->text, $theme)];
                $labelAvoidRects['group.'.$group->id.'.header'] = $headers[$group->id];
            }
        }

        $labelAvoidIndex = RectIndex::from($labelAvoidRects);
        /** @var list<NodeInterface> $relationshipLabelNodes */
        $relationshipLabelNodes = [];
        $style = ShapeStyle::stroked($theme->edgeColor, $theme->strokeWidth);
        $labelStyle = new TextStyle($theme->fontFamily, 0.72 * $theme->fontSize, FontWeight::Normal, TextAnchor::Middle, $theme->textColor);
        foreach ($connections as ['relationship' => $relationship, 'connection' => $connection]) {
            $start = $connection->startPoint();
            $end = $connection->endPoint();
            $nodes[] = $connection->isStraight()
                ? new LineNode($start->x, $start->y, $end->x, $end->y, $style)
                : new PathNode(PathData::connection($connection), $style);
            $points = $connection->points;
            $count = \count($points);
            if ($relationship->arrowAtTo) {
                $nodes[] = $this->arrowHeads->arrow($end->x, $end->y, ...[...self::unit($points[$count - 2], $end), 1.15 * $su, 0.45 * $su, $theme->edgeColor]);
            }
            if ($relationship->arrowAtFrom) {
                $nodes[] = $this->arrowHeads->arrow($start->x, $start->y, ...[...self::unit($points[1], $start), 1.15 * $su, 0.45 * $su, $theme->edgeColor]);
            }
            if (null !== $relationship->label) {
                $relationshipLabelNodes = [...$relationshipLabelNodes, ...$this->connectionLabels->nodes($relationship->label->text, $connection, $labelAvoidIndex, $theme, $labelStyle)];
            }
        }

        foreach ($diagram->nodes as $node) {
            $nodes = [...$nodes, ...$this->nodeNodes($node, $nodeFrames[$node->id], $theme)];
        }

        return new Scene($width, $height, $theme->backgroundColor, [...$nodes, ...$relationshipLabelNodes], title: $diagram->title?->text);
    }

    /**
     * Where an edge puts its target against its source, in cells: away
     * from the side it leaves by and towards the side it enters by, so
     * `a:R -- L:b` puts b right of a, `a:B -- T:b` below it.
     *
     * @return array{int, int}
     */
    private static function offset(ArchitectureRelationship $relationship): array
    {
        if (null === $relationship->fromSide && null === $relationship->toSide) {
            return [1, 0];
        }
        [$fx, $fy] = $relationship->fromSide?->direction() ?? [0, 0];
        [$tx, $ty] = $relationship->toSide?->direction() ?? [0, 0];
        $offset = [$fx - $tx <=> 0, $fy - $ty <=> 0];

        return [0, 0] === $offset ? [0, 1] : $offset;
    }

    /**
     * Grid cells for $ids, each edge putting one end at its offset from the
     * other, the nearest free cell when that one is taken; what no edge
     * reaches starts right of what is placed.
     *
     * @param list<string>                                 $ids
     * @param list<array{string, string, array{int, int}}> $edges
     *
     * @return array<string, array{int, int}>
     */
    private static function grid(array $ids, array $edges): array
    {
        $cells = [];
        $taken = [];
        $take = static function (string $id, int $x, int $y) use (&$cells, &$taken): void {
            for ($radius = 0;; ++$radius) {
                $candidates = [];
                for ($i = -$radius; $i <= $radius; ++$i) {
                    for ($j = -$radius; $j <= $radius; ++$j) {
                        if (max(abs($i), abs($j)) === $radius && !isset($taken[($x + $i).','.($y + $j)])) {
                            $candidates[] = [abs($i) + abs($j), $j, $i];
                        }
                    }
                }
                if ([] !== $candidates) {
                    sort($candidates);
                    [, $j, $i] = $candidates[0];
                    $cells[$id] = [$x + $i, $y + $j];
                    $taken[($x + $i).','.($y + $j)] = true;

                    return;
                }
            }
        };
        foreach ($ids as $seed) {
            if (isset($cells[$seed])) {
                continue;
            }
            $right = [] === $cells ? -1 : max(array_map(static fn (array $cell): int => $cell[0], $cells));
            $take($seed, $right + 1, 0);
            $queue = [$seed];
            while ([] !== $queue) {
                $id = array_shift($queue);
                foreach ($edges as [$from, $to, [$dx, $dy]]) {
                    [$other, $sign] = $from === $id ? [$to, 1] : ($to === $id ? [$from, -1] : [null, 0]);
                    if (null !== $other && !isset($cells[$other]) && \in_array($other, $ids, true)) {
                        $take($other, $cells[$id][0] + $sign * $dx, $cells[$id][1] + $sign * $dy);
                        $queue[] = $other;
                    }
                }
            }
        }
        $minX = \PHP_INT_MAX;
        $minY = \PHP_INT_MAX;
        foreach ($cells as [$x, $y]) {
            $minX = min($minX, $x);
            $minY = min($minY, $y);
        }

        return array_map(static fn (array $cell): array => [$cell[0] - $minX, $cell[1] - $minY], $cells);
    }

    /**
     * Where each column or row starts, $gap apart.
     *
     * @param array<int, float> $sizes
     *
     * @return array<int, float>
     */
    private static function starts(array $sizes, float $gap): array
    {
        $last = -1;
        foreach (array_keys($sizes) as $index) {
            $last = max($last, $index);
        }
        $starts = [];
        $at = 0.0;
        for ($index = 0; $index <= $last; ++$index) {
            $starts[$index] = $at;
            $at += ($sizes[$index] ?? 0.0) + $gap;
        }

        return $starts;
    }

    /**
     * Each edge from its declared side to its declared side, or the sides
     * facing each other; straight when they line up, otherwise the
     * shortest path round the services, off the edges drawn before.
     *
     * @param array<string, Rect> $frames
     * @param array<string, Rect> $headers
     * @param array<string, Rect> $groups
     *
     * @return list<array{relationship: ArchitectureRelationship, connection: OrthogonalConnection}>
     */
    private function connections(ArchitectureDiagram $diagram, array $frames, array $headers, array $groups, float $gap, float $su): array
    {
        // Several edges on one side of a service share it out.
        $sides = [];
        $ends = [];
        foreach ($diagram->relationships as $index => $relationship) {
            [$fromSide, $toSide] = self::sides($relationship, $frames[$relationship->from], $frames[$relationship->to]);
            $sides[$index] = [$fromSide, $toSide];
            $ends[$relationship->from.'|'.$fromSide->value][] = $index.'from';
            $ends[$relationship->to.'|'.$toSide->value][] = $index.'to';
        }
        $port = static function (string $id, ArchitectureSide $side, string $end) use ($frames, $ends): Point {
            $frame = $frames[$id];
            $shared = $ends[$id.'|'.$side->value];
            $share = (array_search($end, $shared, true) + 1) / (\count($shared) + 1);

            return match ($side) {
                ArchitectureSide::Left => new Point($frame->x, $frame->y + $share * $frame->height),
                ArchitectureSide::Right => new Point($frame->x + $frame->width, $frame->y + $share * $frame->height),
                ArchitectureSide::Top => new Point($frame->x + $share * $frame->width, $frame->y),
                ArchitectureSide::Bottom => new Point($frame->x + $share * $frame->width, $frame->y + $frame->height),
            };
        };

        $xs = [];
        $ys = [];
        foreach ([...$frames, ...$groups] as $rect) {
            $xs[] = $rect->x - $gap / 2.0;
            $xs[] = $rect->x + $rect->width + $gap / 2.0;
            $ys[] = $rect->y - $gap / 2.0;
            $ys[] = $rect->y + $rect->height + $gap / 2.0;
        }
        $xs = array_values(array_unique($xs));
        $ys = array_values(array_unique($ys));

        $connections = [];
        $used = [];
        foreach ($diagram->relationships as $index => $relationship) {
            [$fromSide, $toSide] = $sides[$index];
            $start = $port($relationship->from, $fromSide, $index.'from');
            $end = $port($relationship->to, $toSide, $index.'to');
            [$fx, $fy] = $fromSide->direction();
            [$tx, $ty] = $toSide->direction();
            $out = new Point($start->x + 1.5 * $su * $fx, $start->y + 1.5 * $su * $fy);
            $in = new Point($end->x + 1.5 * $su * $tx, $end->y + 1.5 * $su * $ty);

            $candidates = [
                [$start, $end],
                [$start, $out, new Point($in->x, $out->y), $in, $end],
                [$start, $out, new Point($out->x, $in->y), $in, $end],
            ];
            foreach ($xs as $x) {
                $candidates[] = [$start, $out, new Point($x, $out->y), new Point($x, $in->y), $in, $end];
            }
            foreach ($ys as $y) {
                $candidates[] = [$start, $out, new Point($out->x, $y), new Point($in->x, $y), $in, $end];
            }
            $others = array_values(array_filter($frames, static fn (string $id): bool => $id !== $relationship->from && $id !== $relationship->to, \ARRAY_FILTER_USE_KEY));
            $source = $frames[$relationship->from];
            $target = $frames[$relationship->to];

            $best = [$start, $out, $in, $end];
            $bestScore = \INF;
            foreach ($candidates as $points) {
                $points = self::simplified($points);
                if (!self::axisAligned($points) || !self::clear($points, $others, 0.25 * $su) || !self::keepsOut($points, $source, $target)) {
                    continue;
                }
                $score = self::length($points) + (\count($points) - 2) * $gap
                    + self::overlaps($points, $used) * 4.0 * $gap
                    + \count(array_filter($headers, static fn (Rect $header): bool => !self::clear($points, [$header], 0.0))) * 2.0 * $gap;
                if ($score < $bestScore - 0.01) {
                    $best = $points;
                    $bestScore = $score;
                }
            }
            $best = self::simplified($best);
            for ($i = 1; $i < \count($best); ++$i) {
                $used[] = [$best[$i - 1], $best[$i]];
            }
            $middle = intdiv(\count($best) - 1, 2);
            $label = new Point(($best[$middle]->x + $best[$middle + 1]->x) / 2.0, ($best[$middle]->y + $best[$middle + 1]->y) / 2.0);
            $connections[] = [
                'relationship' => $relationship,
                'connection' => new OrthogonalConnection(
                    new Port($start, self::portSide($fromSide)),
                    new Port($end, self::portSide($toSide)),
                    $best,
                    OrthogonalConnection::segmentsForPoints($best),
                    $label,
                    new Point(...self::unit($best[\count($best) - 2], $end)),
                ),
            ];
        }

        return $connections;
    }

    /**
     * The sides an edge was written with, or the ones that face each other.
     *
     * @return array{ArchitectureSide, ArchitectureSide}
     */
    private static function sides(ArchitectureRelationship $relationship, Rect $from, Rect $to): array
    {
        $dx = ($to->x + $to->width / 2.0) - ($from->x + $from->width / 2.0);
        $dy = ($to->y + $to->height / 2.0) - ($from->y + $from->height / 2.0);
        [$toward, $back] = abs($dx) >= abs($dy)
            ? ($dx >= 0.0 ? [ArchitectureSide::Right, ArchitectureSide::Left] : [ArchitectureSide::Left, ArchitectureSide::Right])
            : ($dy >= 0.0 ? [ArchitectureSide::Bottom, ArchitectureSide::Top] : [ArchitectureSide::Top, ArchitectureSide::Bottom]);

        return [$relationship->fromSide ?? $toward, $relationship->toSide ?? $back];
    }

    private static function portSide(ArchitectureSide $side): PortSide
    {
        return match ($side) {
            ArchitectureSide::Left => PortSide::Left,
            ArchitectureSide::Right => PortSide::Right,
            ArchitectureSide::Top => PortSide::Top,
            ArchitectureSide::Bottom => PortSide::Bottom,
        };
    }

    /**
     * The unit vector from $from to $to.
     *
     * @return array{float, float}
     */
    private static function unit(Point $from, Point $to): array
    {
        $length = hypot($to->x - $from->x, $to->y - $from->y);

        return $length > 0.0 ? [($to->x - $from->x) / $length, ($to->y - $from->y) / $length] : [1.0, 0.0];
    }

    /**
     * Without repeated points or points in the middle of a straight run.
     *
     * @param non-empty-list<Point> $points
     *
     * @return non-empty-list<Point>
     */
    private static function simplified(array $points): array
    {
        $kept = [$points[0]];
        foreach (\array_slice($points, 1) as $point) {
            $last = $kept[\count($kept) - 1];
            if (abs($point->x - $last->x) < 0.01 && abs($point->y - $last->y) < 0.01) {
                continue;
            }
            if (\count($kept) >= 2) {
                $before = $kept[\count($kept) - 2];
                if ((abs($before->x - $last->x) < 0.01 && abs($last->x - $point->x) < 0.01) || (abs($before->y - $last->y) < 0.01 && abs($last->y - $point->y) < 0.01)) {
                    $kept[\count($kept) - 1] = $point;
                    continue;
                }
            }
            $kept[] = $point;
        }

        return \count($kept) >= 2 ? $kept : [$points[0], $points[\count($points) - 1]];
    }

    /**
     * @param list<Point> $points
     */
    private static function axisAligned(array $points): bool
    {
        for ($i = 1; $i < \count($points); ++$i) {
            if (abs($points[$i]->x - $points[$i - 1]->x) > 0.01 && abs($points[$i]->y - $points[$i - 1]->y) > 0.01) {
                return false;
            }
        }

        return true;
    }

    /**
     * Whether the path keeps out of its source and its target, touching
     * them only on their outline, where it leaves and enters.
     *
     * @param list<Point> $points
     */
    private static function keepsOut(array $points, Rect $source, Rect $target): bool
    {
        return self::clear($points, [self::shrunk($source), self::shrunk($target)], 0.0);
    }

    private static function shrunk(Rect $rect): Rect
    {
        return new Rect($rect->x + 0.5, $rect->y + 0.5, max(0.0, $rect->width - 1.0), max(0.0, $rect->height - 1.0));
    }

    /**
     * @param list<Point> $points
     * @param list<Rect>  $rects
     */
    private static function clear(array $points, array $rects, float $clearance): bool
    {
        for ($i = 1; $i < \count($points); ++$i) {
            [$a, $b] = [$points[$i - 1], $points[$i]];
            foreach ($rects as $rect) {
                $left = $rect->x - $clearance;
                $right = $rect->x + $rect->width + $clearance;
                $top = $rect->y - $clearance;
                $bottom = $rect->y + $rect->height + $clearance;
                if (min($a->x, $b->x) < $right && max($a->x, $b->x) > $left && min($a->y, $b->y) < $bottom && max($a->y, $b->y) > $top) {
                    return false;
                }
            }
        }

        return true;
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

    /**
     * @param list<Point> $points
     */
    private static function length(array $points): float
    {
        $length = 0.0;
        for ($i = 1; $i < \count($points); ++$i) {
            $length += abs($points[$i]->x - $points[$i - 1]->x) + abs($points[$i]->y - $points[$i - 1]->y);
        }

        return $length;
    }

    /**
     * Left, top, right and bottom of the frames and every edge point.
     *
     * @param array<string, Rect>                                                                   $frames
     * @param list<array{relationship: ArchitectureRelationship, connection: OrthogonalConnection}> $connections
     *
     * @return array{float, float, float, float}
     */
    private static function extent(array $frames, array $connections): array
    {
        $extent = [\INF, \INF, -\INF, -\INF];
        foreach ($frames as $frame) {
            $extent = [min($extent[0], $frame->x), min($extent[1], $frame->y), max($extent[2], $frame->x + $frame->width), max($extent[3], $frame->y + $frame->height)];
        }
        foreach ($connections as ['connection' => $connection]) {
            foreach ($connection->points as $point) {
                $extent = [min($extent[0], $point->x), min($extent[1], $point->y), max($extent[2], $point->x), max($extent[3], $point->y)];
            }
        }

        return $extent;
    }

    private static function moved(OrthogonalConnection $connection, float $dx, float $dy): OrthogonalConnection
    {
        $move = static fn (Point $point): Point => new Point($point->x + $dx, $point->y + $dy);
        $points = array_map($move, $connection->points);

        return new OrthogonalConnection(
            new Port($move($connection->start->point), $connection->start->side),
            new Port($move($connection->end->point), $connection->end->side),
            $points,
            OrthogonalConnection::segmentsForPoints($points),
            $move($connection->labelPoint),
            $connection->tipTangent,
        );
    }

    /**
     * @return list<NodeInterface>
     */
    private function groupNodes(Rect $frame, string $label, Theme $theme): array
    {
        $style = new ShapeStyle($theme->nodeFillColor, $theme->nodeStrokeColor, $theme->strokeWidth, opacity: 0.92);
        $headerStyle = new ShapeStyle($theme->nodeStrokeColor, null, 0.0, opacity: 0.14);
        $railStyle = ShapeStyle::filled($theme->nodeStrokeColor);
        $separatorStyle = ShapeStyle::stroked($theme->nodeStrokeColor, 0.75 * $theme->strokeWidth);
        $textStyle = new TextStyle($theme->fontFamily, $theme->fontSize, FontWeight::Bold, TextAnchor::Start, $theme->textColor);
        $metrics = $this->measurer->measureLine($label, $theme->fontSize, FontWeight::Bold);
        $headerHeight = 3.25 * $theme->spacingUnit;

        return [
            new RectNode($frame->x, $frame->y, $frame->width, $frame->height, $style, 6.0),
            new RectNode($frame->x, $frame->y, $frame->width, $headerHeight, $headerStyle, 6.0),
            new RectNode($frame->x, $frame->y, 0.55 * $theme->spacingUnit, $headerHeight, $railStyle, 0.0),
            new LineNode($frame->x, $frame->y + $headerHeight, $frame->right(), $frame->y + $headerHeight, $separatorStyle),
            new TextNode($frame->x + 1.5 * $theme->spacingUnit, $frame->y + ($headerHeight - $metrics->height) / 2.0 + $metrics->ascent, $label, $textStyle),
        ];
    }

    /**
     * @return list<NodeInterface>
     */
    private function nodeNodes(ArchitectureNode $node, Rect $frame, Theme $theme): array
    {
        [$fill, $stroke] = $this->colorsFor($node->kind, $theme);
        $boxStyle = new ShapeStyle($fill, $stroke, $theme->strokeWidth);
        $badgeStyle = ShapeStyle::filled($stroke);
        $kindStyle = new TextStyle($theme->fontFamily, 0.66 * $theme->fontSize, FontWeight::Bold, TextAnchor::Middle, $theme->inkOn($stroke));
        $labelStyle = new TextStyle($theme->fontFamily, $theme->fontSize, FontWeight::Bold, TextAnchor::Middle, $theme->textColor);
        $kindText = $this->kindLabel($node->kind);
        $kindMetrics = $this->measurer->measureLine($kindText, $kindStyle->fontSize, FontWeight::Bold);
        $labelMetrics = $this->measurer->measureLine($node->label->text, $theme->fontSize, FontWeight::Bold);
        $badgeHeight = 1.65 * $theme->spacingUnit;
        $badgeWidth = min($frame->width - 1.4 * $theme->spacingUnit, $kindMetrics->width + 1.45 * $theme->spacingUnit);
        $badgeX = $frame->x + 0.7 * $theme->spacingUnit;
        $badgeY = $frame->y + 0.7 * $theme->spacingUnit;
        $labelY = $frame->y + $frame->height - 1.25 * $theme->spacingUnit;

        return [
            new RectNode($frame->x, $frame->y, $frame->width, $frame->height, $boxStyle, 5.0),
            new RectNode($badgeX, $badgeY, $badgeWidth, $badgeHeight, $badgeStyle, 2.0),
            new TextNode($badgeX + $badgeWidth / 2.0, $badgeY + ($badgeHeight - $kindMetrics->height) / 2.0 + $kindMetrics->ascent, $kindText, $kindStyle),
            new TextNode($frame->x + $frame->width / 2.0, $labelY - $labelMetrics->height + $labelMetrics->ascent, $node->label->text, $labelStyle),
        ];
    }

    /**
     * @return array{string, string}
     */
    private function colorsFor(ArchitectureNodeKind $kind, Theme $theme): array
    {
        return match ($kind) {
            ArchitectureNodeKind::Person => [$this->tint($this->accentColor($theme, 0), $theme), $this->accentColor($theme, 0)],
            ArchitectureNodeKind::System => [$this->tint($this->accentColor($theme, 2), $theme), $this->accentColor($theme, 2)],
            ArchitectureNodeKind::Container => [$this->tint($this->accentColor($theme, 3), $theme), $this->accentColor($theme, 3)],
            ArchitectureNodeKind::Component => [$theme->nodeFillColor, $theme->nodeStrokeColor],
            ArchitectureNodeKind::Database => [$this->tint($this->accentColor($theme, 4), $theme), $this->accentColor($theme, 4)],
            ArchitectureNodeKind::Queue => [$this->tint($this->accentColor($theme, 5), $theme), $this->accentColor($theme, 5)],
            ArchitectureNodeKind::External => [$theme->nodeFillColor, $theme->mutedTextColor],
        };
    }

    private function accentColor(Theme $theme, int $index): string
    {
        return $theme->accentColors[$index % \count($theme->accentColors)];
    }

    /**
     * A translucent wash of an accent color, so kind fills keep their hue on
     * any canvas. Alpha-hex needs a 6-digit hex input; other color notations
     * fall back to the theme node fill.
     */
    private function tint(string $color, Theme $theme): string
    {
        if (1 === preg_match('/^#[0-9a-fA-F]{6}$/', $color)) {
            return $color.'26';
        }

        return $theme->nodeFillColor;
    }

    private function kindLabel(ArchitectureNodeKind $kind): string
    {
        return match ($kind) {
            ArchitectureNodeKind::Person => 'PERSON',
            ArchitectureNodeKind::System => 'SYSTEM',
            ArchitectureNodeKind::Container => 'CONTAINER',
            ArchitectureNodeKind::Component => 'COMPONENT',
            ArchitectureNodeKind::Database => 'DATABASE',
            ArchitectureNodeKind::Queue => 'QUEUE',
            ArchitectureNodeKind::External => 'EXTERNAL',
        };
    }
}
