<?php

declare(strict_types=1);

namespace Atelier\Diagram\Layout\Support;

use Atelier\Diagram\Model\Direction;
use Atelier\Layout\Connection\OrthogonalConnection;
use Atelier\Layout\Connection\OrthogonalConnector;
use Atelier\Layout\Connection\Port;
use Atelier\Layout\Connection\PortSide;
use Atelier\Layout\Geometry\Point;
use Atelier\Layout\Geometry\Rect;

/**
 * Routes orthogonal edges between nodes placed in ranks.
 *
 * Most edges are the connector's direct line or elbow. An edge whose
 * direct route would run through another node is sent through the gaps
 * between ranks, which hold no node, and along a lane beside the diagram.
 */
final readonly class RankRouter
{
    public function __construct(
        private OrthogonalConnector $connector = new OrthogonalConnector(),
    ) {
    }

    /**
     * @param array<string, Rect> $frames placed nodes by id
     * @param int                 $lanes  side lanes handed out so far; each detour takes the next one
     */
    public function connect(string $fromId, string $toId, array $frames, float $su, Direction $direction, int &$lanes): OrthogonalConnection
    {
        $leftToRight = $direction->isHorizontal();
        $from = $frames[$fromId];
        $to = $frames[$toId];
        $connection = $this->connector->connect($from, $to);
        if (!$connection->isStraight()) {
            return $this->aroundCrossedNodes($connection, $fromId, $toId, $frames, $su, $direction, $lanes);
        }

        $blockers = [];
        foreach ($frames as $id => $frame) {
            if ($fromId === $id || $toId === $id) {
                continue;
            }
            if ($this->straightConnectionIntersects($connection, $frame, 0.5 * $su)) {
                $blockers[] = $frame;
            }
        }

        if ([] === $blockers) {
            return $connection;
        }

        if ($connection->firstSegment()->isVertical() === $leftToRight) {
            return $this->besideRank($from, $to, $blockers, $frames, $su, $direction, $lanes);
        }

        // The edge leaves its source into the gap after the rank, runs down
        // a lane beside the nodes in its way, and enters its target head on.
        $gap = 1.5 * $su;
        if ($leftToRight) {
            $forward = $to->x >= $from->x ? 1.0 : -1.0;
            $start = Port::on($from, $forward > 0.0 ? PortSide::Right : PortSide::Left);
            $end = Port::on($to, $forward > 0.0 ? PortSide::Left : PortSide::Right);
            $out = $start->point->x + $forward * $gap;
            $in = $end->point->x - $forward * $gap;
            $channel = max(array_map(static fn (Rect $rect): float => $rect->y + $rect->height, $blockers)) + 2.0 * $su;
            $points = [
                $start->point,
                new Point($out, $start->point->y),
                new Point($out, $channel),
                new Point($in, $channel),
                new Point($in, $end->point->y),
                $end->point,
            ];
            $label = new Point(($out + $in) / 2.0, $channel);
            $tangent = new Point($forward, 0.0);
        } else {
            $forward = $to->y >= $from->y ? 1.0 : -1.0;
            $start = Port::on($from, $forward > 0.0 ? PortSide::Bottom : PortSide::Top);
            $end = Port::on($to, $forward > 0.0 ? PortSide::Top : PortSide::Bottom);
            $out = $start->point->y + $forward * $gap;
            $in = $end->point->y - $forward * $gap;
            $channel = max(array_map(static fn (Rect $rect): float => $rect->x + $rect->width, $blockers)) + 2.0 * $su;
            $points = [
                $start->point,
                new Point($start->point->x, $out),
                new Point($channel, $out),
                new Point($channel, $in),
                new Point($end->point->x, $in),
                $end->point,
            ];
            $label = new Point($channel, ($out + $in) / 2.0);
            $tangent = new Point(0.0, $forward);
        }

        return new OrthogonalConnection($start, $end, $points, OrthogonalConnection::segmentsForPoints($points), $label, $tangent);
    }

    /**
     * Gives each connection its own port where several meet one side of a
     * node. Ports are spread evenly along the side, in the order of the
     * nodes at the far ends, so the connections fan out without crossing.
     *
     * @param list<OrthogonalConnection>        $connections one per edge, as returned by connect()
     * @param list<array{0: string, 1: string}> $edges       [from id, to id] of each connection
     * @param array<string, Rect>               $frames      placed nodes by id
     *
     * @return list<OrthogonalConnection>
     */
    public function spread(array $connections, array $edges, array $frames): array
    {
        /** @var array<string, list<array{0: int, 1: bool, 2: float}>> $sides node id and side => [connection, is start, far coordinate] */
        $sides = [];
        foreach ($connections as $index => $connection) {
            if (!isset($edges[$index]) || $edges[$index][0] === $edges[$index][1]) {
                continue;
            }
            foreach ([[true, $connection->start, $connection->endPoint()], [false, $connection->end, $connection->startPoint()]] as [$isStart, $port, $far]) {
                $key = $edges[$index][$isStart ? 0 : 1].'|'.$port->side->name;
                $sides[$key][] = [$index, $isStart, $port->side->isHorizontal() ? $far->y : $far->x];
            }
        }

        /** @var array<int, array{start?: Point, end?: Point}> $moved */
        $moved = [];
        foreach ($sides as $key => $members) {
            $count = \count($members);
            if ($count < 2) {
                continue;
            }

            usort($members, static fn (array $a, array $b): int => [$a[2], $a[0]] <=> [$b[2], $b[0]]);
            $frame = $frames[substr($key, 0, (int) strrpos($key, '|'))];
            foreach ($members as $position => [$index, $isStart]) {
                $port = $isStart ? $connections[$index]->start : $connections[$index]->end;
                $fraction = ($position + 1) / ($count + 1);
                $moved[$index][$isStart ? 'start' : 'end'] = $port->side->isHorizontal()
                    ? new Point($port->point->x, $frame->y + $fraction * $frame->height)
                    : new Point($frame->x + $fraction * $frame->width, $port->point->y);
            }
        }

        $spread = [];
        foreach ($connections as $index => $connection) {
            $spread[] = isset($moved[$index])
                ? $this->reported($connection, $moved[$index]['start'] ?? null, $moved[$index]['end'] ?? null)
                : $connection;
        }

        return $spread;
    }

    /**
     * Same connection with one or both ends moved along their side. A plain
     * line or elbow is drawn again between the new ports; a detour keeps
     * its lane and only its first and last legs follow.
     */
    private function reported(OrthogonalConnection $connection, ?Point $start, ?Point $end): OrthogonalConnection
    {
        $startPort = new Port($start ?? $connection->start->point, $connection->start->side);
        $endPort = new Port($end ?? $connection->end->point, $connection->end->side);
        $points = $connection->points;
        $count = \count($points);

        if ($count < 4 || (4 === $count && $startPort->side !== $endPort->side)) {
            return $this->connector->connectPorts($startPort, $endPort);
        }

        // The leg at each end runs straight out of its side, so its far
        // point follows the port.
        $second = $points[1];
        $beforeLast = $points[$count - 2];
        $points = [
            $startPort->point,
            $startPort->side->isHorizontal() ? new Point($second->x, $startPort->point->y) : new Point($startPort->point->x, $second->y),
            ...\array_slice($points, 2, -2),
            $endPort->side->isHorizontal() ? new Point($beforeLast->x, $endPort->point->y) : new Point($endPort->point->x, $beforeLast->y),
            $endPort->point,
        ];

        return new OrthogonalConnection($startPort, $endPort, $points, OrthogonalConnection::segmentsForPoints($points), $connection->labelPoint, $connection->tipTangent);
    }

    /**
     * Two nodes of one rank with others between them: the edge dips into
     * the gap after the rank and comes back up at its target.
     *
     * @param non-empty-list<Rect> $blockers
     * @param array<string, Rect>  $frames
     */
    private function besideRank(Rect $from, Rect $to, array $blockers, array $frames, float $su, Direction $direction, int &$lanes): OrthogonalConnection
    {
        $forward = $direction->isReversed() ? -1.0 : 1.0;
        $lane = (2.0 + 1.5 * $lanes++) * $su;
        $rects = [$from, $to, ...$blockers];

        if ($direction->isHorizontal()) {
            $side = $forward > 0.0 ? PortSide::Right : PortSide::Left;
            $start = Port::on($from, $side);
            $end = Port::on($to, $side);
            $edge = $forward > 0.0
                ? max(array_map(static fn (Rect $rect): float => $rect->x + $rect->width, $rects))
                : min(array_map(static fn (Rect $rect): float => $rect->x, $rects));
            $channel = $edge + $forward * self::withinRoom($lane, $su, self::room($edge, $forward, $start->point->y, $end->point->y, $frames, true));
            $points = [$start->point, new Point($channel, $start->point->y), new Point($channel, $end->point->y), $end->point];
            $label = new Point($channel, ($start->point->y + $end->point->y) / 2.0);
            $tangent = new Point(-$forward, 0.0);
        } else {
            $side = $forward > 0.0 ? PortSide::Bottom : PortSide::Top;
            $start = Port::on($from, $side);
            $end = Port::on($to, $side);
            $edge = $forward > 0.0
                ? max(array_map(static fn (Rect $rect): float => $rect->y + $rect->height, $rects))
                : min(array_map(static fn (Rect $rect): float => $rect->y, $rects));
            $channel = $edge + $forward * self::withinRoom($lane, $su, self::room($edge, $forward, $start->point->x, $end->point->x, $frames, false));
            $points = [$start->point, new Point($start->point->x, $channel), new Point($end->point->x, $channel), $end->point];
            $label = new Point(($start->point->x + $end->point->x) / 2.0, $channel);
            $tangent = new Point(0.0, -$forward);
        }

        return new OrthogonalConnection($start, $end, $points, OrthogonalConnection::segmentsForPoints($points), $label, $tangent);
    }

    /**
     * An elbow connection that would run through another node is rerouted:
     * it leaves through the gap after its source rank, follows a lane beside
     * all the nodes, and comes back through the gap before its target rank.
     * Rank gaps hold no node, so the detour crosses none.
     *
     * @param array<string, Rect> $frames
     */
    private function aroundCrossedNodes(OrthogonalConnection $connection, string $fromId, string $toId, array $frames, float $su, Direction $direction, int &$lanes): OrthogonalConnection
    {
        $crosses = false;
        foreach ($frames as $id => $frame) {
            if ($fromId === $id || $toId === $id) {
                continue;
            }
            foreach ($connection->segments as $segment) {
                if (min($segment->start->x, $segment->end->x) <= $frame->x + $frame->width
                    && max($segment->start->x, $segment->end->x) >= $frame->x
                    && min($segment->start->y, $segment->end->y) <= $frame->y + $frame->height
                    && max($segment->start->y, $segment->end->y) >= $frame->y
                ) {
                    $crosses = true;
                    break 2;
                }
            }
        }

        if (!$crosses) {
            return $connection;
        }

        $from = $frames[$fromId];
        $to = $frames[$toId];
        $forward = $direction->isReversed() ? -1.0 : 1.0;
        $gap = 1.5 * $su;
        $lane = (2.5 + 1.5 * $lanes++) * $su;

        if ($direction->isHorizontal()) {
            $start = Port::on($from, $forward > 0.0 ? PortSide::Right : PortSide::Left);
            $end = Port::on($to, $forward > 0.0 ? PortSide::Left : PortSide::Right);
            $out = $start->point->x + $forward * $gap;
            $in = $end->point->x - $forward * $gap;
            $channel = max(array_map(static fn (Rect $rect): float => $rect->y + $rect->height, $frames)) + $lane;
            $points = [
                $start->point,
                new Point($out, $start->point->y),
                new Point($out, $channel),
                new Point($in, $channel),
                new Point($in, $end->point->y),
                $end->point,
            ];
            $label = new Point(($out + $in) / 2.0, $channel);
            $tangent = new Point($forward, 0.0);
        } else {
            $start = Port::on($from, $forward > 0.0 ? PortSide::Bottom : PortSide::Top);
            $end = Port::on($to, $forward > 0.0 ? PortSide::Top : PortSide::Bottom);
            $out = $start->point->y + $forward * $gap;
            $in = $end->point->y - $forward * $gap;
            $channel = max(array_map(static fn (Rect $rect): float => $rect->x + $rect->width, $frames)) + $lane;
            $points = [
                $start->point,
                new Point($start->point->x, $out),
                new Point($channel, $out),
                new Point($channel, $in),
                new Point($end->point->x, $in),
                $end->point,
            ];
            $label = new Point($channel, ($out + $in) / 2.0);
            $tangent = new Point(0.0, $forward);
        }

        return new OrthogonalConnection($start, $end, $points, OrthogonalConnection::segmentsForPoints($points), $label, $tangent);
    }

    /**
     * Free space beyond a rank, from its edge to the nearest node across the
     * span the channel runs along. Null when no node lies beyond.
     *
     * @param array<string, Rect> $frames
     */
    private static function room(float $edge, float $forward, float $spanStart, float $spanEnd, array $frames, bool $horizontal): ?float
    {
        $low = min($spanStart, $spanEnd);
        $high = max($spanStart, $spanEnd);
        $room = null;
        foreach ($frames as $frame) {
            [$near, $far, $across, $size] = $horizontal
                ? [$frame->x, $frame->x + $frame->width, $frame->y, $frame->height]
                : [$frame->y, $frame->y + $frame->height, $frame->x, $frame->width];
            if ($across > $high || $across + $size < $low) {
                continue;
            }
            $distance = $forward > 0.0 ? $near - $edge : $edge - $far;
            if ($distance > 0.0) {
                $room = null === $room ? $distance : min($room, $distance);
            }
        }

        return $room;
    }

    /**
     * Lane offset kept clear of what lies beyond: a lane that would not fit
     * shares the deepest one that does.
     */
    private static function withinRoom(float $lane, float $su, ?float $room): float
    {
        return null === $room ? $lane : min($lane, max($room / 2.0, $room - $su));
    }

    private function straightConnectionIntersects(OrthogonalConnection $connection, Rect $rect, float $padding): bool
    {
        $segment = $connection->firstSegment();
        if ($segment->isVertical()) {
            $minY = min($segment->start->y, $segment->end->y);
            $maxY = max($segment->start->y, $segment->end->y);

            return $segment->start->x >= $rect->x - $padding
                && $segment->start->x <= $rect->x + $rect->width + $padding
                && $maxY >= $rect->y - $padding
                && $minY <= $rect->y + $rect->height + $padding;
        }

        $minX = min($segment->start->x, $segment->end->x);
        $maxX = max($segment->start->x, $segment->end->x);

        return $segment->start->y >= $rect->y - $padding
            && $segment->start->y <= $rect->y + $rect->height + $padding
            && $maxX >= $rect->x - $padding
            && $minX <= $rect->x + $rect->width + $padding;
    }
}
