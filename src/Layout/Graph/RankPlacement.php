<?php

declare(strict_types=1);

namespace Atelier\Diagram\Layout\Graph;

/**
 * Places the nodes of each rank across the flow.
 *
 * Each node keeps its own size. A few sweeps, down the ranks then back up,
 * move every node towards the median of its neighbours on the side the sweep
 * comes from, so a child sits under its parent; nodes keep their order in
 * the rank and at least the gap between them, and the rank lands as close
 * to those medians as that allows. A node that follows another, such as a
 * note beside its state in the next rank, moves towards it on every sweep
 * and once more at the end, without pulling it.
 *
 * @internal
 */
final class RankPlacement
{
    /** Down, up, then down again: the last sweep settles children under parents. */
    private const array SWEEPS = [1, -1, 1];

    /** How much a follower counts against the other nodes of its rank. */
    private const float FOLLOWER_WEIGHT = 0.01;

    /**
     * @param list<list<string>>                $ranks   node ids, rank by rank, in order across the flow
     * @param array<string, float>              $sizes   size of each node across the flow
     * @param list<array{0: string, 1: string}> $edges   [from id, to id]
     * @param array<string, float>              $trail   room a node keeps after it, beyond the gap, for its self-loops
     * @param array<string, string>             $leaders the node each follower keeps to, by follower, in another rank
     * @param array<int, list<int>>             $stand   by edge, the ends (0, 1) that stand for a cluster: the edge does not pull them
     * @param array<string, string>             $groups  the innermost cluster of each node in one
     *
     * @return array<string, float> centre of each node across the flow; the nearest edge of any node is at 0
     */
    public static function centres(array $ranks, array $sizes, array $edges, float $gap, array $trail = [], array $leaders = [], array $stand = [], array $groups = []): array
    {
        $rankOf = [];
        foreach ($ranks as $rank => $ids) {
            foreach ($ids as $id) {
                $rankOf[$id] = $rank;
            }
        }

        /** @var array<string, list<string>> $neighbours */
        $neighbours = [];
        foreach ($edges as $index => [$from, $to]) {
            if ($rankOf[$from] !== $rankOf[$to] && ($leaders[$from] ?? null) !== $to && ($leaders[$to] ?? null) !== $from) {
                if (!\in_array(0, $stand[$index] ?? [], true)) {
                    $neighbours[$from][] = $to;
                }
                if (!\in_array(1, $stand[$index] ?? [], true)) {
                    $neighbours[$to][] = $from;
                }
            }
        }

        $centre = [];
        foreach ($ranks as $ids) {
            $centre = array_replace($centre, self::packed($ids, array_fill_keys($ids, 0.0), $sizes, $gap, $trail, $leaders));
        }

        foreach (self::SWEEPS as $step) {
            foreach (1 === $step ? $ranks : array_reverse($ranks, true) as $rank => $ids) {
                $desired = [];
                foreach ($ids as $id) {
                    $around = [];
                    $mates = [];
                    foreach ($neighbours[$id] ?? [] as $other) {
                        if (($rankOf[$other] - $rank) * $step < 0) {
                            $around[] = $centre[$other];
                            if (isset($groups[$id]) && ($groups[$other] ?? null) === $groups[$id]) {
                                $mates[] = $centre[$other];
                            }
                        }
                    }
                    // In a cluster, a node lines up with the nodes of its own.
                    $around = [] === $mates ? $around : $mates;
                    $desired[$id] = isset($leaders[$id]) ? $centre[$leaders[$id]] : ([] === $around ? $centre[$id] : self::median($around));
                }
                $centre = array_replace($centre, self::packed($ids, $desired, $sizes, $gap, $trail, $leaders));
            }
        }
        // The last sweep may have moved a leader: its followers go after it.
        foreach ($ranks as $ids) {
            if ([] !== array_intersect_key($leaders, array_flip($ids))) {
                $desired = [];
                foreach ($ids as $id) {
                    $desired[$id] = isset($leaders[$id]) ? $centre[$leaders[$id]] : $centre[$id];
                }
                $centre = array_replace($centre, self::packed($ids, $desired, $sizes, $gap, $trail, $leaders));
            }
        }

        $start = \INF;
        foreach ($centre as $id => $value) {
            $start = min($start, $value - $sizes[$id] / 2.0);
        }

        return array_map(static fn (float $value): float => $value - $start, $centre);
    }

    /**
     * Centres for one rank, in order and at least the gap apart, as close to
     * the desired ones as possible (least squares, by pooling neighbours
     * that would otherwise overlap). A follower weighs little in a pool: it
     * is the one pushed aside.
     *
     * @param list<string>          $ids
     * @param array<string, float>  $desired
     * @param array<string, float>  $sizes
     * @param array<string, float>  $trail
     * @param array<string, string> $leaders
     *
     * @return array<string, float>
     */
    private static function packed(array $ids, array $desired, array $sizes, float $gap, array $trail, array $leaders): array
    {
        $offsets = [];
        $offset = 0.0;
        $previous = null;
        foreach ($ids as $id) {
            if (null !== $previous) {
                $offset += ($sizes[$previous] + $sizes[$id]) / 2.0 + $gap + ($trail[$previous] ?? 0.0);
            }
            $offsets[$id] = $offset;
            $previous = $id;
        }

        /** @var list<array{0: float, 1: float, 2: int}> $blocks weighted sum of desired shifts, weight, node count */
        $blocks = [];
        foreach ($ids as $id) {
            $weight = isset($leaders[$id]) ? self::FOLLOWER_WEIGHT : 1.0;
            $block = [$weight * ($desired[$id] - $offsets[$id]), $weight, 1];
            while ([] !== $blocks) {
                $last = $blocks[\count($blocks) - 1];
                if ($last[0] / $last[1] <= $block[0] / $block[1]) {
                    break;
                }
                array_pop($blocks);
                $block = [$last[0] + $block[0], $last[1] + $block[1], $last[2] + $block[2]];
            }
            $blocks[] = $block;
        }

        $centres = [];
        $index = 0;
        foreach ($blocks as [$sum, $weight, $count]) {
            for ($member = 0; $member < $count; ++$member) {
                $id = $ids[$index++];
                $centres[$id] = $offsets[$id] + $sum / $weight;
            }
        }

        return $centres;
    }

    /**
     * @param non-empty-list<float> $values
     */
    private static function median(array $values): float
    {
        sort($values);
        $count = \count($values);
        $middle = intdiv($count, 2);

        return 0 === $count % 2 ? ($values[$middle - 1] + $values[$middle]) / 2.0 : $values[$middle];
    }
}
