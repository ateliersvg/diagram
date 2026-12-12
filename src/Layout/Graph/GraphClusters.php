<?php

declare(strict_types=1);

namespace Atelier\Diagram\Layout\Graph;

/**
 * A graph's clusters (a flowchart's subgraphs, a C4 diagram's boundaries)
 * as a tree, laid out with the nodes rather than drawn around them
 * afterwards.
 *
 * In each rank the members of a cluster sit next to each other, and a
 * cluster keeps its nodes, its child clusters and the room around them
 * clear of every node and cluster that is not part of it.
 *
 * @internal
 */
final readonly class GraphClusters
{
    /** Passes over the ranks before giving up on pushing items apart; each pass only moves items one way. */
    private const int MAX_PASSES = 200;

    /** Sweeps ordered() tries. */
    private const int ORDER_SWEEPS = 4;

    /**
     * @param array<string, list<string>> $paths    clusters each node sits in, outermost first
     * @param array<string, list<string>> $members  every node of each cluster, those of nested clusters included
     * @param array<string, list<string>> $children child clusters of each cluster; '' holds the outermost ones
     * @param array<string, int>          $depths   nesting depth of each cluster
     * @param array<string, string>       $labels   title of each cluster
     */
    private function __construct(
        public array $paths,
        public array $members,
        public array $children,
        public array $depths,
        public array $labels,
    ) {
    }

    /**
     * The clusters of a graph, nested as their parent ids say.
     *
     * A node sits in one cluster, as in Mermaid: the first one to close
     * that lists it, inner subgraphs closing before the ones around them.
     * A later subgraph that lists it again does not get it, and a cluster
     * left with no node is not drawn. Nesting follows the parent ids, not
     * the depths given with them; a parent id closing a loop leaves the
     * subgraph at the top.
     */
    /**
     * @param list<string>                                                                 $nodeIds  every node, in order
     * @param list<array{id: string, label: string, parent: ?string, nodes: list<string>}> $clusters in the order they close
     */
    public static function of(array $nodeIds, array $clusters): self
    {
        $listed = [];
        $labels = [];
        $parentOf = [];
        foreach ($clusters as $cluster) {
            $listed[$cluster['id']] = $cluster['nodes'];
            $labels[$cluster['id']] = $cluster['label'];
            $parentOf[$cluster['id']] = $cluster['parent'];
        }
        $ids = array_map(strval(...), array_keys($listed));
        // A loop of parent ids is cut at its first subgraph; a subgraph
        // whose parents lead into a loop it is not part of keeps its parent.
        foreach ($ids as $id) {
            $seen = [];
            for ($up = $parentOf[$id]; null !== $up && !isset($seen[$up]); $up = $parentOf[$up]) {
                if ($up === $id) {
                    $parentOf[$id] = null;
                    break;
                }
                $seen[$up] = true;
            }
        }
        $children = ['' => []];
        foreach ($ids as $id) {
            $children[$id] ??= [];
            $children[$parentOf[$id] ?? ''][] = $id;
        }

        // Inner subgraphs close first, so they claim their nodes first.
        $owner = [];
        $claim = static function (string $id) use (&$claim, &$owner, $children, $listed): void {
            foreach ($children[$id] as $child) {
                $claim($child);
            }
            foreach ($listed[$id] as $node) {
                $owner[$node] ??= $id;
            }
        };
        foreach ($children[''] as $root) {
            $claim($root);
        }

        $paths = [];
        $members = array_fill_keys($ids, []);
        foreach ($nodeIds as $node) {
            $path = [];
            for ($cluster = $owner[$node] ?? null; null !== $cluster; $cluster = $parentOf[$cluster]) {
                array_unshift($path, $cluster);
                $members[$cluster][] = $node;
            }
            $paths[$node] = $path;
        }

        $members = array_filter($members, static fn (array $nodes): bool => [] !== $nodes);
        $children = array_map(static fn (array $ids): array => array_values(array_filter($ids, static fn (string $id): bool => isset($members[$id]))), array_intersect_key($children, ['' => true] + $members));
        $depths = [];
        foreach ($members as $id => $nodes) {
            $depths[$id] = (int) array_search((string) $id, $paths[$nodes[0]], true);
        }

        return new self($paths, $members, $children, $depths, array_intersect_key($labels, $members));
    }

    /**
     * The clusters holding some of these nodes, each whole, as for one part
     * of a graph whose clusters all fall inside it.
     *
     * @param list<string> $nodeIds
     */
    public function only(array $nodeIds): self
    {
        $paths = array_intersect_key($this->paths, array_flip($nodeIds));
        $kept = [];
        foreach ($paths as $path) {
            foreach ($path as $cluster) {
                $kept[$cluster] = true;
            }
        }
        $children = array_map(static fn (array $ids): array => array_values(array_filter($ids, static fn (string $id): bool => isset($kept[$id]))), array_intersect_key($this->children, ['' => true] + $kept));

        return new self($paths, array_intersect_key($this->members, $kept), $children, array_intersect_key($this->depths, $kept), array_intersect_key($this->labels, $kept));
    }

    /**
     * Clusters, innermost first.
     *
     * @return list<string>
     */
    public function deepestFirst(): array
    {
        $ids = array_map(strval(...), array_keys($this->depths));
        usort($ids, fn (string $a, string $b): int => [$this->depths[$b], $a] <=> [$this->depths[$a], $b]);

        return $ids;
    }

    /**
     * The child of a cluster (or of the whole chart, for '') that holds a
     * node; null when the node sits directly in it.
     */
    public function childHolding(string $container, string $node): ?string
    {
        $path = $this->paths[$node];
        $index = '' === $container ? -1 : (int) array_search($container, $path, true);

        return $path[$index + 1] ?? null;
    }

    public function holdsBoth(string $cluster, string $from, string $to): bool
    {
        return \in_array($cluster, $this->paths[$from], true) && \in_array($cluster, $this->paths[$to], true);
    }

    /**
     * One rank reordered so that the members of each cluster sit next to
     * each other, every cluster where its members are on average.
     *
     * @param list<string> $rank
     *
     * @return list<string>
     */
    public function grouped(array $rank): array
    {
        return $this->groupedIn('', $rank, array_flip($rank));
    }

    /**
     * Ranks reordered to cut what the edges cross, the clusters taken as
     * wholes: a few sweeps move each cluster where the other ends of its
     * edges to the rest of the graph are on average, the same place in
     * every rank it spans, and each node, rank after rank, where its
     * neighbours in the rank the sweep comes from are. The order kept is the one whose edges cross each
     * other and pass over clusters holding neither of their ends the
     * least; the given one when no sweep does better.
     *
     * @param non-empty-list<list<string>>      $ranks each rank's nodes, grouped
     * @param list<array{0: string, 1: string}> $edges
     *
     * @return non-empty-list<list<string>>
     */
    public function ordered(array $ranks, array $edges): array
    {
        if ([] === $this->members) {
            return $ranks;
        }
        $rankOf = [];
        foreach ($ranks as $rank => $ids) {
            foreach ($ids as $id) {
                $rankOf[$id] = $rank;
            }
        }
        $edges = array_values(array_filter($edges, static fn (array $edge): bool => $edge[0] !== $edge[1]));
        // What does not change from sweep to sweep: each node's neighbours
        // and the nodes outside each cluster its edges reach, in edge order.
        $neighbours = [];
        $beyond = array_fill_keys(array_map(strval(...), array_keys($this->members)), []);
        foreach ($edges as [$from, $to]) {
            $neighbours[$from][] = $to;
            $neighbours[$to][] = $from;
            foreach ([[$from, $to], [$to, $from]] as [$near, $far]) {
                foreach (array_diff($this->paths[$near] ?? [], $this->paths[$far] ?? []) as $cluster) {
                    $beyond[$cluster][] = $far;
                }
            }
        }
        $beyond = array_map(array_values(...), $beyond);
        $best = $ranks;
        $bestCost = $this->orderCost($ranks, $edges, $rankOf);
        for ($sweep = 0; $sweep < self::ORDER_SWEEPS && $bestCost > 0; ++$sweep) {
            $position = self::positions($ranks);
            // Clusters take their places from where the sweep starts, so
            // that they keep one order in every rank they span.
            $keys = [];
            foreach ($this->members as $cluster => $nodes) {
                $around = array_map(static fn (string $id): float => $position[$id], $beyond[(string) $cluster]);
                $keys["\0".$cluster] = [] === $around
                    ? array_sum(array_map(static fn (string $id): float => $position[$id], $nodes)) / \count($nodes)
                    : array_sum($around) / \count($around);
            }
            // Nodes follow their neighbours in the rank the sweep comes from.
            $step = 0 === $sweep % 2 ? 1 : -1;
            foreach (1 === $step ? array_keys($ranks) : array_reverse(array_keys($ranks)) as $rank) {
                foreach ($ranks[$rank] as $id) {
                    $around = [];
                    foreach ($neighbours[$id] ?? [] as $far) {
                        if ($rankOf[$far] === $rank - $step) {
                            $around[] = $position[$far];
                        }
                    }
                    $keys[$id] = [] === $around ? $position[$id] : array_sum($around) / \count($around);
                }
                $ranks[$rank] = $this->keyedIn('', $ranks[$rank], $keys, $position);
                $position = array_replace($position, self::positions([$ranks[$rank]]));
            }
            $cost = $this->orderCost($ranks, $edges, $rankOf);
            if ($cost < $bestCost) {
                [$best, $bestCost] = [$ranks, $cost];
            }
        }

        return $best;
    }

    /**
     * Where each node sits in its rank, from 0 to 1.
     *
     * @param array<int, list<string>> $ranks
     *
     * @return array<string, float>
     */
    private static function positions(array $ranks): array
    {
        $position = [];
        foreach ($ranks as $ids) {
            foreach ($ids as $index => $id) {
                $position[$id] = ($index + 0.5) / \count($ids);
            }
        }

        return $position;
    }

    /**
     * One rank's nodes in a container ordered by key: its own nodes by
     * theirs, each child cluster by its own, as a block.
     *
     * @param list<string>         $ids
     * @param array<string, float> $keys     by node, and by cluster after a "\0"
     * @param array<string, float> $position
     *
     * @return list<string>
     */
    private function keyedIn(string $container, array $ids, array $keys, array $position): array
    {
        $blocks = [];
        $byChild = [];
        foreach ($ids as $id) {
            $child = $this->childHolding($container, $id);
            if (null === $child) {
                $blocks[] = [$keys[$id], $position[$id], [$id]];
            } else {
                $byChild[$child][] = $id;
            }
        }
        foreach ($byChild as $child => $members) {
            $blocks[] = [$keys["\0".$child], min(array_map(static fn (string $id): float => $position[$id], $members)), $this->keyedIn((string) $child, $members, $keys, $position)];
        }
        usort($blocks, static fn (array $a, array $b): int => [$a[0], $a[1]] <=> [$b[0], $b[1]]);

        return array_merge(...array_map(static fn (array $block): array => $block[2], $blocks));
    }

    /**
     * What an order costs: each pair of edges between two neighbouring
     * ranks that cross, and twice each edge that passes over a cluster
     * holding neither of its ends, in a rank it runs by.
     *
     * @param list<list<string>>                $ranks
     * @param list<array{0: string, 1: string}> $edges
     * @param array<string, int>                $rankOf
     */
    private function orderCost(array $ranks, array $edges, array $rankOf): int
    {
        $index = [];
        $place = [];
        foreach ($ranks as $ids) {
            foreach ($ids as $at => $id) {
                $index[$id] = $at;
                $place[$id] = ($at + 0.5) / \count($ids);
            }
        }
        $cost = 0;
        // Edges between neighbouring ranks, by the upper rank: two cross
        // when their ends come in opposite orders in the two ranks.
        $between = [];
        foreach ($edges as [$from, $to]) {
            if (1 === abs($rankOf[$from] - $rankOf[$to])) {
                [$upper, $lower] = $rankOf[$from] < $rankOf[$to] ? [$from, $to] : [$to, $from];
                $between[$rankOf[$upper]][] = [$index[$upper], $index[$lower]];
            }
        }
        foreach ($between as $pairs) {
            foreach ($pairs as $a => [$upper, $lower]) {
                for ($b = $a + 1, $count = \count($pairs); $b < $count; ++$b) {
                    if (($upper - $pairs[$b][0]) * ($lower - $pairs[$b][1]) < 0) {
                        ++$cost;
                    }
                }
            }
        }
        // Each cluster's places in each rank, in order.
        $spread = [];
        foreach ($this->members as $cluster => $nodes) {
            foreach ($nodes as $node) {
                $spread[$rankOf[$node]][$cluster][] = $place[$node];
            }
        }
        foreach ($spread as $rank => $clusters) {
            foreach ($clusters as $cluster => $places) {
                sort($places);
                $spread[$rank][$cluster] = $places;
            }
        }
        foreach ($edges as [$from, $to]) {
            [$low, $high] = [min($place[$from], $place[$to]), max($place[$from], $place[$to])];
            $holding = array_flip([...$this->paths[$from] ?? [], ...$this->paths[$to] ?? []]);
            $passed = [];
            for ($rank = min($rankOf[$from], $rankOf[$to]), $last = max($rankOf[$from], $rankOf[$to]); $rank <= $last; ++$rank) {
                foreach ($spread[$rank] ?? [] as $cluster => $places) {
                    if (!isset($holding[$cluster]) && !isset($passed[$cluster]) && self::anyBetween($places, $low, $high)) {
                        $passed[$cluster] = true;
                    }
                }
            }
            $cost += 2 * \count($passed);
        }

        return $cost;
    }

    /**
     * Whether one of the sorted $places lies strictly between $low and $high.
     *
     * @param non-empty-list<float> $places
     */
    private static function anyBetween(array $places, float $low, float $high): bool
    {
        // The first place past $low.
        [$start, $end] = [0, \count($places)];
        while ($start < $end) {
            $middle = intdiv($start + $end, 2);
            if ($places[$middle] > $low) {
                $end = $middle;
            } else {
                $start = $middle + 1;
            }
        }

        return $start < \count($places) && $places[$start] < $high;
    }

    /**
     * First and last rank each cluster spans.
     *
     * @param array<string, int> $rankOf
     *
     * @return array<string, array{0: int, 1: int}>
     */
    public function ranks(array $rankOf): array
    {
        $ranks = [];
        foreach ($this->members as $cluster => $ids) {
            $first = \PHP_INT_MAX;
            $last = 0;
            foreach ($ids as $id) {
                $first = min($first, $rankOf[$id]);
                $last = max($last, $rankOf[$id]);
            }
            $ranks[$cluster] = [$first, $last];
        }

        return $ranks;
    }

    /**
     * Where each cluster spans across the flow, its room included.
     *
     * @param array<string, float>                     $centres node centres across the flow
     * @param array<string, float>                     $sizes   node sizes across the flow
     * @param array<string, array{0: float, 1: float}> $room    room each cluster keeps before and after its contents
     * @param array<string, float>                     $trail   room a node keeps after it for its self-loops
     *
     * @return array<string, array{0: float, 1: float}>
     */
    public function spans(array $centres, array $sizes, array $room, array $trail = []): array
    {
        return $this->spansUnder('', $centres, $sizes, $room, $trail);
    }

    /**
     * Node centres moved so that, in every rank, each cluster's span keeps
     * the gap from the nodes and clusters beside it. Clusters are settled
     * innermost first, then moved as a whole; items only ever move towards
     * the far side, so their order holds.
     *
     * @param list<list<string>>                       $ranks
     * @param array<string, float>                     $centres
     * @param array<string, float>                     $sizes
     * @param array<string, array{0: float, 1: float}> $room
     * @param array<string, float>                     $trail
     *
     * @return array<string, float>
     */
    public function separated(array $ranks, array $centres, array $sizes, array $room, float $gap, array $trail = []): array
    {
        $rankOf = [];
        $own = ['' => []];
        foreach ($ranks as $rank => $ids) {
            foreach ($ids as $id) {
                $rankOf[$id] = $rank;
                $own[$this->paths[$id][\count($this->paths[$id]) - 1] ?? ''][] = $id;
            }
        }
        $clusterRanks = $this->ranks($rankOf);

        foreach ([...$this->deepestFirst(), ''] as $container) {
            $spans = $this->spansUnder($container, $centres, $sizes, $room, $trail);
            // Items of each rank in this container, in order: its own nodes
            // and the child clusters crossing the rank.
            $order = [];
            foreach ($own[$container] ?? [] as $id) {
                $order[$rankOf[$id]][] = [$centres[$id], 1, $id, false];
            }
            foreach ($this->children[$container] as $child) {
                for ($rank = $clusterRanks[$child][0]; $rank <= $clusterRanks[$child][1]; ++$rank) {
                    $order[$rank][] = [($spans[$child][0] + $spans[$child][1]) / 2.0, 0, $child, true];
                }
            }
            foreach ($order as $rank => $items) {
                sort($items);
                $order[$rank] = $items;
            }

            // A child cluster moves as a whole, so its span moves with it.
            for ($pass = 0; $pass < self::MAX_PASSES; ++$pass) {
                $moved = false;
                foreach ($order as $items) {
                    $edge = -\INF;
                    foreach ($items as [, , $id, $isCluster]) {
                        [$low, $high] = $isCluster ? $spans[$id] : [$centres[$id] - $sizes[$id] / 2.0, $centres[$id] + $sizes[$id] / 2.0 + ($trail[$id] ?? 0.0)];
                        $shift = $edge + $gap - $low;
                        if ($shift > 1e-6) {
                            foreach ($isCluster ? $this->members[$id] : [$id] as $member) {
                                $centres[$member] += $shift;
                            }
                            if ($isCluster) {
                                $spans[$id] = [$low + $shift, $high + $shift];
                            }
                            $high += $shift;
                            $moved = true;
                        }
                        $edge = $high;
                    }
                }
                if (!$moved) {
                    break;
                }
            }
        }

        return $centres;
    }

    /**
     * Spans of the clusters inside one (or inside the chart, for ''),
     * innermost first.
     *
     * @param array<string, float>                     $centres
     * @param array<string, float>                     $sizes
     * @param array<string, array{0: float, 1: float}> $room
     * @param array<string, float>                     $trail
     *
     * @return array<string, array{0: float, 1: float}>
     */
    private function spansUnder(string $container, array $centres, array $sizes, array $room, array $trail): array
    {
        $spans = [];
        foreach ($this->children[$container] as $cluster) {
            $spans += $this->spansUnder($cluster, $centres, $sizes, $room, $trail);
            $low = \INF;
            $high = -\INF;
            foreach ($this->members[$cluster] as $id) {
                if ($cluster === $this->paths[$id][\count($this->paths[$id]) - 1]) {
                    $low = min($low, $centres[$id] - $sizes[$id] / 2.0);
                    $high = max($high, $centres[$id] + $sizes[$id] / 2.0 + ($trail[$id] ?? 0.0));
                }
            }
            foreach ($this->children[$cluster] as $child) {
                $low = min($low, $spans[$child][0]);
                $high = max($high, $spans[$child][1]);
            }
            $low -= $room[$cluster][0];
            $high += $room[$cluster][1];
            $spans[$cluster] = [$low, $high];
        }

        return $spans;
    }

    /**
     * @param list<string>       $ids
     * @param array<string, int> $position
     *
     * @return list<string>
     */
    private function groupedIn(string $container, array $ids, array $position): array
    {
        /** @var list<array{0: float, 1: int, 2: list<string>}> $blocks */
        $blocks = [];
        $byChild = [];
        foreach ($ids as $id) {
            $child = $this->childHolding($container, $id);
            if (null === $child) {
                $blocks[] = [(float) $position[$id], $position[$id], [$id]];
            } else {
                $byChild[$child][] = $id;
            }
        }
        foreach ($byChild as $child => $members) {
            $places = array_map(static fn (string $id): int => $position[$id], $members);
            $blocks[] = [array_sum($places) / \count($places), min($places), $this->groupedIn((string) $child, $members, $position)];
        }
        usort($blocks, static fn (array $a, array $b): int => [$a[0], $a[1]] <=> [$b[0], $b[1]]);

        return array_merge(...array_map(static fn (array $block): array => $block[2], $blocks));
    }
}
