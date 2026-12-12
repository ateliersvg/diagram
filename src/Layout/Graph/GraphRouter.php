<?php

declare(strict_types=1);

namespace Atelier\Diagram\Layout\Graph;

use Atelier\Diagram\Layout\Support\RankRouter;
use Atelier\Diagram\Model\Direction;
use Atelier\Layout\Connection\OrthogonalConnection;
use Atelier\Layout\Connection\Port;
use Atelier\Layout\Connection\PortSide;
use Atelier\Layout\Geometry\Point;
use Atelier\Layout\Geometry\Rect;

/**
 * Routes the edges of a layered graph along the flow.
 *
 * An edge between two ranks leaves the side of its source that faces its
 * target and enters the side of its target that faces its source: with the
 * flow from bottom to top in a top-to-bottom chart, against it for an edge
 * that goes back. It bends in the gaps between ranks, where no node lies.
 * Several bends in one gap each get their own level, ordered so that they
 * do not cross. An edge that skips ranks runs along a channel through the
 * ranks it skips, the free one nearest to the straight line, one channel
 * per edge. Several edges on one side of a node each get their own port,
 * in the order of where they head.
 *
 * Edges within one rank, and self-loops, are left to RankRouter.
 *
 * The geometry is worked out for a vertical flow; a horizontal one is
 * transposed on the way in and on the way out.
 *
 * @internal
 */
final readonly class GraphRouter
{
    /** Largest spacing between two ports on one side, in spacing units. */
    private const float PORT_PITCH = 1.5;

    /** Share of a side ports may spread over. */
    private const float PORT_SPAN = 0.6;

    /** Smallest distance between two ports on one side, in spacing units. */
    private const float PORT_MIN_PITCH = 0.5;

    /** Smallest spacing between two bend levels in a gap, in spacing units. */
    private const float LEVEL_PITCH = 1.25;

    /** Clearance between a channel and the nodes it passes, in spacing units. */
    private const float CHANNEL_MARGIN = 1.5;

    /** Spacing between two channels side by side, in spacing units. */
    private const float CHANNEL_PITCH = 1.5;

    public function __construct(
        private RankRouter $rankRouter = new RankRouter(),
    ) {
    }

    /**
     * @param list<array{0: string, 1: string}>                                       $edges     [from id, to id]
     * @param array<string, Rect>                                                     $frames    placed nodes by id
     * @param array<string, int>                                                      $rankOf    rank of each node, in the order drawn along the flow
     * @param list<array{0: float, 1: float}>                                         $rankSpans where each rank starts and ends along the flow
     * @param array<int, array{0: float, 1: float}>                                   $labels    room each label takes along the flow and across it, by edge
     * @param list<array{0: float, 1: float, 2: int, 3: int, 4: array<string, true>}> $clusters  where each cluster spans across the flow, its first and last rank, its nodes
     *
     * @return array{connections: list<OrthogonalConnection>, gaps: array<int, float>} one connection per edge;
     *                                                                                 the room the bends need in each gap
     */
    public function route(array $edges, array $frames, array $rankOf, array $rankSpans, Direction $direction, float $su, array $labels = [], array $clusters = []): array
    {
        $horizontal = $direction->isHorizontal();
        $rects = $horizontal ? array_map(self::transposed(...), $frames) : $frames;

        $between = [];
        $long = [];
        foreach ($edges as $index => [$from, $to]) {
            if ($from === $to || $rankOf[$from] === $rankOf[$to]) {
                continue;
            }
            $between[] = $index;
            if (abs($rankOf[$to] - $rankOf[$from]) > 1) {
                $long[] = $index;
            }
        }

        // Shorter skips first, so they take the channels nearest the nodes.
        usort($long, static fn (int $a, int $b): int => [abs($rankOf[$edges[$a][1]] - $rankOf[$edges[$a][0]]), $a] <=> [abs($rankOf[$edges[$b][1]] - $rankOf[$edges[$b][0]]), $b]);
        // Each rank's nodes, as spans across the flow.
        $nodeSpans = [];
        foreach ($rects as $id => $rect) {
            $nodeSpans[$rankOf[$id]][] = [$rect->x, $rect->x + $rect->width];
        }
        $free = new RankChannels(\count($rankSpans), $nodeSpans, $clusters, self::CHANNEL_PITCH * $su);
        $channelOf = [];
        foreach ($long as $index) {
            [$from, $to] = $edges[$index];
            $low = min($rankOf[$from], $rankOf[$to]) + 1;
            $high = max($rankOf[$from], $rankOf[$to]) - 1;
            // A label sits on the channel, so the channel keeps room for it.
            $half = ($labels[$index][1] ?? 0.0) / 2.0;
            $channel = $free->nearest((self::centre($rects[$from]) + self::centre($rects[$to])) / 2.0, $low, $high, max(self::CHANNEL_MARGIN * $su, $half), $half, $from, $to);
            $free->claim($channel, $low, $high, $half);
            $channelOf[$index] = $channel;
        }

        /** @var array<int, array{down: bool, channel: ?float}> $routes */
        $routes = [];
        foreach ($between as $index) {
            $routes[$index] = ['down' => $rankOf[$edges[$index][1]] > $rankOf[$edges[$index][0]], 'channel' => $channelOf[$index] ?? null];
        }

        $ports = $this->ports($edges, $routes, $rects, $su);
        [$levels, $slots, $gaps] = self::levels($edges, $routes, $ports, $rankOf, $labels, $su);

        $connections = [];
        $lanes = 0;
        foreach ($edges as $index => [$from, $to]) {
            if (!isset($routes[$index])) {
                $connections[] = $this->rankRouter->connect($from, $to, $frames, $su, $direction, $lanes);
                continue;
            }

            $down = $routes[$index]['down'];
            $source = $rects[$from];
            $target = $rects[$to];
            $crosses = [$ports[$index][0], ...(null === $routes[$index]['channel'] ? [] : [$routes[$index]['channel']]), $ports[$index][1]];
            $points = [new Point($crosses[0], $down ? $source->y + $source->height : $source->y)];
            $cross = $crosses[0];
            foreach (self::gapsCrossed($rankOf[$from], $rankOf[$to], \count($crosses) - 1) as $leg => $gap) {
                if (isset($levels[$index][$leg])) {
                    // Levels share what the gap leaves around their slots evenly.
                    $level = $levels[$index][$leg];
                    $start = $rankSpans[$gap][1];
                    $free = $rankSpans[$gap + 1][0] - $start - array_sum($slots[$gap]);
                    $main = $start + ($level + 1) * $free / (\count($slots[$gap]) + 1) + array_sum(\array_slice($slots[$gap], 0, $level)) + $slots[$gap][$level] / 2.0;
                    if (abs($crosses[$leg + 1] - $cross) < 0.01) {
                        // A straight edge: the stretch across its label's level carries the label.
                        $points[] = new Point($cross, $main - ($down ? 1.0 : -1.0) * $slots[$gap][$level] / 2.0);
                        $points[] = new Point($cross, $main + ($down ? 1.0 : -1.0) * $slots[$gap][$level] / 2.0);
                    } else {
                        $points[] = new Point($cross, $main);
                        $points[] = new Point($crosses[$leg + 1], $main);
                        $cross = $crosses[$leg + 1];
                    }
                }
            }
            $points[] = new Point($cross, $down ? $target->y : $target->y + $target->height);

            $connections[] = self::connection($points, $down, $horizontal);
        }

        return ['connections' => $connections, 'gaps' => $gaps];
    }

    /**
     * Port of each end of each edge, across the flow. Ports on one side are
     * ordered by where their edges head and centred on the side.
     *
     * @param list<array{0: string, 1: string}>              $edges
     * @param array<int, array{down: bool, channel: ?float}> $routes
     * @param array<string, Rect>                            $rects
     *
     * @return array<int, array{0: float, 1: float}> [start, end] by edge
     */
    private function ports(array $edges, array $routes, array $rects, float $su): array
    {
        /** @var array<string, list<array{0: float, 1: int, 2: int}>> $sides side key => [heading, edge, end] */
        $sides = [];
        $owner = [];
        foreach ($routes as $index => $route) {
            [$from, $to] = $edges[$index];
            $out = ($route['down'] ? 'after|' : 'before|').$from;
            $in = ($route['down'] ? 'before|' : 'after|').$to;
            $owner[$out] = $from;
            $owner[$in] = $to;
            $sides[$out][] = [$route['channel'] ?? self::centre($rects[$to]), $index, 0];
            $sides[$in][] = [$route['channel'] ?? self::centre($rects[$from]), $index, 1];
        }

        $ports = [];
        $alone = [];
        foreach ($sides as $key => $members) {
            $rect = $rects[$owner[$key]];
            $count = \count($members);
            if (1 === $count) {
                $alone[$members[0][1]][$members[0][2]] = $rect;
                continue;
            }
            sort($members);
            // Past what the side holds at the smallest pitch, neighbours
            // share a port as a bundle: ends leaving the node, or ends
            // reaching it, never both.
            $span = self::PORT_SPAN * $rect->width;
            $capacity = (int) floor($span / (self::PORT_MIN_PITCH * $su)) + 1;
            for ($size = (int) ceil($count / $capacity);; ++$size) {
                $bundles = [];
                foreach ($members as [, $index, $end]) {
                    $last = \count($bundles) - 1;
                    if ($last < 0 || $bundles[$last][0][1] !== $end || \count($bundles[$last]) >= $size) {
                        $bundles[] = [];
                        ++$last;
                    }
                    $bundles[$last][] = [$index, $end];
                }
                if (\count($bundles) <= $capacity || $size >= $count) {
                    break;
                }
            }
            $pitch = \count($bundles) > 1 ? min(self::PORT_PITCH * $su, $span / (\count($bundles) - 1)) : 0.0;
            foreach ($bundles as $position => $bundle) {
                foreach ($bundle as [$index, $end]) {
                    $ports[$index][$end] = self::centre($rect) + ($position - (\count($bundles) - 1) / 2.0) * $pitch;
                }
            }
        }

        // A port alone on its side lines up with what its edge heads for,
        // the channel or the port at the other end, when that lies within
        // the side: the edge then runs straight.
        foreach ($alone as $index => $ends) {
            foreach ($ends as $end => $rect) {
                $heading = $routes[$index]['channel'] ?? $ports[$index][1 - $end] ?? null;
                if (null === $heading && isset($ends[1 - $end])) {
                    $heading = (self::centre($rect) + self::centre($ends[1 - $end])) / 2.0;
                    if (!self::within($heading, $ends[1 - $end])) {
                        $heading = null;
                    }
                }
                $ports[$index][$end] = null !== $heading && self::within($heading, $rect) ? $heading : self::centre($rect);
            }
        }

        $ends = [];
        foreach (array_keys($routes) as $index) {
            $ends[$index] = [$ports[$index][0], $ports[$index][1]];
        }

        return $ends;
    }

    /**
     * Level of every bend in its gap. A bend heading left sits above the
     * bends heading left from further right, a bend heading right above
     * those from further left: that way none crosses another. Bends going
     * either way share levels when their spans stay apart. A level holding
     * the label of an edge gets the room the label takes; so does the middle
     * of a gap a straight labelled edge crosses.
     *
     * @param list<array{0: string, 1: string}>              $edges
     * @param array<int, array{down: bool, channel: ?float}> $routes
     * @param array<int, array{0: float, 1: float}>          $ports
     * @param array<string, int>                             $rankOf
     * @param array<int, array{0: float, 1: float}>          $labels room each edge's label takes along the flow, then across it
     *
     * @return array{0: array<int, array<int, int>>, 1: array<int, list<float>>, 2: array<int, float>} level of each bend, [edge][leg];
     *                                                                                                 room each level of a gap holds; room each gap needs
     */
    private static function levels(array $edges, array $routes, array $ports, array $rankOf, array $labels, float $su): array
    {
        /** @var array<int, list<array{0: float, 1: float, 2: int, 3: int}>> $bends gap => [upper, lower, edge, leg] */
        $bends = [];
        $bendCount = [];
        $straight = [];
        $gaps = [];
        foreach ($routes as $index => $route) {
            [$from, $to] = $edges[$index];
            $crosses = [$ports[$index][0], ...(null === $route['channel'] ? [] : [$route['channel']]), $ports[$index][1]];
            $crossed = self::gapsCrossed($rankOf[$from], $rankOf[$to], \count($crosses) - 1);
            $bendCount[$index] = 0;
            foreach ($crossed as $leg => $gap) {
                [$upper, $lower] = $route['down'] ? [$crosses[$leg], $crosses[$leg + 1]] : [$crosses[$leg + 1], $crosses[$leg]];
                if (abs($upper - $lower) >= 0.01) {
                    $bends[$gap][] = [$upper, $lower, $index, $leg];
                    ++$bendCount[$index];
                }
            }
            // A straight labelled edge between neighbouring ranks keeps a
            // level of its own for its label.
            if (0 === $bendCount[$index] && 2 === \count($crosses) && isset($labels[$index])) {
                $straight[$crossed[0]][] = $index;
                $bends[$crossed[0]] ??= [];
            }
        }

        $levels = [];
        $slots = [];
        foreach ($bends as $gap => $members) {
            $left = array_values(array_filter($members, static fn (array $bend): bool => $bend[1] < $bend[0]));
            $right = array_values(array_filter($members, static fn (array $bend): bool => $bend[1] > $bend[0]));
            // Bends leaving one port (a bundle) go furthest first, so they
            // do not cross on their way out.
            usort($left, static fn (array $a, array $b): int => [$a[0], $a[1], $a[2]] <=> [$b[0], $b[1], $b[2]]);
            usort($right, static fn (array $a, array $b): int => [$b[0], $b[1], $a[2]] <=> [$a[0], $a[1], $b[2]]);

            $shared = true;
            foreach ($left as $position => $bend) {
                if (isset($right[$position]) && min($bend[0], $right[$position][1]) + $su > max($bend[1], $right[$position][0])) {
                    $shared = false;
                }
            }

            $count = ($shared ? max(\count($left), \count($right)) : \count($left) + \count($right)) + (isset($straight[$gap]) ? 1 : 0);
            $slots[$gap] = array_fill(0, $count, 0.0);
            foreach ($straight[$gap] ?? [] as $index) {
                $levels[$index][0] = $count - 1;
                $slots[$gap][$count - 1] = max($slots[$gap][$count - 1], $labels[$index][0]);
            }
            foreach ([...$left, ...$right] as $position => $bend) {
                $level = $position < \count($left) ? $position : $position - \count($left) + ($shared ? 0 : \count($left));
                $levels[$bend[2]][$bend[3]] = $level;
                // The label of an edge with a single bend sits on that bend.
                if (1 === $bendCount[$bend[2]] && isset($labels[$bend[2]])) {
                    $slots[$gap][$level] = max($slots[$gap][$level], $labels[$bend[2]][0]);
                }
            }
            $slots[$gap] = array_values($slots[$gap]);
            $gaps[$gap] = max($gaps[$gap] ?? 0.0, array_sum($slots[$gap]) + ($count + 1) * self::LEVEL_PITCH * $su);
        }

        return [$levels, $slots, $gaps];
    }

    /**
     * Gaps an edge bends in, leg by leg: the one after its source rank and,
     * for an edge that skips ranks, the one before its target rank.
     *
     * @return list<int>
     */
    private static function gapsCrossed(int $fromRank, int $toRank, int $legs): array
    {
        $down = $toRank > $fromRank;
        $first = $down ? $fromRank : $fromRank - 1;
        $last = $down ? $toRank - 1 : $toRank;

        return 1 === $legs ? [$first] : [$first, $last];
    }

    /**
     * @param non-empty-list<Point> $points vertical-flow points, start first
     */
    private static function connection(array $points, bool $down, bool $horizontal): OrthogonalConnection
    {
        if ($horizontal) {
            $points = array_map(static fn (Point $point): Point => new Point($point->y, $point->x), $points);
        }
        $count = \count($points);
        $sides = $down ? [PortSide::Bottom, PortSide::Top] : [PortSide::Top, PortSide::Bottom];
        if ($horizontal) {
            $sides = array_map(static fn (PortSide $side): PortSide => PortSide::Bottom === $side ? PortSide::Right : PortSide::Left, $sides);
        }

        $middle = intdiv($count - 1, 2);
        $last = $points[$count - 1];
        $previous = $points[$count - 2];

        return new OrthogonalConnection(
            new Port($points[0], $sides[0]),
            new Port($last, $sides[1]),
            $points,
            OrthogonalConnection::segmentsForPoints($points),
            new Point(($points[$middle]->x + $points[$middle + 1]->x) / 2.0, ($points[$middle]->y + $points[$middle + 1]->y) / 2.0),
            new Point($last->x - $previous->x, $last->y - $previous->y),
        );
    }

    private static function within(float $cross, Rect $rect): bool
    {
        return abs($cross - self::centre($rect)) <= self::PORT_SPAN * $rect->width / 2.0 + 1e-6;
    }

    private static function centre(Rect $rect): float
    {
        return $rect->x + $rect->width / 2.0;
    }

    private static function transposed(Rect $rect): Rect
    {
        return new Rect($rect->y, $rect->x, $rect->height, $rect->width);
    }
}
