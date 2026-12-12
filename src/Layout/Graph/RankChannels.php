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
 * from the ideal point one merged span at a time. A list keeps the starts
 * and the ends of its spans in two lists of numbers, a third of the memory
 * of a list of pairs.
 *
 * @internal
 */
final class RankChannels
{
    /** Binary searches made, counted to keep the search's cost in check. */
    public int $probes = 0;

    private int $leaves = 1;

    /**
     * Nodes of the ranks under each part of the tree, merged: starts, ends.
     *
     * @var array<int, array{0: list<float>, 1: list<float>}>
     */
    private array $nodes = [];

    /**
     * Channels through the ranks under each part, with the room they keep,
     * merged: the channels beside a busy rank pile up into one span.
     *
     * @var array<int, array{0: list<float>, 1: list<float>}>
     */
    private array $channels = [];

    /**
     * Channels claimed since a part was last searched, not merged yet: a
     * part takes them in one sort when a search needs it. Every part a
     * claim reaches shares the one span.
     *
     * @var array<int, list<array{0: float, 1: float}>>
     */
    private array $pending = [];

    /**
     * @param int                                                                     $ranks    how many ranks the chart has
     * @param array<int, list<array{0: float, 1: float}>>                             $nodes    each rank's nodes, as spans across the flow
     * @param list<array{0: float, 1: float, 2: int, 3: int, 4: array<string, true>}> $clusters where each cluster spans across the flow, its first and last rank, its nodes
     * @param float                                                                   $pitch    room kept on each side of a channel
     */
    public function __construct(private readonly int $ranks, array $nodes, private readonly array $clusters, private readonly float $pitch)
    {
        while ($this->leaves < $ranks) {
            $this->leaves *= 2;
        }
        foreach ($nodes as $rank => $spans) {
            $this->nodes[$this->leaves + $rank] = self::merged(array_column($spans, 0), array_column($spans, 1));
        }
        for ($part = $this->leaves - 1; $part >= 1; --$part) {
            [$left, $right] = [$this->nodes[2 * $part] ?? [[], []], $this->nodes[2 * $part + 1] ?? [[], []]];
            $this->nodes[$part] = self::merged([...$left[0], ...$right[0]], [...$left[1], ...$right[1]]);
        }
    }

    /**
     * The free point nearest to the ideal one for a channel through ranks
     * $low to $high, kept $margin from the nodes and clusters and the
     * pitch from other channels, and $margin from the $beside spans as
     * well; of two free points within a pixel of each other, the one
     * further along. Through the ranks its label lies across, $label, it
     * keeps $half more from other channels, and at least $half from the
     * nodes; without them, $half more from other channels through all its
     * ranks.
     *
     * @param list<array{0: float, 1: float}> $beside other spans to keep clear of, such as the nodes of the ranks next to the channel
     * @param array{0: int, 1: int}|null      $label  first and last rank the label lies across
     */
    public function nearest(float $ideal, int $low, int $high, float $margin, float $half, string $from, string $to, array $beside = [], ?array $label = null): float
    {
        $lists = [];
        $passes = null === $label ? [[$low, $high, $margin, $half]] : [[$low, $high, $margin, 0.0], [$label[0], $label[1], max($margin, $half), $half]];
        foreach ($passes as [$first, $last, $fromNodes, $fromChannels]) {
            foreach ($this->parts($first, $last) as $part) {
                $lists[] = [$this->nodes[$part] ?? [[], []], $fromNodes];
                $lists[] = [$this->taken($part), $fromChannels];
            }
        }
        $clusters = [];
        foreach ($this->clusters as [$start, $end, $first, $last, $members]) {
            if ($first <= $high && $last >= $low && !(isset($members[$from]) && isset($members[$to]))) {
                $clusters[] = [$start - $margin, $end + $margin];
            }
        }
        $lists[] = [self::merged(array_column($clusters, 0), array_column($clusters, 1)), 0.0];
        $lists[] = [self::merged(array_column($beside, 0), array_column($beside, 1)), $margin];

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
     * on each side for its label through the ranks the label lies across,
     * $label, or all of them. The channel holds the ranks on either side
     * as well: its legs run there, into the gaps up to its ends.
     *
     * @param array{0: int, 1: int}|null $label first and last rank the label lies across
     */
    public function claim(float $at, int $low, int $high, float $half, ?array $label = null): void
    {
        $passes = [[max(0, $low - 1), min($this->ranks - 1, $high + 1), null === $label ? $half : 0.0], ...(null === $label ? [] : [[$label[0], $label[1], $half]])];
        foreach ($passes as [$first, $last, $room]) {
            $span = [$at - $room - $this->pitch, $at + $room + $this->pitch];
            $parts = [];
            for ($rank = $first; $rank <= $last; ++$rank) {
                for ($part = $this->leaves + $rank; $part >= 1 && !isset($parts[$part]); $part = intdiv($part, 2)) {
                    $parts[$part] = true;
                }
            }
            foreach (array_keys($parts) as $part) {
                $this->pending[$part][] = $span;
            }
        }
    }

    /**
     * The channels a part keeps, merged with those claimed since.
     *
     * @return array{0: list<float>, 1: list<float>}
     */
    private function taken(int $part): array
    {
        if (isset($this->pending[$part])) {
            $taken = $this->channels[$part] ?? [[], []];
            $this->channels[$part] = self::merged([...$taken[0], ...array_column($this->pending[$part], 0)], [...$taken[1], ...array_column($this->pending[$part], 1)]);
            unset($this->pending[$part]);
        }

        return $this->channels[$part] ?? [[], []];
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
     * @param list<array{0: array{0: list<float>, 1: list<float>}, 1: float}> $lists merged spans, starts then ends, and how much to widen them
     */
    private function blocking(float $at, array $lists, bool $onwards): ?float
    {
        $next = null;
        foreach ($lists as [[$starts, $ends], $widen]) {
            // Spans in one list do not overlap, so only the last one
            // starting before the point, widened, can hold it.
            ++$this->probes;
            [$low, $high] = [0, \count($starts)];
            while ($low < $high) {
                $middle = intdiv($low + $high, 2);
                if ($starts[$middle] - $widen < $at) {
                    $low = $middle + 1;
                } else {
                    $high = $middle;
                }
            }
            if ($low > 0 && $at > $starts[$low - 1] - $widen + 1e-6 && $at < $ends[$low - 1] + $widen - 1e-6) {
                $end = $onwards ? $ends[$low - 1] + $widen : $starts[$low - 1] - $widen;
                $next = null === $next ? $end : ($onwards ? max($next, $end) : min($next, $end));
            }
        }

        return $next;
    }

    /**
     * Spans sorted, those that overlap joined; spans that only touch stay
     * apart, as the point they share is free.
     *
     * @param list<float> $starts
     * @param list<float> $ends   the end of each span, in the order of $starts
     *
     * @return array{0: list<float>, 1: list<float>} starts, ends
     */
    private static function merged(array $starts, array $ends): array
    {
        array_multisort($starts, $ends);
        [$mergedStarts, $mergedEnds] = [[], []];
        $last = -1;
        foreach ($starts as $k => $start) {
            if ($last >= 0 && $start < $mergedEnds[$last] - 1e-6) {
                $mergedEnds[$last] = max($mergedEnds[$last], $ends[$k]);
                continue;
            }
            $mergedStarts[] = $start;
            $mergedEnds[] = $ends[$k];
            ++$last;
        }

        return [$mergedStarts, array_values($mergedEnds)];
    }
}
