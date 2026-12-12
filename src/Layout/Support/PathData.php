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
     * that start at the halo: a dashed line then shows a whole dash on each
     * side of its label, not a dash the halo cuts. One piece, the whole
     * connection, when the halo covers none of it.
     *
     * @return non-empty-list<string>
     */
    public static function around(OrthogonalConnection $connection, ?Rect $halo): array
    {
        if (null === $halo) {
            return [self::connection($connection)];
        }

        /** @var list<array{points: non-empty-list<Point>, fromHalo: bool}> $pieces */
        $pieces = [];
        $current = null;
        $points = $connection->points;
        for ($index = 1, $count = \count($points); $index < $count; ++$index) {
            [$a, $b] = [$points[$index - 1], $points[$index]];
            $inside = self::inside($a, $b, $halo);
            if (null === $inside) {
                $current ??= ['points' => [$a], 'fromHalo' => false];
                $current['points'][] = $b;
                continue;
            }
            [$in, $out] = $inside;
            if ($in > 0.0) {
                $current ??= ['points' => [$a], 'fromHalo' => false];
                $current['points'][] = self::at($a, $b, $in);
            }
            if (null !== $current) {
                // Drawn from the halo, so that its dashes start there.
                $pieces[] = ['points' => $current['fromHalo'] ? $current['points'] : array_reverse($current['points']), 'fromHalo' => true];
            }
            $current = $out < 1.0 ? ['points' => [self::at($a, $b, $out), $b], 'fromHalo' => true] : null;
        }
        if (null !== $current) {
            $pieces[] = $current;
        }

        $paths = [];
        foreach ($pieces as $piece) {
            if (\count($piece['points']) > 1) {
                $paths[] = self::polyline($piece['points']);
            }
        }

        return [] !== $paths ? $paths : [self::connection($connection)];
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
