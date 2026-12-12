<?php

declare(strict_types=1);

namespace Atelier\Diagram\Layout\Support;

/**
 * The gaps a bent link may run along, cut down to those worth trying.
 *
 * @internal
 */
final class Channels
{
    /**
     * The channels between $a and $b, and the two nearest beyond each: a
     * path along one further out is only longer.
     *
     * @param list<float> $channels
     *
     * @return list<float> in order
     */
    public static function between(array $channels, float $a, float $b): array
    {
        sort($channels);
        [$low, $high] = [min($a, $b), max($a, $b)];
        $before = array_values(array_filter($channels, static fn (float $at): bool => $at < $low));
        $after = array_values(array_filter($channels, static fn (float $at): bool => $at > $high));

        return [
            ...\array_slice($before, -2),
            ...array_values(array_filter($channels, static fn (float $at): bool => $at >= $low && $at <= $high)),
            ...\array_slice($after, 0, 2),
        ];
    }
}
