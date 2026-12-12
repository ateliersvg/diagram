<?php

declare(strict_types=1);

namespace Atelier\Diagram\Layout\Support;

use Atelier\Diagram\Support\Decimal;
use Atelier\Layout\Connection\OrthogonalConnection;
use Atelier\Layout\Geometry\Point;
use Atelier\Layout\Geometry\Rect;

/**
 * Builds SVG path-data strings with uniformly formatted coordinates.
 *
 * Layout-internal helper shared by the layout engines so every PathNode in
 * a Scene uses the same number format (rounded to 2 decimals, no trailing
 * zeros).
 *
 * @internal
 */
final class PathData
{
    private function __construct()
    {
    }

    /**
     * Formats a path-data number: rounded to 2 decimals, no trailing zeros.
     */
    public static function number(float $value): string
    {
        return Decimal::format($value);
    }

    /**
     * A cubic Bezier segment from (sx, sy) to (tx, ty) with control points
     * (c1x, c1y) and (c2x, c2y).
     */
    public static function cubic(float $sx, float $sy, float $c1x, float $c1y, float $c2x, float $c2y, float $tx, float $ty): string
    {
        return \sprintf(
            'M %s %s C %s %s %s %s %s %s',
            self::number($sx),
            self::number($sy),
            self::number($c1x),
            self::number($c1y),
            self::number($c2x),
            self::number($c2y),
            self::number($tx),
            self::number($ty),
        );
    }

    /**
     * Converts an orthogonal layout connection to SVG path data.
     */
    public static function connection(OrthogonalConnection $connection): string
    {
        return self::polyline($connection->points);
    }

    /**
     * The connection without the stretch under a label's halo, in pieces
     * drawn from the ends of the connection towards the halo: a dashed line
     * then starts on a whole dash at each node, under its marker, and any
     * cut dash goes beside the label. Given the $dashes of the line, [dash,
     * gap], each piece ends on a whole dash: none is cut short beside the
     * label. One piece, the whole connection, when the halo covers none of
     * it.
     *
     * @param array{0: float, 1: float}|null $dashes
     *
     * @return non-empty-list<string>
     */
    public static function around(OrthogonalConnection $connection, ?Rect $halo, ?array $dashes = null): array
    {
        if (null === $halo) {
            return [self::connection($connection)];
        }

        /** @var list<non-empty-list<Point>> $pieces */
        $pieces = [];
        $current = null;
        $points = $connection->points;
        for ($index = 1, $count = \count($points); $index < $count; ++$index) {
            [$a, $b] = [$points[$index - 1], $points[$index]];
            $inside = self::inside($a, $b, $halo);
            if (null === $inside) {
                $current ??= [$a];
                $current[] = $b;
                continue;
            }
            [$in, $out] = $inside;
            if ($in > 0.0) {
                $current ??= [$a];
                $current[] = self::at($a, $b, $in);
            }
            if (null !== $current) {
                $pieces[] = $current;
            }
            $current = $out < 1.0 ? [self::at($a, $b, $out), $b] : null;
        }
        if (null !== $current) {
            // The last piece ends at the target: drawn from there, unless it is the whole line.
            $pieces[] = [] === $pieces && $current[0] === $points[0] ? $current : array_reverse($current);
        }

        $paths = [];
        foreach ($pieces as $piece) {
            if (\count($piece) > 1) {
                $paths[] = self::polyline(null === $dashes || [] === $paths && 1 === \count($pieces) && $piece[0] === $points[0] ? $piece : self::onWholeDash($piece, $dashes));
            }
        }

        return [] !== $paths ? $paths : [self::connection($connection)];
    }

    /**
     * The connection with its jog moved out from under a label's halo: when
     * it runs in three legs and the halo hides the middle one, or all of it
     * but $gap at either end, the jog goes
     * just past the halo, by $gap, where both ends keep $keep of straight
     * line for their markers. One leg then runs on through the label, its
     * two sides in line, and the bend shows. The connection unchanged when
     * there is no such room, or nothing to move.
     */
    public static function jogBeside(OrthogonalConnection $connection, Rect $halo, float $keep, float $gap): OrthogonalConnection
    {
        if (4 !== \count($connection->points)) {
            return $connection;
        }
        [$a, $b, $c, $d] = $connection->points;
        $vertical = abs($a->x - $b->x) < 0.01 && abs($c->x - $d->x) < 0.01;
        if (!$vertical && (abs($a->y - $b->y) >= 0.01 || abs($c->y - $d->y) >= 0.01)) {
            return $connection;
        }
        foreach ([$b, $c] as $bend) {
            if ($bend->x < $halo->x - $gap || $bend->x > $halo->right() + $gap || $bend->y < $halo->y - $gap || $bend->y > $halo->bottom() + $gap) {
                return $connection;
            }
        }
        // Along the legs, and across them.
        $along = static fn (Point $point): float => $vertical ? $point->y : $point->x;
        $across = static fn (Point $point): float => $vertical ? $point->x : $point->y;
        [$low, $high] = $vertical ? [$halo->y, $halo->bottom()] : [$halo->x, $halo->right()];
        [$side, $otherSide] = $vertical ? [$halo->x, $halo->right()] : [$halo->y, $halo->bottom()];
        $sign = $along($d) > $along($a) ? 1.0 : -1.0;
        $best = null;
        // Before the halo, the last leg runs through it; after it, the first.
        foreach ([[$sign > 0 ? $low - $gap : $high + $gap, $across($d)], [$sign > 0 ? $high + $gap : $low - $gap, $across($a)]] as [$jog, $through]) {
            if (($jog - $along($a)) * $sign >= $keep && ($along($d) - $jog) * $sign >= $keep && $through > $side + $gap && $through < $otherSide - $gap
                && (null === $best || abs($jog - $along($b)) < abs($best - $along($b)))) {
                $best = $jog;
            }
        }
        if (null === $best) {
            return $connection;
        }
        $points = $vertical
            ? [$a, new Point($a->x, $best), new Point($d->x, $best), $d]
            : [$a, new Point($best, $a->y), new Point($best, $d->y), $d];

        return new OrthogonalConnection($connection->start, $connection->end, $points, OrthogonalConnection::segmentsForPoints($points), $connection->labelPoint, $connection->tipTangent);
    }

    /**
     * $points, with a bit of a dash at their end cut back to the middle of
     * the gap before it: a line then ends on a dash at least half long, or
     * in a gap, never on a fleck, nor where a round cap would draw the next
     * dash as a dot. As they are when that would reach back past their last
     * bend.
     *
     * @param non-empty-list<Point>     $points
     * @param array{0: float, 1: float} $dashes
     *
     * @return non-empty-list<Point>
     */
    private static function onWholeDash(array $points, array $dashes): array
    {
        [$dash, $gap] = $dashes;
        $length = 0.0;
        for ($index = 1, $count = \count($points); $index < $count; ++$index) {
            $length += hypot($points[$index]->x - $points[$index - 1]->x, $points[$index]->y - $points[$index - 1]->y);
        }
        $over = fmod($length, $dash + $gap);
        $last = $points[\count($points) - 1];
        $before = $points[\count($points) - 2];
        $stretch = hypot($last->x - $before->x, $last->y - $before->y);
        $cut = $over + $gap / 2.0;
        if ($length < $dash || $over >= $dash / 2.0 || $stretch <= $cut) {
            return $points;
        }
        $points[\count($points) - 1] = self::at($last, $before, $cut / $stretch);

        return $points;
    }

    /**
     * The stretch of the segment from $a to $b inside $rect, as fractions
     * of the segment; null when the segment does not cross it.
     *
     * @return array{float, float}|null
     */
    private static function inside(Point $a, Point $b, Rect $rect): ?array
    {
        [$in, $out] = [0.0, 1.0];
        foreach ([[$a->x, $b->x - $a->x, $rect->x, $rect->right()], [$a->y, $b->y - $a->y, $rect->y, $rect->bottom()]] as [$start, $delta, $low, $high]) {
            if (abs($delta) < 1e-9) {
                if ($start <= $low || $start >= $high) {
                    return null;
                }
                continue;
            }
            [$t1, $t2] = [($low - $start) / $delta, ($high - $start) / $delta];
            $in = max($in, min($t1, $t2));
            $out = min($out, max($t1, $t2));
        }

        return $out - $in > 1e-9 ? [$in, $out] : null;
    }

    private static function at(Point $a, Point $b, float $t): Point
    {
        return new Point($a->x + $t * ($b->x - $a->x), $a->y + $t * ($b->y - $a->y));
    }

    /**
     * @param non-empty-list<Point> $points
     */
    private static function polyline(array $points): string
    {
        $commands = [];
        foreach ($points as $index => $point) {
            $commands[] = (0 === $index ? 'M ' : 'L ').self::number($point->x).' '.self::number($point->y);
        }

        return implode(' ', $commands);
    }
}
