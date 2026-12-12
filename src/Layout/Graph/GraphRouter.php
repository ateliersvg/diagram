<?php

declare(strict_types=1);

namespace Atelier\Diagram\Layout\Graph;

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
 * An edge within one rank runs straight across when nothing stands
 * between its nodes, and otherwise dips into the gap after the rank, at a
 * level of its own nearest the rank. A self-loop goes out of the node's
 * far side across the flow and back in, a node's loops one above the
 * other, their ends spread along the side; the room they need beside the
 * node, labels included, is its trail.
 *
 * The geometry is worked out for a vertical flow; a horizontal one is
 * transposed on the way in and on the way out.
 *
 * @internal
 */
final readonly class GraphRouter
{
    /** Largest spacing between two ports on one side, in spacing units, unless the diagram asks for more room for its markers. */
    public const float PORT_PITCH = 1.5;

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

    /** How far a self-loop reaches out, and the least room kept beside it, in spacing units. */
    private const float LOOP_REACH = 2.5;
    private const float LOOP_PITCH = 1.5;

    /** Share of a side the ends of its self-loops spread over. */
    public const float LOOP_SPAN = 0.7;

    /**
     * Share of a side, at its far end, the ends of its self-loops keep to
     * when a node attached beside the loops' side links to the near end.
     */
    public const float LOOP_SPAN_ASIDE = 0.5;

    /**
     * @param list<array{0: string, 1: string}>                                       $edges     [from id, to id]
     * @param array<string, Rect>                                                     $frames    placed nodes by id
     * @param array<string, int>                                                      $rankOf    rank of each node, in the order drawn along the flow
     * @param list<array{0: float, 1: float}>                                         $rankSpans where each rank starts and ends along the flow
     * @param array<int, array{0: float, 1: float}>                                   $labels    room each label takes along the flow and across it, by edge
     * @param list<array{0: float, 1: float, 2: int, 3: int, 4: array<string, true>}> $clusters  where each cluster spans across the flow, its first and last rank, its nodes
     * @param float                                                                   $pitch     largest spacing between two ports on one side, in spacing units
     * @param float                                                                   $stub      how far an edge runs straight out of a rank before it bends
     * @param list<array{0: string, 1: string}>                                       $attached  pairs of nodes of one rank drawn as one, which no channel runs between
     *
     * @return array{connections: list<OrthogonalConnection>, gaps: array<int, float>} one connection per edge;
     *                                                                                 the room the bends need in each gap
     */
    public function route(array $edges, array $frames, array $rankOf, array $rankSpans, Direction $direction, float $su, array $labels = [], array $clusters = [], float $pitch = self::PORT_PITCH, float $stub = 0.0, array $attached = []): array
    {
        $horizontal = $direction->isHorizontal();
        $rects = $horizontal ? array_map(self::transposed(...), $frames) : $frames;
        $trails = self::trails($edges, $labels, $su, $pitch);

        // Each rank's nodes in order across the flow.
        $order = [];
        foreach ($rects as $id => $rect) {
            $order[$rankOf[$id]][(string) $id] = $rect->x;
        }
        $position = [];
        foreach ($order as $ids) {
            asort($ids);
            $position += array_flip(array_map(strval(...), array_keys($ids)));
        }

        $between = [];
        $long = [];
        $loops = [];
        $beside = [];
        $besideTotal = [];
        $under = [];
        foreach ($edges as $index => [$from, $to]) {
            if ($from === $to) {
                $loops[$from][] = $index;
            } elseif ($rankOf[$from] === $rankOf[$to]) {
                // Neighbours join straight across, unless a loop takes the side between them.
                $left = $position[$from] < $position[$to] ? $from : $to;
                if (1 === abs($position[$from] - $position[$to]) && !isset($trails[$left])) {
                    $beside[$index] = $pair = $left.'|'.($left === $from ? $to : $from);
                    $besideTotal[$pair] = ($besideTotal[$pair] ?? 0) + 1;
                } else {
                    $under[$index] = true;
                }
            } else {
                $between[] = $index;
                if (abs($rankOf[$to] - $rankOf[$from]) > 1) {
                    $long[] = $index;
                }
            }
        }

        // Shorter skips first, so they take the channels nearest the nodes.
        usort($long, static fn (int $a, int $b): int => [abs($rankOf[$edges[$a][1]] - $rankOf[$edges[$a][0]]), $a] <=> [abs($rankOf[$edges[$b][1]] - $rankOf[$edges[$b][0]]), $b]);
        // Each rank's nodes, as spans across the flow.
        $nodeSpans = [];
        $spanOf = [];
        foreach ($rects as $id => $rect) {
            $nodeSpans[$rankOf[$id]][] = $spanOf[$rankOf[$id]][(string) $id] = [$rect->x, $rect->x + $rect->width + ($trails[$id] ?? 0.0)];
        }
        // A node's loops make way, at the far end of their side, for the
        // link to a node attached after it.
        $aside = [];
        foreach ($attached as [$one, $other]) {
            if ($rankOf[$one] === $rankOf[$other]) {
                $aside[$position[$one] < $position[$other] ? $one : $other] = true;
                $nodeSpans[$rankOf[$one]][] = [min($spanOf[$rankOf[$one]][$one][0], $spanOf[$rankOf[$one]][$other][0]), max($spanOf[$rankOf[$one]][$one][1], $spanOf[$rankOf[$one]][$other][1])];
            }
        }
        $free = new RankChannels(\count($rankSpans), $nodeSpans, $clusters, self::CHANNEL_PITCH * $su);
        $channelOf = [];
        foreach ($long as $index) {
            [$from, $to] = $edges[$index];
            $low = min($rankOf[$from], $rankOf[$to]) + 1;
            $high = max($rankOf[$from], $rankOf[$to]) - 1;
            // A label sits on the middle of the channel, so the channel
            // keeps room for it through the middle rank or two.
            $half = ($labels[$index][1] ?? 0.0) / 2.0;
            $label = [intdiv($low + $high, 2), intdiv($low + $high + 1, 2)];
            // The legs into the gaps at either end run beside the nodes of
            // the ranks there: the channel keeps clear of those it does
            // not join, or it would run on into their edges.
            $nextTo = array_values(array_diff_key(($spanOf[$low - 1] ?? []) + ($spanOf[$high + 1] ?? []), [$from => true, $to => true]));
            $channel = $free->nearest((self::centre($rects[$from]) + self::centre($rects[$to])) / 2.0, $low, $high, self::CHANNEL_MARGIN * $su, $half, $from, $to, $nextTo, $label);
            $free->claim($channel, $low, $high, $half, $label);
            $channelOf[$index] = $channel;
        }

        /** @var array<int, array{down: bool, channel: ?float, under?: true}> $routes */
        $routes = [];
        foreach ($between as $index) {
            $routes[$index] = ['down' => $rankOf[$edges[$index][1]] > $rankOf[$edges[$index][0]], 'channel' => $channelOf[$index] ?? null];
        }
        foreach (array_keys($under) as $index) {
            $routes[$index] = ['down' => true, 'channel' => null, 'under' => true];
        }

        $ports = $this->ports($edges, $routes, $rects, $rankOf, $su, $pitch);
        $lanes = self::lanes($edges, $routes, $ports, $rankOf, $labels, $su, $pitch, [
            array_reduce($rects, static fn (float $low, Rect $rect): float => min($low, $rect->x), min([\INF, ...array_column($clusters, 0)])),
            array_reduce($rects, static fn (float $high, Rect $rect): float => max($high, $rect->x + $rect->width), max([-\INF, ...array_column($clusters, 1)])),
        ]);
        // Between a node and one attached to it in the next rank, such as a
        // note beside its state, no label widens the gap.
        $close = [];
        foreach ($attached as [$one, $other]) {
            if (1 === abs($rankOf[$one] - $rankOf[$other])) {
                $close[min($rankOf[$one], $rankOf[$other])] = true;
            }
        }
        [$levels, $slots, $gaps, $bands] = self::levels($edges, $routes, $ports, $lanes, $rankOf, $labels, $su, $stub, $close);
        // Where a level lies in its gap: levels share what the gap leaves
        // around their slots evenly, past the stubs at either end. Past the
        // last rank, the gap is as deep as its levels need.
        $levelAt = static function (int $gap, int $level) use ($rankSpans, $slots, $gaps, $stub): float {
            $start = $rankSpans[$gap][1] + $stub;
            $free = ($rankSpans[$gap + 1][0] ?? $rankSpans[$gap][1] + $gaps[$gap]) - $stub - $start - array_sum($slots[$gap]);

            return $start + ($level + 1) * $free / (\count($slots[$gap]) + 1) + array_sum(\array_slice($slots[$gap], 0, $level)) + $slots[$gap][$level] / 2.0;
        };

        $connections = [];
        $besideCount = [];
        foreach ($edges as $index => [$from, $to]) {
            $source = $rects[$from];
            $target = $rects[$to];
            if (isset($loops[$from]) && $from === $to) {
                $connections[] = self::loop($source, (int) array_search($index, $loops[$from], true), \count($loops[$from]), $su * $pitch / self::PORT_PITCH, $pitch * $su, $horizontal, isset($aside[$from]));
                continue;
            }
            if (isset($beside[$index])) {
                $pair = $beside[$index];
                $connections[] = self::beside($source, $target, $besideCount[$pair] = ($besideCount[$pair] ?? -1) + 1, $besideTotal[$pair], $pitch * $su, $horizontal);
                continue;
            }
            if (isset($under[$index])) {
                $main = $levelAt($rankOf[$from], $levels[$index][0]);
                $points = [
                    new Point($ports[$index][0], $source->y + $source->height),
                    new Point($ports[$index][0], $main),
                    new Point($ports[$index][1], $main),
                    new Point($ports[$index][1], $target->y + $target->height),
                ];
                $connections[] = self::connection($points, PortSide::Bottom, PortSide::Bottom, $horizontal);
                continue;
            }

            $down = $routes[$index]['down'];
            $source = $rects[$from];
            $target = $rects[$to];
            $crosses = [$ports[$index][0], ...(null !== $routes[$index]['channel'] ? [$routes[$index]['channel']] : (isset($lanes[$index]) ? [$lanes[$index]] : [])), $ports[$index][1]];
            $points = [new Point($crosses[0], $down ? $source->y + $source->height : $source->y)];
            $cross = $crosses[0];
            foreach (self::gapsCrossed($rankOf[$from], $rankOf[$to], \count($crosses) - 1) as $leg => $gap) {
                if (isset($levels[$index][$leg])) {
                    $level = $levels[$index][$leg];
                    $main = $levelAt($gap, $level);
                    if (abs($crosses[$leg + 1] - $cross) < 0.01) {
                        // A straight edge: the stretch across its label's level carries the label.
                        $points[] = new Point($cross, $main - ($down ? 1.0 : -1.0) * $slots[$gap][$level] / 2.0);
                        $points[] = new Point($cross, $main + ($down ? 1.0 : -1.0) * $slots[$gap][$level] / 2.0);
                    } else {
                        $points[] = new Point($cross, $main);
                        $points[] = new Point($crosses[$leg + 1], $main);
                        $cross = $crosses[$leg + 1];
                    }
                    // An edge moved onto a lane of its own carries its label
                    // across the gap's label level.
                    if (0 === $leg && isset($lanes[$index], $labels[$index])) {
                        $band = $levelAt($gap, $bands[$gap]);
                        $points[] = new Point($cross, $band - ($down ? 1.0 : -1.0) * $slots[$gap][$bands[$gap]] / 2.0);
                        $points[] = new Point($cross, $band + ($down ? 1.0 : -1.0) * $slots[$gap][$bands[$gap]] / 2.0);
                    }
                }
            }
            $points[] = new Point($cross, $down ? $target->y : $target->y + $target->height);

            $connections[] = self::connection($points, $down ? PortSide::Bottom : PortSide::Top, $down ? PortSide::Top : PortSide::Bottom, $horizontal);
        }

        // Past the last rank, the room comes from the drawing growing.
        return ['connections' => $connections, 'gaps' => array_filter($gaps, static fn (int $gap): bool => $gap < \count($rankSpans) - 1, \ARRAY_FILTER_USE_KEY)];
    }

    /**
     * Port of each end of each edge, across the flow. Ports on one side are
     * ordered by where their edges head and centred on the side.
     *
     * @param list<array{0: string, 1: string}>                            $edges
     * @param array<int, array{down: bool, channel: ?float, under?: true}> $routes
     * @param array<string, Rect>                                          $rects
     * @param array<string, int>                                           $rankOf
     *
     * @return array<int, array{0: float, 1: float}> [start, end] by edge
     */
    private function ports(array $edges, array $routes, array $rects, array $rankOf, float $su, float $portPitch): array
    {
        /** @var array<string, list<array{0: float, 1: int, 2: int}>> $sides side key => [heading, edge, end] */
        $sides = [];
        $owner = [];
        foreach ($routes as $index => $route) {
            [$from, $to] = $edges[$index];
            $out = ($route['down'] ? 'after|' : 'before|').$from;
            // An edge within a rank meets both its nodes on the side after it.
            $in = ($route['down'] && !isset($route['under']) ? 'before|' : 'after|').$to;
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
            $pitch = \count($bundles) > 1 ? min($portPitch * $su, $span / (\count($bundles) - 1)) : 0.0;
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

        // A leg that would jog aside by less than a pitch runs straight
        // instead: its port moves onto what it heads for, when it has a
        // port of its own and its side has room there. A port that moves
        // can make room for another, so this goes on until none moves.
        do {
            $moved = false;
            foreach ($sides as $key => $members) {
                foreach ($members as [, $index, $end]) {
                    if (isset($routes[$index]['under'])) {
                        continue;
                    }
                    $at = $ends[$index][$end];
                    $heading = $routes[$index]['channel'] ?? $ends[$index][1 - $end];
                    if (abs($heading - $at) < 0.01 || abs($heading - $at) >= $portPitch * $su || !self::within($heading, $rects[$owner[$key]])) {
                        continue;
                    }
                    foreach ($members as [, $other, $otherEnd]) {
                        $there = $ends[$other][$otherEnd];
                        if (($other !== $index || $otherEnd !== $end) && (abs($there - $at) < 0.01 || abs($there - $heading) < self::PORT_MIN_PITCH * $su || ($there - $at) * ($there - $heading) < 0.0)) {
                            continue 2;
                        }
                    }
                    $ends[$index] = 0 === $end ? [$heading, $ends[$index][1]] : [$ends[$index][0], $heading];
                    $moved = true;
                }
            }
        } while ($moved);

        return self::apart($ends, $edges, $routes, $rects, $rankOf, $su, $portPitch);
    }

    /**
     * Ports facing each other across a gap never line up: an edge leaving
     * a node above and one reaching a node below at the same point would
     * read as one line. The port below moves a pitch aside, with the other
     * ends sharing it, to the nearest point its side still holds clear of
     * the other ports.
     *
     * @param array<int, array{0: float, 1: float}>                        $ports
     * @param list<array{0: string, 1: string}>                            $edges
     * @param array<int, array{down: bool, channel: ?float, under?: true}> $routes
     * @param array<string, Rect>                                          $rects
     * @param array<string, int>                                           $rankOf
     *
     * @return array<int, array{0: float, 1: float}>
     */
    private static function apart(array $ports, array $edges, array $routes, array $rects, array $rankOf, float $su, float $portPitch): array
    {
        /** @var array<int, array{upper: list<array{0: int, 1: int}>, lower: list<array{0: int, 1: int}>}> $facing gap => ends above it, ends below it */
        $facing = [];
        foreach ($routes as $index => $route) {
            [$from, $to] = $edges[$index];
            if (isset($route['under'])) {
                continue;
            }
            $facing[$route['down'] ? $rankOf[$from] : $rankOf[$from] - 1][$route['down'] ? 'upper' : 'lower'][] = [$index, 0];
            $facing[$route['down'] ? $rankOf[$to] - 1 : $rankOf[$to]][$route['down'] ? 'lower' : 'upper'][] = [$index, 1];
        }
        $step = max(self::PORT_MIN_PITCH, $portPitch) * $su;
        $clear = self::PORT_MIN_PITCH * $su / 2.0;
        foreach ($facing as $sides) {
            $upper = $sides['upper'] ?? [];
            foreach ($sides['lower'] ?? [] as [$index, $end]) {
                $at = $ports[$index][$end];
                $facingIt = array_filter($upper, static fn (array $other): bool => $other[0] !== $index && abs($ports[$other[0]][$other[1]] - $at) < $clear);
                if ([] === $facingIt) {
                    continue;
                }
                $rect = $rects[$edges[$index][$end]];
                $taken = array_map(static fn (array $other): float => $ports[$other[0]][$other[1]], [...$upper, ...array_filter($sides['lower'], static fn (array $other): bool => abs($ports[$other[0]][$other[1]] - $at) >= 0.01)]);
                foreach ([1, -1, 2, -2] as $k) {
                    $moved = $at + $k * $step * (self::centre($rect) >= $at ? 1.0 : -1.0);
                    if (abs($moved - self::centre($rect)) <= $rect->width / 2.0 - $su && [] === array_filter($taken, static fn (float $other): bool => abs($other - $moved) < $clear)) {
                        // Every end sharing the port moves with it.
                        foreach ($sides['lower'] as [$other, $otherEnd]) {
                            if (abs($ports[$other][$otherEnd] - $at) < 0.01) {
                                $ports[$other] = 0 === $otherEnd ? [$moved, $ports[$other][1]] : [$ports[$other][0], $moved];
                            }
                        }
                        break;
                    }
                }
            }
        }

        return $ports;
    }

    /**
     * Where the straight edges between two ranks cross a gap that holds
     * labels: their labels sit side by side on one level, so edges whose
     * labels would overlap, or cover a neighbour, move apart onto lanes,
     * spread from where they stand as little as the labels need, and on
     * past the other edges that cross that level. Edges that stay where
     * they are have no lane.
     *
     * @param list<array{0: string, 1: string}>                            $edges
     * @param array<int, array{down: bool, channel: ?float, under?: true}> $routes
     * @param array<int, array{0: float, 1: float}>                        $ports
     * @param array<string, int>                                           $rankOf
     * @param array<int, array{0: float, 1: float}>                        $labels room each edge's label takes along the flow, then across it
     * @param array{0: float, 1: float}                                    $span   where the nodes and clusters start and end across the flow
     *
     * @return array<int, float> lane by edge
     */
    private static function lanes(array $edges, array $routes, array $ports, array $rankOf, array $labels, float $su, float $pitch, array $span): array
    {
        /** @var array<int, list<array{0: float, 1: int}>> $straight gap => [cross, edge] */
        $straight = [];
        $labelled = [];
        // Where the other edges cross each gap's label level: past their
        // bends, which come before it.
        $crossing = [];
        foreach ($routes as $index => $route) {
            [$from, $to] = $edges[$index];
            if (isset($route['under'])) {
                continue;
            }
            if (null === $route['channel'] && 1 === abs($rankOf[$to] - $rankOf[$from]) && abs($ports[$index][1] - $ports[$index][0]) < 0.01) {
                $gap = min($rankOf[$from], $rankOf[$to]);
                $straight[$gap][] = [$ports[$index][0], $index];
                if (isset($labels[$index])) {
                    $labelled[$gap] = true;
                }
                continue;
            }
            $crosses = [$ports[$index][0], ...(null === $route['channel'] ? [] : [$route['channel']]), $ports[$index][1]];
            $bendGaps = array_flip(self::gapsCrossed($rankOf[$from], $rankOf[$to], \count($crosses) - 1));
            for ($gap = min($rankOf[$from], $rankOf[$to]); $gap < max($rankOf[$from], $rankOf[$to]); ++$gap) {
                $leg = $bendGaps[$gap] ?? null;
                $crossing[$gap][] = null === $leg ? (float) $route['channel'] : $crosses[$route['down'] ? $leg + 1 : $leg];
            }
        }

        $lanes = [];
        foreach (array_intersect_key($straight, $labelled) as $gap => $members) {
            sort($members);
            $width = static fn (int $index): float => $labels[$index][1] ?? 0.0;
            // Blocks of edges that press on each other, each centred on
            // where its edges stand: [first member, offsets from the first, centre].
            $blocks = [];
            foreach ($members as $position => [$cross, $index]) {
                $block = [$position, [0.0], $cross];
                while ([] !== $blocks) {
                    $last = $blocks[\count($blocks) - 1];
                    $lastIndex = $members[$last[0] + \count($last[1]) - 1][1];
                    $apart = max(($width($lastIndex) + $width($index)) / 2.0, $pitch * $su);
                    $lastEnd = $last[2] + $last[1][\count($last[1]) - 1] - ($last[1][\count($last[1]) - 1] + $last[1][0]) / 2.0;
                    $start = $block[2] - ($block[1][\count($block[1]) - 1] + $block[1][0]) / 2.0;
                    if ($start - $lastEnd >= $apart - 0.01) {
                        break;
                    }
                    array_pop($blocks);
                    $shift = $last[1][\count($last[1]) - 1] + $apart;
                    $offsets = [...$last[1], ...array_map(static fn (float $offset): float => $offset + $shift, $block[1])];
                    $wanted = 0.0;
                    foreach ($offsets as $k => $offset) {
                        $wanted += $members[$last[0] + $k][0] - $offset;
                    }
                    $first = $wanted / \count($offsets);
                    $block = [$last[0], $offsets, $first + ($offsets[\count($offsets) - 1] + $offsets[0]) / 2.0];
                }
                $blocks[] = $block;
            }
            $others = $crossing[$gap] ?? [];
            sort($others);
            foreach ($blocks as [$first, $offsets, $centre]) {
                // The block moves the least it takes for its labels to
                // clear the edges crossing the level.
                $at = static fn (int $k, float $shift): float => $centre - ($offsets[\count($offsets) - 1] + $offsets[0]) / 2.0 + $offsets[$k] + $shift;
                $half = static fn (int $k): float => isset($labels[$members[$first + $k][1]]) ? $width($members[$first + $k][1]) / 2.0 + 1.0 : self::PORT_MIN_PITCH * $su / 2.0;
                // A label over its edge, or beside it on the outer side of
                // the block within the nodes' and clusters' span, is clear
                // when no other edge runs under it.
                $clear = static function (float $shift) use ($offsets, $others, $at, $half, $span): bool {
                    foreach (array_keys($offsets) as $k) {
                        $x = $at($k, $shift);
                        if (self::emptyBetween($others, $x - $half($k), $x + $half($k))) {
                            continue;
                        }
                        if (0 === $k && $x - 2.0 * $half($k) >= $span[0] && self::emptyBetween($others, $x - 2.0 * $half($k), $x)) {
                            continue;
                        }
                        if (\count($offsets) - 1 === $k && $x + 2.0 * $half($k) <= $span[1] && self::emptyBetween($others, $x, $x + 2.0 * $half($k))) {
                            continue;
                        }

                        return false;
                    }

                    return true;
                };
                $shift = 0.0;
                if (!$clear(0.0)) {
                    $shifts = [];
                    foreach (array_keys($offsets) as $k) {
                        foreach ($others as $other) {
                            foreach ([$other - $at($k, 0.0) - $half($k), $other - $at($k, 0.0) + $half($k)] as $candidate) {
                                $shifts[] = [abs($candidate), $candidate];
                            }
                        }
                    }
                    sort($shifts);
                    foreach ($shifts as [, $shift]) {
                        if ($clear($shift)) {
                            break;
                        }
                    }
                }
                foreach (array_keys($offsets) as $k) {
                    $lane = $at($k, $shift);
                    [$cross, $index] = $members[$first + $k];
                    if (abs($lane - $cross) >= 0.01) {
                        $lanes[$index] = $lane;
                    }
                }
            }
        }

        return $lanes;
    }

    /**
     * Whether none of the sorted values lies strictly between $low and
     * $high.
     *
     * @param list<float> $sorted
     */
    private static function emptyBetween(array $sorted, float $low, float $high): bool
    {
        [$first, $last] = [0, \count($sorted)];
        while ($first < $last) {
            $middle = intdiv($first + $last, 2);
            if ($sorted[$middle] <= $low + 0.01) {
                $first = $middle + 1;
            } else {
                $last = $middle;
            }
        }

        return !isset($sorted[$first]) || $sorted[$first] >= $high - 0.01;
    }

    /**
     * Level of every bend in its gap. A bend heading left sits above the
     * bends heading left from further right, a bend heading right above
     * those from further left: that way none crosses another. Bends going
     * either way share levels when their spans stay apart. A level holding
     * the label of an edge gets the room the label takes; so does the label
     * level of a gap a straight labelled edge crosses, which edges moved
     * onto lanes reach past the bends to their lanes and leave past the
     * bends back to their ports.
     *
     * @param list<array{0: string, 1: string}>                            $edges
     * @param array<int, array{down: bool, channel: ?float, under?: true}> $routes
     * @param array<int, array{0: float, 1: float}>                        $ports
     * @param array<int, float>                                            $lanes
     * @param array<string, int>                                           $rankOf
     * @param array<int, array{0: float, 1: float}>                        $labels room each edge's label takes along the flow, then across it
     * @param array<int, true>                                             $close  gaps no label on a bend widens
     *
     * @return array{0: array<int, array<int, int>>, 1: array<int, list<float>>, 2: array<int, float>, 3: array<int, int>} level of each bend, [edge][leg];
     *                                                                                                                     room each level of a gap holds; room each gap needs;
     *                                                                                                                     label level of each gap with one
     */
    private static function levels(array $edges, array $routes, array $ports, array $lanes, array $rankOf, array $labels, float $su, float $stub, array $close = []): array
    {
        /** @var array<int, array{0: list<array{0: float, 1: float, 2: int, 3: int}>, 1: list<array{0: float, 1: float, 2: int, 3: int}>}> $bends gap => bends before the label level, bends after it: [upper, lower, edge, leg] */
        $bends = [];
        $bendCount = [];
        $straight = [];
        $under = [];
        $gaps = [];
        foreach ($routes as $index => $route) {
            [$from, $to] = $edges[$index];
            if (isset($route['under'])) {
                $under[$rankOf[$from]][] = [abs($ports[$index][1] - $ports[$index][0]), $index];
                $bends[$rankOf[$from]] ??= [[], []];
                continue;
            }
            $crosses = [$ports[$index][0], ...(null !== $route['channel'] ? [$route['channel']] : (isset($lanes[$index]) ? [$lanes[$index]] : [])), $ports[$index][1]];
            $crossed = self::gapsCrossed($rankOf[$from], $rankOf[$to], \count($crosses) - 1);
            $bendCount[$index] = 0;
            foreach ($crossed as $leg => $gap) {
                [$upper, $lower] = $route['down'] ? [$crosses[$leg], $crosses[$leg + 1]] : [$crosses[$leg + 1], $crosses[$leg]];
                if (abs($upper - $lower) >= 0.01) {
                    $bends[$gap] ??= [[], []];
                    // The bend from a lane back to its port comes after the label level.
                    $bends[$gap][isset($lanes[$index]) && $leg === ($route['down'] ? 1 : 0) ? 1 : 0][] = [$upper, $lower, $index, $leg];
                    ++$bendCount[$index];
                }
            }
            // A straight labelled edge between neighbouring ranks, or one
            // moved onto a lane, keeps the gap's label level for its label.
            if (isset($labels[$index]) && (isset($lanes[$index]) || (0 === $bendCount[$index] && 2 === \count($crosses)))) {
                $straight[$crossed[0]][] = $index;
                $bends[$crossed[0]] ??= [[], []];
            }
        }

        $levels = [];
        $slots = [];
        $bands = [];
        foreach ($bends as $gap => [$before, $after]) {
            // Edges within the rank above take the levels nearest it, the
            // shortest first, so that they nest.
            $within = $under[$gap] ?? [];
            sort($within);
            $slots[$gap] = [];
            foreach ($within as $level => [, $index]) {
                $levels[$index][0] = $level;
                $slots[$gap][] = $labels[$index][0] ?? 0.0;
            }
            foreach (self::arranged($before, $su) as [$index, $leg, $level]) {
                $levels[$index][$leg] = \count($within) + $level;
            }
            $slots[$gap] = [...$slots[$gap], ...array_fill(0, self::levelCount($before, $su), 0.0)];
            foreach ($before as [, , $index, $leg]) {
                // The label of an edge with a single bend sits on that bend.
                if (1 === $bendCount[$index] && isset($labels[$index]) && !isset($close[$gap])) {
                    $slots[$gap][$levels[$index][$leg]] = max($slots[$gap][$levels[$index][$leg]], $labels[$index][0]);
                }
            }
            if (isset($straight[$gap])) {
                $bands[$gap] = \count($slots[$gap]);
                $slots[$gap][] = max(array_map(static fn (int $index): float => $labels[$index][0], $straight[$gap]));
                foreach ($straight[$gap] as $index) {
                    $levels[$index] ??= [0 => $bands[$gap]];
                }
            }
            foreach (self::arranged($after, $su) as [$index, $leg, $level]) {
                $levels[$index][$leg] = \count($slots[$gap]) + $level;
            }
            $slots[$gap] = [...$slots[$gap], ...array_fill(0, self::levelCount($after, $su), 0.0)];
            $gaps[$gap] = max($gaps[$gap] ?? 0.0, array_sum($slots[$gap]) + (\count($slots[$gap]) + 1) * self::LEVEL_PITCH * $su + 2.0 * $stub);
        }

        return [$levels, $slots, $gaps, $bands];
    }

    /**
     * Levels of a group of bends in one gap, from the first: a bend heading
     * left sits above the bends heading left from further right, a bend
     * heading right above those from further left. The two ways share
     * levels when their spans stay apart.
     *
     * @param list<array{0: float, 1: float, 2: int, 3: int}> $members [upper, lower, edge, leg]
     *
     * @return list<array{0: int, 1: int, 2: int}> [edge, leg, level]
     */
    private static function arranged(array $members, float $su): array
    {
        [$left, $right, $shared] = self::sides($members, $su);
        $arranged = [];
        foreach ([...$left, ...$right] as $position => $bend) {
            $arranged[] = [$bend[2], $bend[3], $position < \count($left) ? $position : $position - \count($left) + ($shared ? 0 : \count($left))];
        }

        return $arranged;
    }

    /**
     * @param list<array{0: float, 1: float, 2: int, 3: int}> $members
     */
    private static function levelCount(array $members, float $su): int
    {
        [$left, $right, $shared] = self::sides($members, $su);

        return $shared ? max(\count($left), \count($right)) : \count($left) + \count($right);
    }

    /**
     * @param list<array{0: float, 1: float, 2: int, 3: int}> $members
     *
     * @return array{0: list<array{0: float, 1: float, 2: int, 3: int}>, 1: list<array{0: float, 1: float, 2: int, 3: int}>, 2: bool} bends heading left, right, whether they share levels
     */
    private static function sides(array $members, float $su): array
    {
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

        return [$left, $right, $shared];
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
     * @param PortSide              $start  side the edge leaves, in the vertical flow
     * @param PortSide              $end    side the edge enters, in the vertical flow
     */
    private static function connection(array $points, PortSide $start, PortSide $end, bool $horizontal): OrthogonalConnection
    {
        if ($horizontal) {
            $points = array_map(static fn (Point $point): Point => new Point($point->y, $point->x), $points);
        }
        $count = \count($points);
        $middle = intdiv($count - 1, 2);
        $last = $points[$count - 1];
        $previous = $points[$count - 2];

        return new OrthogonalConnection(
            new Port($points[0], self::side($start, $horizontal)),
            new Port($last, self::side($end, $horizontal)),
            $points,
            OrthogonalConnection::segmentsForPoints($points),
            new Point(($points[$middle]->x + $points[$middle + 1]->x) / 2.0, ($points[$middle]->y + $points[$middle + 1]->y) / 2.0),
            new Point($last->x - $previous->x, $last->y - $previous->y),
        );
    }

    /**
     * A side in the vertical flow, as drawn: a horizontal flow swaps the axes.
     */
    private static function side(PortSide $side, bool $horizontal): PortSide
    {
        return !$horizontal ? $side : match ($side) {
            PortSide::Top => PortSide::Left,
            PortSide::Bottom => PortSide::Right,
            PortSide::Left => PortSide::Top,
            PortSide::Right => PortSide::Bottom,
        };
    }

    /**
     * Room each node's self-loops take beside it, across the flow and after
     * it: their reach and the widest of their labels. Wide markers, which
     * spread the ports, reach further out as well.
     *
     * @param list<array{0: string, 1: string}>     $edges
     * @param array<int, array{0: float, 1: float}> $labels room each label takes along the flow and across it, by edge
     * @param float                                 $pitch  largest spacing between two ports on one side, in spacing units
     *
     * @return array<string, float> by node id; nodes without a loop are left out
     */
    public static function trails(array $edges, array $labels, float $su, float $pitch = self::PORT_PITCH): array
    {
        $loops = [];
        $widest = [];
        foreach ($edges as $index => [$from, $to]) {
            if ($from === $to) {
                $loops[$from] = ($loops[$from] ?? 0) + 1;
                $widest[$from] = max($widest[$from] ?? 0.0, $labels[$index][1] ?? 0.0);
            }
        }
        $trails = [];
        foreach (array_keys($loops) as $id) {
            $trails[(string) $id] = self::LOOP_REACH * $su * $pitch / self::PORT_PITCH + max(self::LOOP_PITCH * $su, $widest[$id]);
        }

        return $trails;
    }

    /**
     * The $k-th of a node's $count self-loops: out of the far side across
     * the flow, along it, and back in. The ends of a node's loops spread
     * evenly along the side, at most two port pitches apart, each loop
     * between two neighbouring ends: the loops stack, so that their
     * labels, beside them, do too.
     */
    private static function loop(Rect $rect, int $k, int $count, float $su, float $pitch, bool $horizontal, bool $aside = false): OrthogonalConnection
    {
        $side = $rect->x + $rect->width;
        $reach = $side + self::LOOP_REACH * $su;
        // Spread over the middle of the side, or over the far half of it,
        // just short of the end.
        [$span, $middle] = $aside ? [self::LOOP_SPAN_ASIDE, 1.0 - self::LOOP_SPAN_ASIDE / 2.0 - 0.05] : [self::LOOP_SPAN, 0.5];
        $step = min($span * $rect->height / (2 * $count - 1), 2.0 * $pitch);
        $out = $rect->y + $middle * $rect->height - (2 * $count - 1) * $step / 2.0 + 2 * $k * $step;
        $points = [new Point($side, $out), new Point($reach, $out), new Point($reach, $out + $step), new Point($side, $out + $step)];

        return self::connection($points, PortSide::Right, PortSide::Right, $horizontal);
    }

    /**
     * The $k-th of $count edges between two neighbours of a rank: straight
     * across from one to the other, the edges a port pitch apart.
     */
    private static function beside(Rect $source, Rect $target, int $k, int $count, float $pitch, bool $horizontal): OrthogonalConnection
    {
        $rightwards = $target->x > $source->x;
        $low = max($source->y, $target->y);
        $high = min($source->y + $source->height, $target->y + $target->height);
        $pitch = min($pitch, self::PORT_SPAN * ($high - $low) / max(1, $count - 1));
        $along = ($low + $high) / 2.0 + ($k - ($count - 1) / 2.0) * $pitch;
        $points = [
            new Point($rightwards ? $source->x + $source->width : $source->x, $along),
            new Point($rightwards ? $target->x : $target->x + $target->width, $along),
        ];

        return self::connection($points, $rightwards ? PortSide::Right : PortSide::Left, $rightwards ? PortSide::Left : PortSide::Right, $horizontal);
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
