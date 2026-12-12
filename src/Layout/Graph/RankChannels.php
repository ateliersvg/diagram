<?php

declare(strict_types=1);

namespace Atelier\Diagram\Layout\Graph;

/**
 * Where an edge that skips ranks can run beside them: across the flow,
 * clear of the nodes of the ranks it skips, of the clusters it does not
 * enter and of the channels taken before it.
 *
 * The ranks form a segment tree: each part of it keeps what blocks any of
 * its ranks as sorted spans, merged where they overlap. The ranks an edge
 * skips are covered by a logarithmic number of parts, so finding what
 * blocks a point takes a binary search in each, and a search walks out
 * from the ideal point one merged span at a time.
 *
 * @internal
 */
final class RankChannels
{
    /** Binary searches made, counted to keep the search's cost in check. */
    public int $probes = 0;

    private int $leaves = 1;

    /**
     * Nodes of the ranks under each part of the tree, merged.
     *
     * @var array<int, list<array{0: float, 1: float}>>
     */
    private array $nodes = [];

    /**
     * Channels through the ranks under each part, with the room they keep,
     * merged: the channels beside a busy rank pile up into one span.
     *
     * @var array<int, list<array{0: float, 1: float}>>
     */
    private array $channels = [];

    /**
     * @param int                                                                     $ranks    how many ranks the chart has
     * @param array<int, list<array{0: float, 1: float}>>                             $nodes    each rank's nodes, as spans across the flow
     * @param list<array{0: float, 1: float, 2: int, 3: int, 4: array<string, true>}> $clusters where each cluster spans across the flow, its first and last rank, its nodes
     * @param float                                                                   $pitch    room kept on each side of a channel
     */
    public function __construct(int $ranks, array $nodes, private readonly array $clusters, private readonly float $pitch)
    {
        while ($this->leaves < $ranks) {
            $this->leaves *= 2;
        }
        foreach ($nodes as $rank => $spans) {
            $this->nodes[$this->leaves + $rank] = self::merged($spans);
        }
        for ($part = $this->leaves - 1; $part >= 1; --$part) {
            $this->nodes[$part] = self::merged([...$this->nodes[2 * $part] ?? [], ...$this->nodes[2 * $part + 1] ?? []]);
        }
    }

    /**
     * The free point nearest to the ideal one for a channel through ranks
     * $low to $high, kept $margin from the nodes and clusters and $half
     * plus the pitch from other channels; of two free points within a
     * pixel of each other, the one further along.
     */
    public function nearest(float $ideal, int $low, int $high, float $margin, float $half, string $from, string $to): float
    {
        $lists = [];
        foreach ($this->parts($low, $high) as $part) {
            $lists[] = [$this->nodes[$part] ?? [], $margin];
            $lists[] = [$this->channels[$part] ?? [], $half];
        }
        $clusters = [];
        foreach ($this->clusters as [$start, $end, $first, $last, $members]) {
            if ($first <= $high && $last >= $low && !(isset($members[$from]) && isset($members[$to]))) {
                $clusters[] = [$start - $margin, $end + $margin];
            }
        }
        $lists[] = [self::merged($clusters), 0.0];

        $right = $ideal;
        while (null !== $span = $this->blocking($right, $lists, true)) {
            $right = $span;
        }
        if ($right === $ideal) {
            return $ideal;
        }
        $left = $ideal;
        while (null !== $span = $this->blocking($left, $lists, false)) {
            $left = $span;
        }

        return $right - $ideal <= $ideal - $left + 1.0 ? $right : $left;
    }

    /**
     * Takes a channel at $at through ranks $low to $high, with room $half
     * on each side for its label.
     */
    public function claim(float $at, int $low, int $high, float $half): void
    {
        $span = [$at - $half - $this->pitch, $at + $half + $this->pitch];
        $parts = [];
        for ($rank = $low; $rank <= $high; ++$rank) {
            for ($part = $this->leaves + $rank; $part >= 1 && !isset($parts[$part]); $part = intdiv($part, 2)) {
                $parts[$part] = true;
            }
        }
        foreach (array_keys($parts) as $part) {
            $this->channels[$part] = self::joined($this->channels[$part] ?? [], $span);
        }
    }

    /**
     * Parts of the tree that together cover ranks $low to $high.
     *
     * @return list<int>
     */
    private function parts(int $low, int $high): array
    {
        $parts = [];
        for ([$left, $right] = [$low + $this->leaves, $high + $this->leaves + 1]; $left < $right; [$left, $right] = [intdiv($left, 2), intdiv($right, 2)]) {
            if (1 === $left % 2) {
                $parts[] = $left++;
            }
            if (1 === $right % 2) {
                $parts[] = --$right;
            }
        }

        return $parts;
    }

    /**
     * Where the walk goes on when a span holds the point strictly inside
     * it: the furthest end, that way, of the spans that hold it; null when
     * the point is free.
     *
     * @param list<array{0: list<array{0: float, 1: float}>, 1: float}> $lists merged spans, and how much to widen them
     */
    private function blocking(float $at, array $lists, bool $onwards): ?float
    {
        $next = null;
        foreach ($lists as [$spans, $widen]) {
            // Spans in one list do not overlap, so only the last one
            // starting before the point, widened, can hold it.
            ++$this->probes;
            [$low, $high] = [0, \count($spans)];
            while ($low < $high) {
                $middle = intdiv($low + $high, 2);
                if ($spans[$middle][0] - $widen < $at) {
                    $low = $middle + 1;
                } else {
                    $high = $middle;
                }
            }
            if ($low > 0 && $at > $spans[$low - 1][0] - $widen + 1e-6 && $at < $spans[$low - 1][1] + $widen - 1e-6) {
                $end = $onwards ? $spans[$low - 1][1] + $widen : $spans[$low - 1][0] - $widen;
                $next = null === $next ? $end : ($onwards ? max($next, $end) : min($next, $end));
            }
        }

        return $next;
    }

    /**
     * Spans sorted, those that overlap joined; spans that only touch stay
     * apart, as the point they share is free.
     *
     * @param list<array{0: float, 1: float}> $spans
     *
     * @return list<array{0: float, 1: float}>
     */
    private static function merged(array $spans): array
    {
        sort($spans);
        $merged = [];
        $current = null;
        foreach ($spans as [$start, $end]) {
            if (null !== $current && $start < $current[1] - 1e-6) {
                $current = [$current[0], max($current[1], $end)];
                continue;
            }
            if (null !== $current) {
                $merged[] = $current;
            }
            $current = [$start, $end];
        }
        if (null !== $current) {
            $merged[] = $current;
        }

        return $merged;
    }

    /**
     * Merged spans with one more joined in.
     *
     * @param list<array{0: float, 1: float}> $spans
     * @param array{0: float, 1: float}       $span
     *
     * @return list<array{0: float, 1: float}>
     */
    private static function joined(array $spans, array $span): array
    {
        [$low, $high] = [0, \count($spans)];
        while ($low < $high) {
            $middle = intdiv($low + $high, 2);
            if ($spans[$middle][1] <= $span[0] + 1e-6) {
                $low = $middle + 1;
            } else {
                $high = $middle;
            }
        }
        // From $low on, spans end past the new one's start: those that
        // also start before its end overlap it.
        $count = 0;
        while ($low + $count < \count($spans) && $spans[$low + $count][0] < $span[1] - 1e-6) {
            $span = [min($span[0], $spans[$low + $count][0]), max($span[1], $spans[$low + $count][1])];
            ++$count;
        }
        array_splice($spans, $low, $count, [$span]);

        return $spans;
    }
}
