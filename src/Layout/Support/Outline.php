<?php

declare(strict_types=1);

namespace Atelier\Diagram\Layout\Support;

use Atelier\Layout\Connection\OrthogonalConnection;
use Atelier\Layout\Connection\Port;
use Atelier\Layout\Connection\PortSide;
use Atelier\Layout\Geometry\Point;
use Atelier\Layout\Geometry\Rect;

/**
 * Where an edge routed to a node's frame meets the outline of the shape
 * drawn in it: a diamond, a circle or a rounded end lies inside its frame
 * away from the middle of a side, and an edge stopping on the frame there
 * would stop short of the shape.
 *
 * @internal
 */
final class Outline
{
    /**
     * The same connection with each end moved in from its node's frame to
     * the shape's outline, along the leg that reaches it.
     *
     * @param (\Closure(Port): float)|null $from how far inside the frame the outline lies at the start; null keeps the start
     * @param (\Closure(Port): float)|null $to   the same at the end
     */
    public static function clipped(OrthogonalConnection $connection, ?\Closure $from, ?\Closure $to): OrthogonalConnection
    {
        $start = null === $from ? $connection->start->point : self::moved($connection->start, $from($connection->start));
        $end = null === $to ? $connection->end->point : self::moved($connection->end, $to($connection->end));
        $points = [$start, ...\array_slice($connection->points, 1, -1), $end];

        return new OrthogonalConnection(
            new Port($start, $connection->start->side),
            new Port($end, $connection->end->side),
            $points,
            OrthogonalConnection::segmentsForPoints($points),
            $connection->labelPoint,
            $connection->tipTangent,
        );
    }

    /**
     * Half the side a port is on, half the frame across it, how far the
     * port is off the side's middle (at most half the side), and whether
     * the side is the top or the bottom.
     *
     * @return array{0: float, 1: float, 2: float, 3: bool}
     */
    public static function measured(Port $port, Rect $frame): array
    {
        $vertical = PortSide::Top === $port->side || PortSide::Bottom === $port->side;
        [$half, $depth, $offset] = $vertical
            ? [$frame->width / 2.0, $frame->height / 2.0, abs($port->point->x - $frame->x - $frame->width / 2.0)]
            : [$frame->height / 2.0, $frame->width / 2.0, abs($port->point->y - $frame->y - $frame->height / 2.0)];

        return [$half, $depth, min($offset, $half), $vertical];
    }

    /**
     * How far inside the frame a diamond touching its four sides lies at
     * the port.
     */
    public static function diamond(Port $port, Rect $frame): float
    {
        [$half, $depth, $offset] = self::measured($port, $frame);

        return $depth * $offset / $half;
    }

    /**
     * How far inside the frame the largest circle centred in it lies at
     * the port.
     */
    public static function circle(Port $port, Rect $frame): float
    {
        [, $depth, $offset] = self::measured($port, $frame);
        $radius = min($frame->width, $frame->height) / 2.0;

        return $depth - $radius + self::arc($radius, min($offset, $radius));
    }

    /**
     * How far a circular arc of the given radius lies inside the line it
     * touches, at the given distance from the touching point.
     */
    public static function arc(float $radius, float $offset): float
    {
        return $radius - sqrt(max(0.0, $radius * $radius - $offset * $offset));
    }

    /**
     * How far an ellipse with the given radii lies inside the line its
     * $ry side touches, at the given distance from the touching point.
     */
    public static function ellipse(float $rx, float $ry, float $offset): float
    {
        return $ry * (1.0 - sqrt(max(0.0, 1.0 - ($offset / $rx) ** 2)));
    }

    private static function moved(Port $port, float $inset): Point
    {
        return match ($port->side) {
            PortSide::Top => new Point($port->point->x, $port->point->y + $inset),
            PortSide::Bottom => new Point($port->point->x, $port->point->y - $inset),
            PortSide::Left => new Point($port->point->x + $inset, $port->point->y),
            PortSide::Right => new Point($port->point->x - $inset, $port->point->y),
        };
    }
}
