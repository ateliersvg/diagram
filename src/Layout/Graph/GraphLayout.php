<?php

declare(strict_types=1);

namespace Atelier\Diagram\Layout\Graph;

use Atelier\Diagram\Layout\Support\LayeredGraph;
use Atelier\Layout\Connection\OrthogonalConnection;
use Atelier\Layout\Connection\Port;
use Atelier\Layout\Geometry\Bounds;
use Atelier\Layout\Geometry\Insets;
use Atelier\Layout\Geometry\Point;
use Atelier\Layout\Geometry\Rect;
use Atelier\Layout\Geometry\Size;

/**
 * Lays a graph out in ranks along its flow, for every diagram drawn as
 * boxes joined by edges.
 *
 * Ranks come from LayeredGraph unless the diagram sets them, clusters keep
 * their members together, RankPlacement places each rank across the flow
 * and GraphRouter routes the edges. Gaps between ranks grow until the bends
 * and labels in them fit, and clusters until the edges inside them do.
 *
 * @internal
 */
final readonly class GraphLayout
{
    /** Placement passes at most; a pass that changes nothing ends the loop. */
    public const int MAX_PASSES = 8;

    /** Room before and after a cluster's title, in spacing units. */
    private const float TITLE_BEFORE = 1.0;
    private const float TITLE_AFTER = 1.5;

    public function __construct(
        private GraphRouter $router = new GraphRouter(),
    ) {
    }

    /**
     * @param float $top       where the drawing starts, below the margin and any title
     * @param float $minWidth  narrowest canvas
     * @param float $minHeight shortest canvas
     */
    public function arrange(Graph $graph, float $su, float $margin, float $top, float $minWidth = 0.0, float $minHeight = 0.0): GraphArrangement
    {
        $clusters = $graph->clusters ?? GraphClusters::of(array_map(strval(...), array_keys($graph->sizes)), []);
        $parts = self::components($graph, $clusters);
        if (\count($parts) > 1) {
            return $this->packed($graph, $clusters, $parts, $su, $margin, $top, $minWidth, $minHeight);
        }

        return $this->single($graph, $clusters, $su, $margin, $top, $minWidth, $minHeight);
    }

    /**
     * The parts of a graph that no edge joins, each node in source order; a
     * cluster keeps its nodes in one part.
     *
     * @return list<list<string>>
     */
    private static function components(Graph $graph, GraphClusters $clusters): array
    {
        $ids = array_map(strval(...), array_keys($graph->sizes));
        $root = array_combine($ids, $ids);
        $find = static function (string $id) use (&$root): string {
            while ($root[$id] !== $id) {
                $id = $root[$id] = $root[$root[$id]];
            }

            return $id;
        };
        $joins = [...$graph->edges, ...$graph->attached];
        foreach ($clusters->members as $members) {
            foreach ($members as $member) {
                $joins[] = [$members[0], $member];
            }
        }
        foreach ($joins as [$from, $to]) {
            $root[$find($from)] = $find($to);
        }
        $parts = [];
        foreach ($ids as $id) {
            $parts[$find($id)][] = $id;
        }

        return array_values($parts);
    }

    /**
     * Each part laid out on its own, then the parts in rows, as Mermaid
     * lays out C4 shapes: left to right in source order, a new row when the
     * next would pass the widest part, or four median nodes.
     *
     * @param list<list<string>> $parts
     */
    private function packed(Graph $graph, GraphClusters $clusters, array $parts, float $su, float $margin, float $top, float $minWidth, float $minHeight): GraphArrangement
    {
        $arranged = [];
        $edgesOf = [];
        foreach ($parts as $part) {
            $in = array_flip($part);
            $edges = [];
            $labels = [];
            $indexes = [];
            foreach ($graph->edges as $index => [$from, $to]) {
                if (isset($in[$from])) {
                    $indexes[] = $index;
                    if (isset($graph->labels[$index])) {
                        $labels[\count($edges)] = $graph->labels[$index];
                    }
                    $edges[] = [$from, $to];
                }
            }
            $layers = null === $graph->layers ? null : array_values(array_filter(array_map(static fn (array $layer): array => array_values(array_filter($layer, static fn (string $id): bool => isset($in[$id]))), $graph->layers)));
            $subClusters = $clusters->only($part);
            $clusterEnds = [];
            foreach ($indexes as $local => $index) {
                if (isset($graph->clusterEnds[$index])) {
                    $clusterEnds[$local] = $graph->clusterEnds[$index];
                }
            }
            $sub = new Graph(array_intersect_key($graph->sizes, $in), $edges, $graph->direction, $labels, $subClusters, array_intersect_key($graph->titles, $subClusters->labels), $layers, $graph->nodeGap, $graph->rankGap, $graph->portPitch, $graph->stub, array_values(array_filter($graph->attached, static fn (array $pair): bool => isset($in[$pair[0]]))), $clusterEnds);
            $arranged[] = $this->single($sub, $subClusters, $su, 0.0, 0.0, 0.0, 0.0);
            $edgesOf[] = $indexes;
        }

        $widths = array_map(static fn (Size $size): float => $size->width, array_values($graph->sizes));
        sort($widths);
        $median = $widths[intdiv(\count($widths), 2)];
        $gap = $graph->nodeGap;
        $target = max([4.0 * $median + 3.0 * $gap, ...array_map(static fn (GraphArrangement $part): float => $part->width, $arranged)]);
        $offsets = [];
        [$x, $y, $rowHeight, $width] = [0.0, 0.0, 0.0, 0.0];
        foreach ($arranged as $index => $part) {
            if ($x > 0.0 && $x + $part->width > $target) {
                [$x, $y, $rowHeight] = [0.0, $y + $rowHeight + $graph->rankGap, 0.0];
            }
            $offsets[$index] = [$x, $y];
            $width = max($width, $x + $part->width);
            $rowHeight = max($rowHeight, $part->height);
            $x += $part->width + $gap;
        }
        $height = $y + $rowHeight;

        $canvasWidth = max($minWidth, $width + 2.0 * $margin);
        $canvasHeight = max($minHeight, $top + $height + $margin);
        $origin = [self::snapped(($canvasWidth - $width) / 2.0), self::snapped($top + ($canvasHeight - $top - $margin - $height) / 2.0)];
        $frames = $connections = $clusterFrames = $titles = [];
        $passes = 1;
        foreach ($arranged as $index => $part) {
            [$dx, $dy] = [$origin[0] + self::snapped($offsets[$index][0]), $origin[1] + self::snapped($offsets[$index][1])];
            foreach ($part->frames as $id => $frame) {
                $frames[$id] = new Rect($frame->x + $dx, $frame->y + $dy, $frame->width, $frame->height);
            }
            foreach ($part->connections as $local => $connection) {
                $connections[$edgesOf[$index][$local]] = self::moved($connection, $dx, $dy);
            }
            foreach ($part->clusters as $id => $frame) {
                $clusterFrames[$id] = new Rect($frame->x + $dx, $frame->y + $dy, $frame->width, $frame->height);
            }
            foreach ($part->clusterTitles as $id => $frame) {
                $titles[$id] = new Rect($frame->x + $dx, $frame->y + $dy, $frame->width, $frame->height);
            }
            $passes = max($passes, $part->passes);
        }
        ksort($connections);
        $placed = [];
        foreach (array_keys($graph->sizes) as $id) {
            $placed[$id] = $frames[$id];
        }
        $outermostFirst = array_reverse($clusters->deepestFirst());

        return new GraphArrangement(
            $canvasWidth,
            $canvasHeight,
            $placed,
            array_values($connections),
            array_combine($outermostFirst, array_map(static fn (string $id): Rect => $clusterFrames[$id], $outermostFirst)),
            array_combine($outermostFirst, array_map(static fn (string $id): Rect => $titles[$id], $outermostFirst)),
            $passes,
        );
    }

    private static function moved(OrthogonalConnection $connection, float $dx, float $dy): OrthogonalConnection
    {
        $points = array_map(static fn (Point $point): Point => new Point($point->x + $dx, $point->y + $dy), $connection->points);

        return new OrthogonalConnection(
            new Port(new Point($connection->start->point->x + $dx, $connection->start->point->y + $dy), $connection->start->side),
            new Port(new Point($connection->end->point->x + $dx, $connection->end->point->y + $dy), $connection->end->side),
            $points,
            OrthogonalConnection::segmentsForPoints($points),
            new Point($connection->labelPoint->x + $dx, $connection->labelPoint->y + $dy),
            $connection->tipTangent,
        );
    }

    /**
     * One connected graph: ranks, placement and routing until they settle.
     */
    private function single(Graph $graph, GraphClusters $clusters, float $su, float $margin, float $top, float $minWidth, float $minHeight): GraphArrangement
    {
        $padding = 1.5 * $su;
        $leftToRight = $graph->direction->isHorizontal();
        $labelReach = [];
        foreach ($graph->labels as $index => $room) {
            $labelReach[$index] = $leftToRight ? [$room->width, $room->height] : [$room->height, $room->width];
        }

        $ranked = $this->ranked($graph, $clusters);
        $rankOf = [];
        foreach ($ranked as $rank => $ids) {
            foreach ($ids as $id) {
                $rankOf[$id] = $rank;
            }
        }
        $edgeEnds = $graph->edges;
        $across = [];
        $along = [];
        foreach ($graph->sizes as $id => $size) {
            $across[$id] = $leftToRight ? $size->height : $size->width;
            $along[$id] = $leftToRight ? $size->width : $size->height;
        }
        $nodeGap = $graph->nodeGap;
        // Self-loops take room beside their node.
        $trails = GraphRouter::trails($edgeEnds, $labelReach, $su, $graph->portPitch);
        // A node attached to one of another rank keeps to it.
        $leaders = [];
        foreach ($graph->attached as [$one, $other]) {
            if ($rankOf[$one] !== $rankOf[$other]) {
                $leaders[$one] = $other;
            }
        }
        $groups = array_filter(array_map(static fn (array $path): ?string => [] === $path ? null : $path[\count($path) - 1], $clusters->paths), static fn (?string $group): bool => null !== $group);
        $centres = RankPlacement::centres($ranked, $across, $edgeEnds, $nodeGap, $trails, $leaders, $graph->clusterEnds, $groups);
        $thickness = [];
        foreach ($ranked as $rank => $ids) {
            $thickness[$rank] = max([0.0, ...array_map(static fn (string $id): float => $along[$id], $ids)]);
        }
        $gaps = array_fill(0, \count($ranked) - 1, $graph->rankGap);
        // A node attached to one of the next rank stays near it: their gap
        // starts at half the others.
        foreach ($leaders as $one => $other) {
            if (1 === abs($rankOf[$one] - $rankOf[$other])) {
                $gaps[min($rankOf[$one], $rankOf[$other])] = $graph->rankGap / 2.0;
            }
        }

        // Each cluster keeps its title above its contents and a padding on
        // the other sides, [left, top, right, bottom], and is at least wide
        // enough for its title. Edges between its own nodes stay inside it,
        // which can take more room: that comes back from routing.
        $insets = [];
        foreach ($clusters->labels as $id => $label) {
            $insets[$id] = [$padding, ($graph->titles[$id] ?? new Size(0.0, 0.0))->height + 1.5 * $su, $padding, $padding];
        }
        $extra = array_map(static fn (): array => [0.0, 0.0, 0.0, 0.0], $insets);
        // On the right of each cluster, the room its title needs past its
        // contents: placement keeps it free, so the frame can widen into it.
        $titleRoom = array_map(static fn (): float => 0.0, $insets);
        $clusterRanks = $clusters->ranks($rankOf);
        $members = array_map(static fn (array $ids): array => array_fill_keys($ids, true), $clusters->members);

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
            $placed = $clusters->separated($ranked, $centres, $across, $roomAcross, $nodeGap, $trails);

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
                    $size = $graph->sizes[$id];
                    $main = self::snapped($start + ($thickness[$rank] - $along[$id]) / 2.0);
                    $cross = self::snapped($crossOrigin + $placed[$id] - $across[$id] / 2.0);
                    $frames[$id] = $leftToRight
                        ? new Rect($main, $cross, $size->width, $size->height)
                        : new Rect($cross, $main, $size->width, $size->height);
                }
                $start += $thickness[$rank] + $after[$rank] + ($gaps[$rank] ?? 0.0) + ($before[$rank + 1] ?? 0.0);
            }

            $obstacles = [];
            foreach ($clusters->spans($placed, $across, $roomAcross, $trails) as $id => [$low, $high]) {
                $obstacles[] = [$crossOrigin + $low, $crossOrigin + $high, $clusterRanks[$id][0], $clusterRanks[$id][1], $members[$id]];
            }
            $routed = $this->router->route($edgeEnds, $frames, $rankOf, $rankSpans, $graph->direction, $su, $labelReach, $obstacles, $graph->portPitch, $graph->stub, $graph->attached);
            $connections = $routed['connections'];

            $settled = true;
            foreach ($routed['gaps'] as $gap => $room) {
                if ($room > $gaps[$gap] + 0.01) {
                    $gaps[$gap] = $room;
                    $settled = false;
                }
            }

            [$clusterFrames, $needed, $titles, $titleNeeds] = self::clusterFrames($clusters, $frames, $connections, $edgeEnds, $graph->labels, $insets, $extra, $graph->titles, $su);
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
            $reach = [];
            foreach ($trails as $id => $trail) {
                $frame = $frames[$id];
                $reach[] = $leftToRight ? new Rect($frame->x, $frame->y, $frame->width, $frame->height + $trail) : new Rect($frame->x, $frame->y, $frame->width + $trail, $frame->height);
            }
            // A label over the middle of its edge stays on the drawing.
            foreach ($graph->labels as $index => $room) {
                $middle = $connections[$index]->segmentAt(intdiv(\count($connections[$index]->segments), 2));
                $reach[] = new Rect(($middle->start->x + $middle->end->x - $room->width) / 2.0, ($middle->start->y + $middle->end->y - $room->height) / 2.0, $room->width, $room->height);
            }
            $bounds = self::extent([...array_values($frames), ...array_values($clusterFrames), ...$reach], $connections);
            $width = max($minWidth, $bounds->width + 2.0 * $margin);
            $height = max($minHeight, $top + $bounds->height + $margin);
            // A drawing smaller than the canvas sits in its middle, both ways.
            $shift = [self::snapped(($width - $bounds->width) / 2.0 - $bounds->x), self::snapped($top + ($height - $top - $margin - $bounds->height) / 2.0 - $bounds->y)];
            if (0.0 !== $shift[0] || 0.0 !== $shift[1]) {
                $origin = [$origin[0] + $shift[0], $origin[1] + $shift[1]];
                $settled = false;
            }
            if ($settled) {
                break;
            }
        }

        $outermostFirst = array_reverse($clusters->deepestFirst());
        $clusterFrames = array_combine($outermostFirst, array_map(static fn (string $id): Rect => $clusterFrames[$id], $outermostFirst));

        return new GraphArrangement($width, $height, $frames, $connections, $clusterFrames, $titles, $passes);
    }

    /**
     * Ranks follow the flow; each rank is ordered to keep edges from crossing.
     * Bottom-to-top and right-to-left flows are the same ranks in reverse.
     *
     * @return non-empty-list<list<string>>
     */
    private function ranked(Graph $graph, GraphClusters $clusters): array
    {
        $ids = array_map(strval(...), array_keys($graph->sizes));
        $layers = $graph->layers;
        if (null === $layers) {
            $index = array_flip($ids);
            $edges = [];
            foreach ($graph->edges as [$from, $to]) {
                if ($from !== $to) {
                    $edges[] = [$index[$from], $index[$to]];
                }
            }

            $layered = LayeredGraph::of(\count($ids), $edges);
            if ($graph->direction->isReversed()) {
                $layered = $layered->reversed();
            }
            $layers = array_map(static fn (array $layer): array => array_map(static fn (int $vertex): string => $ids[$vertex], $layer), array_values($layered->layers));
        }

        $ranked = [];
        foreach ($layers as $layer) {
            $ranked[] = $clusters->grouped($layer);
        }

        return [] === $ranked ? [$ids] : $clusters->ordered($ranked, $graph->edges);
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
     * @param array<string, Size>                                          $titles
     *
     * @return array{0: array<string, Rect>, 1: array<string, array{0: float, 1: float, 2: float, 3: float}>, 2: array<string, Rect>, 3: array<string, float>}
     */
    private static function clusterFrames(GraphClusters $clusters, array $frames, array $connections, array $edges, array $labels, array $insets, array $extra, array $titles, float $su): array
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
            $title = $titleFrames[$id] = self::titleFrame($frame, $titles[$id] ?? new Size(0.0, 0.0), $connections, $su);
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
    private static function titleFrame(Rect $frame, Size $metrics, array $connections, float $su): Rect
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

    private static function snapped(float $value): float
    {
        return round($value * 2.0) / 2.0;
    }
}
