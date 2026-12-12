<?php

declare(strict_types=1);

namespace Atelier\Diagram\Layout\Architecture;

use Atelier\Diagram\Architecture\ArchitectureDiagram;
use Atelier\Diagram\Architecture\ArchitectureNode;
use Atelier\Diagram\Architecture\ArchitectureNodeKind;
use Atelier\Diagram\Architecture\ArchitectureRelationship;
use Atelier\Diagram\Architecture\ArchitectureSide;
use Atelier\Diagram\Layout\Support\ArrowHeadFactory;
use Atelier\Diagram\Layout\Support\Channels;
use Atelier\Diagram\Layout\Support\ConnectionLabelArtist;
use Atelier\Diagram\Layout\Support\PathData;
use Atelier\Diagram\Layout\Support\RectBuckets;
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
use Atelier\Layout\Connection\ConnectionSegment;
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
        $groupGap = 4.0 * $su;
        $nodeGap = 5.0 * $su;
        $groupPadding = 2.0 * $su;
        $groupHeaderHeight = 3.25 * $su;
        $nodeHeight = 7.25 * $su;
        $titleBlockHeight = $this->titleArtist->blockHeight($diagram->title, $theme);
        $labelStyle = new TextStyle($theme->fontFamily, 0.72 * $theme->fontSize, FontWeight::Normal, TextAnchor::Middle, $theme->textColor);

        $nodeWidth = 17.0 * $su;
        /** @var array<string, string|null> $groupOf */
        $groupOf = [];
        foreach ($diagram->nodes as $node) {
            $labelWidth = $this->measurer->measureLine($node->label->text, $theme->fontSize, FontWeight::Bold)->width;
            $kindWidth = $this->measurer->measureLine($this->kindLabel($node->kind), 0.78 * $theme->fontSize)->width;
            $nodeWidth = max($nodeWidth, $labelWidth + 4.0 * $su, $kindWidth + 4.0 * $su);
            $groupOf[$node->id] = $node->groupId;
        }

        // One grid for every service, from the edge sides; a group frames its cells.
        $cells = self::cells($diagram, $groupOf);
        $columns = 1;
        $rows = 1;
        foreach ($cells as [$column, $row]) {
            $columns = max($columns, $column + 1);
            $rows = max($rows, $row + 1);
        }
        /** @var array<string, array{int, int, int, int}> $boxes left, top, right and bottom cell of each group */
        $boxes = [];
        foreach ($cells as $id => [$column, $row]) {
            $group = $groupOf[$id];
            if (null !== $group) {
                $box = $boxes[$group] ?? [$column, $row, $column, $row];
                $boxes[$group] = [min($box[0], $column), min($box[1], $row), max($box[2], $column), max($box[3], $row)];
            }
        }

        // A gap holds the frames that end or start in it, and the label of an edge across it.
        $columnGaps = [];
        for ($column = 0; $column < $columns - 1; ++$column) {
            $ends = \count(array_filter($boxes, static fn (array $box): bool => $box[2] === $column));
            $starts = \count(array_filter($boxes, static fn (array $box): bool => $box[0] === $column + 1));
            $columnGaps[$column] = [($ends + $starts) * $groupPadding, $ends > 0 && $starts > 0 ? $groupGap : $nodeGap];
        }
        $rowGaps = [];
        for ($row = 0; $row < $rows - 1; ++$row) {
            $ends = \count(array_filter($boxes, static fn (array $box): bool => $box[3] === $row));
            $starts = \count(array_filter($boxes, static fn (array $box): bool => $box[1] === $row + 1));
            $rowGaps[$row] = [$ends * $groupPadding + $starts * ($groupPadding + $groupHeaderHeight), $ends > 0 && $starts > 0 ? $groupGap : $nodeGap];
        }
        foreach ($diagram->relationships as $relationship) {
            if (null === $relationship->label) {
                continue;
            }
            [$fromColumn, $fromRow] = $cells[$relationship->from];
            [$toColumn, $toRow] = $cells[$relationship->to];
            $room = $this->connectionLabels->room($relationship->label->text, $theme, $labelStyle);
            if ($fromRow === $toRow && 1 === abs($fromColumn - $toColumn)) {
                $gap = min($fromColumn, $toColumn);
                $columnGaps[$gap][1] = max($columnGaps[$gap][1], $room->width + 2.5 * $su);
            } elseif ($fromColumn === $toColumn && 1 === abs($fromRow - $toRow)) {
                $gap = min($fromRow, $toRow);
                $rowGaps[$gap][1] = max($rowGaps[$gap][1], $room->height + 2.5 * $su);
            }
        }
        $columnX = [0.0];
        for ($column = 1; $column < $columns; ++$column) {
            $columnX[$column] = $columnX[$column - 1] + $nodeWidth + array_sum($columnGaps[$column - 1]);
        }
        $rowY = [0.0];
        for ($row = 1; $row < $rows; ++$row) {
            $rowY[$row] = $rowY[$row - 1] + $nodeHeight + array_sum($rowGaps[$row - 1]);
        }

        /** @var array<string, Rect> $nodeFrames */
        $nodeFrames = [];
        foreach ($cells as $id => [$column, $row]) {
            $nodeFrames[$id] = new Rect($columnX[$column], $rowY[$row], $nodeWidth, $nodeHeight);
        }
        /** @var array<string, Rect> $groupFrames */
        $groupFrames = [];
        $headers = [];
        foreach ($diagram->groups as $group) {
            if (isset($boxes[$group->id])) {
                [$left, $top, $right, $bottom] = $boxes[$group->id];
                $x = $columnX[$left] - $groupPadding;
                $y = $rowY[$top] - $groupPadding - $groupHeaderHeight;
                $groupFrames[$group->id] = new Rect($x, $y, $columnX[$right] + $nodeWidth + $groupPadding - $x, $rowY[$bottom] + $nodeHeight + $groupPadding - $y);
                $headers[$group->id] = new Rect($x, $y, $groupFrames[$group->id]->width, $groupHeaderHeight);
            }
        }
        $sides = array_map(self::sidesOf(...), $diagram->relationships);
        $connections = $this->connections($diagram, $sides, $nodeFrames, $headers, $groupFrames, $nodeGap, $su);

        // Edges bending round the outer services may pass the grid's edge: everything moves over. Labels
        // keep off the services, the headers, the frames' outlines and each other; one that lands left of
        // or above the rest moves everything over again.
        $extra = [];
        do {
            [$left, $top] = self::extent([...$nodeFrames, ...$groupFrames, ...$extra], $connections);
            $dx = $margin - $left;
            $dy = $margin + $titleBlockHeight - $top;
            $move = static fn (Rect $rect): Rect => new Rect($rect->x + $dx, $rect->y + $dy, $rect->width, $rect->height);
            $movedConnections = array_map(static fn (array $connection): array => [...$connection, 'connection' => self::moved($connection['connection'], $dx, $dy)], $connections);
            $labels = $this->labels($movedConnections, self::avoided($diagram, array_map($move, $nodeFrames), array_map($move, $groupFrames), array_map($move, $headers)), $theme, $labelStyle);
            $frames = array_column($labels, 'frame');
            $back = static fn (Rect $rect): Rect => new Rect($rect->x - $dx, $rect->y - $dy, $rect->width, $rect->height);
            [$labelLeft, $labelTop] = self::extent([...array_map($back, $frames), new Rect($left, $top, 0.0, 0.0)], []);
            $again = [] === $extra && ($labelLeft < $left - 0.01 || $labelTop < $top - 0.01);
            $extra = array_map($back, $frames);
        } while ($again);
        $nodeFrames = array_map($move, $nodeFrames);
        $groupFrames = array_map($move, $groupFrames);
        $headers = array_map($move, $headers);
        $connections = $movedConnections;
        [, , $right, $bottom] = self::extent([...$nodeFrames, ...$groupFrames, ...$frames], $connections);
        $width = max($right + $margin, null === $diagram->title ? 0.0 : $this->titleArtist->measure($diagram->title, $theme)->width + 2.0 * $margin);
        $height = $bottom + $margin;

        /** @var list<NodeInterface> $nodes */
        $nodes = [];
        if (null !== $diagram->title) {
            $nodes[] = $this->titleArtist->node($diagram->title, $theme, $width / 2.0, $margin);
        }
        foreach ($diagram->groups as $group) {
            if (isset($groupFrames[$group->id])) {
                $nodes = [...$nodes, ...$this->groupNodes($groupFrames[$group->id], $group->label->text, $theme)];
            }
        }

        /** @var list<NodeInterface> $relationshipLabelNodes */
        $relationshipLabelNodes = [];
        $style = ShapeStyle::stroked($theme->edgeColor, $theme->strokeWidth);
        foreach ($connections as $index => ['relationship' => $relationship, 'connection' => $connection]) {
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
            $relationshipLabelNodes = [...$relationshipLabelNodes, ...$labels[$index]['nodes'] ?? []];
        }
        foreach ($diagram->nodes as $node) {
            $nodes = [...$nodes, ...$this->nodeNodes($node, $nodeFrames[$node->id], $theme)];
        }

        return new Scene($width, $height, $theme->backgroundColor, [...$nodes, ...$relationshipLabelNodes], title: $diagram->title?->text);
    }

    /**
     * What a label keeps off: the services, the group headers and a strip
     * along each frame's sides and bottom.
     *
     * @param array<string, Rect> $nodeFrames
     * @param array<string, Rect> $groupFrames
     * @param array<string, Rect> $headers
     *
     * @return array<string, Rect>
     */
    private static function avoided(ArchitectureDiagram $diagram, array $nodeFrames, array $groupFrames, array $headers): array
    {
        $avoid = $nodeFrames;
        foreach ($diagram->groups as $group) {
            if (isset($groupFrames[$group->id])) {
                $frame = $groupFrames[$group->id];
                $avoid['group.'.$group->id.'.header'] = $headers[$group->id];
                $avoid['group.'.$group->id.'.left'] = new Rect($frame->x - 1.0, $frame->y, 2.0, $frame->height);
                $avoid['group.'.$group->id.'.right'] = new Rect($frame->right() - 1.0, $frame->y, 2.0, $frame->height);
                $avoid['group.'.$group->id.'.bottom'] = new Rect($frame->x, $frame->bottom() - 1.0, $frame->width, 2.0);
            }
        }

        return $avoid;
    }

    /**
     * The label of each labelled edge, by the edge's index, each keeping
     * off $avoid, the other edges and the labels before it.
     *
     * @param list<array{relationship: ArchitectureRelationship, connection: OrthogonalConnection}> $connections
     * @param array<string, Rect>                                                                   $avoid
     *
     * @return array<int, array{frame: Rect, nodes: list<NodeInterface>}>
     */
    private function labels(array $connections, array $avoid, Theme $theme, TextStyle $style): array
    {
        $lines = [];
        foreach ($connections as $index => ['connection' => $connection]) {
            foreach ($connection->segments as $number => $segment) {
                $lines[$index]['edge.'.$index.'.'.$number] = new Rect(
                    min($segment->start->x, $segment->end->x) - 1.0,
                    min($segment->start->y, $segment->end->y) - 1.0,
                    abs($segment->end->x - $segment->start->x) + 2.0,
                    abs($segment->end->y - $segment->start->y) + 2.0,
                );
            }
        }
        // Only what stands within a label's reach of its edge can be in its way.
        $su = $theme->spacingUnit;
        $buckets = RectBuckets::of(array_merge($avoid, ...$lines), 20.0 * $su);
        $labels = [];
        $placed = [];
        foreach ($connections as $index => ['relationship' => $relationship, 'connection' => $connection]) {
            if (null === $relationship->label) {
                continue;
            }
            $room = $this->connectionLabels->room($relationship->label->text, $theme, $style);
            $xs = array_map(static fn (Point $point): float => $point->x, $connection->points);
            $ys = array_map(static fn (Point $point): float => $point->y, $connection->points);
            $reach = max($room->width, $room->height) + 2.0 * $su;
            $box = new Rect(min($xs) - $reach, min($ys) - $reach, max($xs) - min($xs) + 2.0 * $reach, max($ys) - min($ys) + 2.0 * $reach);
            $near = array_filter($placed, static fn (Rect $frame): bool => $frame->x < $box->right() && $box->x < $frame->right() && $frame->y < $box->bottom() && $box->y < $frame->bottom());
            foreach ($buckets->near(new Point(min($xs), min($ys)), new Point(max($xs), max($ys)), $reach) as $key) {
                if (!isset($lines[$index][$key])) {
                    $near[(string) $key] = $buckets->rect($key);
                }
            }
            $labels[$index] = $this->label($relationship->label->text, $connection, $near, $theme, $style);
            $placed['label.'.$index] = $labels[$index]['frame'];
        }

        return $labels;
    }

    /**
     * An edge label over the longest segment of its edge where it is
     * clear of $avoid there, else over the next longest; else beside the
     * first segment it is clear beside, else on the longest anyway.
     *
     * @param array<string, Rect> $avoid
     *
     * @return array{frame: Rect, nodes: list<NodeInterface>}
     */
    private function label(string $text, OrthogonalConnection $connection, array $avoid, Theme $theme, TextStyle $style): array
    {
        $index = RectIndex::from($avoid);
        $segments = $connection->segments;
        $length = static fn (ConnectionSegment $segment): float => abs($segment->end->x - $segment->start->x) + abs($segment->end->y - $segment->start->y);
        usort($segments, static fn (ConnectionSegment $a, ConnectionSegment $b): int => $length($b) <=> $length($a));
        $beside = null;
        $blocked = null;
        foreach ($segments as $segment) {
            $alone = new OrthogonalConnection($connection->start, $connection->end, [$segment->start, $segment->end], [$segment], $connection->labelPoint, $connection->tipTangent);
            $placed = $this->connectionLabels->placed($text, $alone, $index, $theme, $style);
            $frame = $placed['frame'];
            if (!$index->isFree($frame)) {
                $blocked ??= $placed;
                continue;
            }
            $over = $segment->isHorizontal() ? $frame->y < $segment->start->y && $frame->bottom() > $segment->start->y : $frame->x < $segment->start->x && $frame->right() > $segment->start->x;
            if ($over) {
                return $placed;
            }
            $beside ??= $placed;
        }

        return $beside ?? $blocked ?? $this->connectionLabels->placed($text, $connection, $index, $theme, $style);
    }

    /**
     * The sides an edge leaves and enters by: those written, else the
     * right side of its source and the left one of its target, as
     * toMermaid() writes them. Placement and drawing read them alike.
     *
     * @return array{ArchitectureSide, ArchitectureSide}
     */
    private static function sidesOf(ArchitectureRelationship $relationship): array
    {
        return [$relationship->fromSide ?? ArchitectureSide::Right, $relationship->toSide ?? ArchitectureSide::Left];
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
        [$from, $to] = self::sidesOf($relationship);
        [$fx, $fy] = $from->direction();
        [$tx, $ty] = $to->direction();
        $offset = [$fx - $tx <=> 0, $fy - $ty <=> 0];

        return [0, 0] === $offset ? [0, 1] : $offset;
    }

    /**
     * A grid cell for every service, as Mermaid's spatial map has it: from
     * the first service, each edge puts the service at its other end in
     * the cell its sides point to, a service keeping one neighbour per
     * pair of sides, the edge written last. A cell taken, or one that
     * would put a service inside another group's frame or let two frames
     * overlap, gives way to the nearest one that does neither. An edge
     * without sides counts as `R` to `L`, as toMermaid() writes it. A
     * service no edge reaches goes next to a service of its group, else
     * into the middle of what is placed, so loose services pack into a
     * near-square block.
     *
     * @param array<string, string|null> $groupOf
     *
     * @return array<string, array{int, int}>
     */
    private static function cells(ArchitectureDiagram $diagram, array $groupOf): array
    {
        $neighbours = [];
        $links = [];
        $near = [];
        foreach ($diagram->relationships as $relationship) {
            [$dx, $dy] = self::offset($relationship);
            [$fromSide, $toSide] = self::sidesOf($relationship);
            [$from, $to] = [$fromSide->value, $toSide->value];
            $neighbours[$relationship->from][$from.$to] = [$relationship->to, $dx, $dy];
            $neighbours[$relationship->to][$to.$from] = [$relationship->from, -$dx, -$dy];
            $links[$relationship->to][] = [$relationship->from, $dx, $dy];
            $links[$relationship->from][] = [$relationship->to, -$dx, -$dy];
        }
        foreach ($diagram->nodes as $node) {
            foreach ($diagram->nodes as $other) {
                if (null !== $node->groupId && $other->groupId === $node->groupId && $other->id !== $node->id) {
                    $near[$node->id][] = $other->id;
                }
            }
        }

        $grid = new ArchitectureGrid($groupOf);
        $queue = [];
        while ($grid->count() < \count($diagram->nodes)) {
            if ([] !== $queue) {
                $id = array_shift($queue);
                foreach ($neighbours[$id] ?? [] as [$other, $dx, $dy]) {
                    if (!$grid->has($other)) {
                        [$x, $y] = $grid->cell($id);
                        $grid->take($other, $x + $dx, $y + $dy);
                        $queue[] = $other;
                    }
                }
                continue;
            }
            // The services an edge another kept from placing still points at go next, all of them.
            foreach ($diagram->nodes as $node) {
                foreach ($grid->has($node->id) ? [] : $links[$node->id] ?? [] as [$other, $dx, $dy]) {
                    if ($grid->has($other)) {
                        [$x, $y] = $grid->cell($other);
                        $grid->take($node->id, $x + $dx, $y + $dy);
                        $queue[] = $node->id;
                        break;
                    }
                }
            }
            if ([] !== $queue) {
                continue;
            }
            // Else the first service left, by one of its group, or in the middle.
            foreach ($diagram->nodes as $node) {
                if (!$grid->has($node->id)) {
                    $target = $grid->middle();
                    foreach ($near[$node->id] ?? [] as $other) {
                        if ($grid->has($other)) {
                            $target = $grid->cell($other);
                            break;
                        }
                    }
                    $grid->take($node->id, ...$target);
                    $queue[] = $node->id;
                    break;
                }
            }
        }

        return $grid->cells();
    }

    /**
     * Each edge from its side to its side, straight when they line up,
     * otherwise the shortest path round the services, off the edges drawn
     * before. Candidates are tried shortest first, none longer than the
     * best found, and a bucket index says which services are near.
     *
     * @param list<array{ArchitectureSide, ArchitectureSide}> $sides
     * @param array<string, Rect>                             $frames
     * @param array<string, Rect>                             $headers
     * @param array<string, Rect>                             $groups
     *
     * @return list<array{relationship: ArchitectureRelationship, connection: OrthogonalConnection}>
     */
    private function connections(ArchitectureDiagram $diagram, array $sides, array $frames, array $headers, array $groups, float $gap, float $su): array
    {
        // Several edges on one side of a service share it out, in the order their other ends stand.
        $ends = [];
        $order = [];
        foreach ($diagram->relationships as $index => $relationship) {
            [$fromSide, $toSide] = $sides[$index];
            $ends[$relationship->from.'|'.$fromSide->value][] = $index.'from';
            $ends[$relationship->to.'|'.$toSide->value][] = $index.'to';
            $order[$index.'from'] = self::along($fromSide, $frames[$relationship->to]);
            $order[$index.'to'] = self::along($toSide, $frames[$relationship->from]);
        }
        foreach ($ends as $key => $shared) {
            usort($shared, static fn (string $a, string $b): int => $order[$a] <=> $order[$b]);
            $ends[$key] = $shared;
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
        $index = RectBuckets::of($frames, 10.0 * $su);
        $bend = $gap;

        $connections = [];
        $used = ['h' => [], 'v' => []];
        foreach ($diagram->relationships as $number => $relationship) {
            [$fromSide, $toSide] = $sides[$number];
            $start = $port($relationship->from, $fromSide, $number.'from');
            $end = $port($relationship->to, $toSide, $number.'to');
            [$fx, $fy] = $fromSide->direction();
            [$tx, $ty] = $toSide->direction();
            $out = new Point($start->x + 1.5 * $su * $fx, $start->y + 1.5 * $su * $fy);
            $in = new Point($end->x + 1.5 * $su * $tx, $end->y + 1.5 * $su * $ty);

            $skip = [$relationship->from => true, $relationship->to => true];
            $source = $frames[$relationship->from];
            $target = $frames[$relationship->to];
            $best = [$start, $out, $in, $end];
            $bestScore = \INF;
            self::tryPaths([
                [$start, $end],
                [$start, $out, new Point($in->x, $out->y), $in, $end],
                [$start, $out, new Point($out->x, $in->y), $in, $end],
            ], $best, $bestScore, $index, $skip, $source, $target, $used, $headers, $bend, $su);
            // A path through a gap bends twice more than these: it is worth trying only when they fail or cost more.
            if ($bestScore > abs($end->x - $start->x) + abs($end->y - $start->y) + 2.0 * $bend) {
                $candidates = [];
                foreach (Channels::between($xs, $out->x, $in->x) as $x) {
                    $candidates[] = [$start, $out, new Point($x, $out->y), new Point($x, $in->y), $in, $end];
                }
                foreach (Channels::between($ys, $out->y, $in->y) as $y) {
                    $candidates[] = [$start, $out, new Point($out->x, $y), new Point($in->x, $y), $in, $end];
                }
                self::tryPaths($candidates, $best, $bestScore, $index, $skip, $source, $target, $used, $headers, $bend, $su);
            }
            $best = self::simplified($best);
            for ($i = 1; $i < \count($best); ++$i) {
                [$a, $b] = [$best[$i - 1], $best[$i]];
                if (abs($a->y - $b->y) < 0.01) {
                    $used['h'][(int) round($a->y)][] = [min($a->x, $b->x), max($a->x, $b->x), $a->y];
                } elseif (abs($a->x - $b->x) < 0.01) {
                    $used['v'][(int) round($a->x)][] = [min($a->y, $b->y), max($a->y, $b->y), $a->x];
                }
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
     * Tries $candidates shortest first, none longer than the best found,
     * and keeps the cheapest that is square, clear of the other services
     * and out of its own ends but where it leaves and enters them.
     *
     * @param list<non-empty-list<Point>>                                                                             $candidates
     * @param non-empty-list<Point>                                                                                   $best
     * @param array<string, true>                                                                                     $skip
     * @param array{h: array<int, list<array{float, float, float}>>, v: array<int, list<array{float, float, float}>>} $used
     * @param array<string, Rect>                                                                                     $headers
     */
    private static function tryPaths(array $candidates, array &$best, float &$bestScore, RectBuckets $index, array $skip, Rect $source, Rect $target, array $used, array $headers, float $bend, float $su): void
    {
        $candidates = array_map(self::simplified(...), $candidates);
        $costs = array_map(static fn (array $points): float => self::length($points) + (\count($points) - 2) * $bend, $candidates);
        asort($costs);
        foreach ($costs as $candidate => $score) {
            if ($score >= $bestScore - 0.01) {
                break;
            }
            $points = $candidates[$candidate];
            if (!self::axisAligned($points) || !self::clear($points, $index, $skip, 0.25 * $su) || !self::keepsOut($points, $source, $target)) {
                continue;
            }
            $score += self::overlaps($points, $used) * 4.0 * $bend
                + \count(array_filter($headers, static fn (Rect $header): bool => !self::crossesNone($points, [$header]))) * 2.0 * $bend;
            if ($score < $bestScore - 0.01) {
                $best = $points;
                $bestScore = $score;
            }
        }
    }

    /**
     * Where $other stands along a side: its centre's x for the top and
     * bottom sides, its y for the left and right ones.
     */
    private static function along(ArchitectureSide $side, Rect $other): float
    {
        return $side->isHorizontal() ? $other->y + $other->height / 2.0 : $other->x + $other->width / 2.0;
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
        return self::crossesNone($points, [self::shrunk($source), self::shrunk($target)]);
    }

    private static function shrunk(Rect $rect): Rect
    {
        return new Rect($rect->x + 0.5, $rect->y + 0.5, max(0.0, $rect->width - 1.0), max(0.0, $rect->height - 1.0));
    }

    /**
     * Whether the path keeps $clearance off every service but those of $skip.
     *
     * @param list<Point>         $points
     * @param array<string, true> $skip
     */
    private static function clear(array $points, RectBuckets $frames, array $skip, float $clearance): bool
    {
        for ($i = 1; $i < \count($points); ++$i) {
            foreach ($frames->near($points[$i - 1], $points[$i], $clearance) as $id) {
                if (!isset($skip[$id]) && !self::crossesNone([$points[$i - 1], $points[$i]], [$frames->rect($id)], $clearance)) {
                    return false;
                }
            }
        }

        return true;
    }

    /**
     * Whether no segment of the path enters any of $rects grown by $clearance.
     *
     * @param list<Point> $points
     * @param list<Rect>  $rects
     */
    private static function crossesNone(array $points, array $rects, float $clearance = 0.0): bool
    {
        for ($i = 1; $i < \count($points); ++$i) {
            [$a, $b] = [$points[$i - 1], $points[$i]];
            foreach ($rects as $rect) {
                if (min($a->x, $b->x) < $rect->x + $rect->width + $clearance && max($a->x, $b->x) > $rect->x - $clearance
                    && min($a->y, $b->y) < $rect->y + $rect->height + $clearance && max($a->y, $b->y) > $rect->y - $clearance) {
                    return false;
                }
            }
        }

        return true;
    }

    /**
     * How many segments of $points run along a segment of $used, which
     * keeps the horizontal ones by their rounded y, the vertical ones by
     * their rounded x.
     *
     * @param list<Point>                                                                                             $points
     * @param array{h: array<int, list<array{float, float, float}>>, v: array<int, list<array{float, float, float}>>} $used
     */
    private static function overlaps(array $points, array $used): int
    {
        $count = 0;
        for ($i = 1; $i < \count($points); ++$i) {
            [$a, $b] = [$points[$i - 1], $points[$i]];
            [$kind, $at, $low, $high] = abs($a->y - $b->y) < 0.5 ? ['h', $a->y, min($a->x, $b->x), max($a->x, $b->x)] : ['v', $a->x, min($a->y, $b->y), max($a->y, $b->y)];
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
     * @param array<int|string, Rect>                                                               $frames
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
