<?php

declare(strict_types=1);

namespace Atelier\Diagram\Layout\Support;

/**
 * Layered (Sugiyama-style) arrangement of a directed graph.
 *
 * Back edges are found by depth-first search, ranks come from longest-path
 * layering over the remaining edges, each source then pulled down next to
 * its nearest successor, and each layer is ordered by a few
 * barycenter sweeps. Vertex declaration order breaks every tie, so the same
 * input always yields the same arrangement.
 */
final readonly class LayeredGraph
{
    private const int ORDERING_SWEEPS = 3;

    /**
     * @param array<int, int>       $rank      vertex index => rank
     * @param array<int, list<int>> $layers    rank => ordered vertex indexes
     * @param array<int, true>      $backEdges set of edge indexes that close a cycle
     */
    private function __construct(
        public array $rank,
        public array $layers,
        public array $backEdges,
    ) {
    }

    /**
     * @param int<0, max>                            $count vertex count; vertices are 0..count-1
     * @param array<int, array{0: int, 1: int, ...}> $edges [from, to] pairs, self-loops excluded
     */
    public static function of(int $count, array $edges): self
    {
        $backEdges = self::findBackEdges($count, $edges);
        $rank = self::assignRanks($count, $edges, $backEdges);

        return new self($rank, self::orderLayers($count, $edges, $rank), $backEdges);
    }

    /**
     * Same arrangement with the rank order flipped, for bottom-to-top and
     * right-to-left flows.
     */
    public function reversed(): self
    {
        $last = [] === $this->layers ? 0 : max(array_keys($this->layers));

        $rank = [];
        foreach ($this->rank as $vertex => $value) {
            $rank[$vertex] = $last - $value;
        }

        $layers = [];
        foreach ($this->layers as $value => $layer) {
            $layers[$last - $value] = $layer;
        }
        ksort($layers);

        return new self($rank, $layers, $this->backEdges);
    }

    /**
     * Source vertices are visited first, then any vertex left on a pure cycle.
     *
     * @param array<int, array{0: int, 1: int, ...}> $edges
     *
     * @return array<int, true>
     */
    private static function findBackEdges(int $count, array $edges): array
    {
        $out = array_fill(0, $count, []);
        $inDegree = array_fill(0, $count, 0);
        foreach ($edges as $e => $edge) {
            $out[$edge[0]][] = $e;
            ++$inDegree[$edge[1]];
        }

        $color = array_fill(0, $count, 0);
        $back = [];
        // Depth first, on a stack of its own rather than PHP's: a long
        // chain would pass PHP's (or Xdebug's) nesting limit. Each entry is
        // a vertex and the next of its out-edges to follow.
        $visit = static function (int $root) use (&$color, &$back, $out, $edges): void {
            $color[$root] = 1;
            $stack = [[$root, 0]];
            while ([] !== $stack) {
                $top = \count($stack) - 1;
                [$u, $next] = $stack[$top];
                if (!isset($out[$u][$next])) {
                    $color[$u] = 2;
                    array_pop($stack);
                    continue;
                }
                $stack[$top][1] = $next + 1;
                $e = $out[$u][$next];
                $v = $edges[$e][1];
                if (1 === $color[$v]) {
                    $back[$e] = true;
                } elseif (0 === $color[$v]) {
                    $color[$v] = 1;
                    $stack[] = [$v, 0];
                }
            }
        };

        for ($i = 0; $i < $count; ++$i) {
            if (0 === $inDegree[$i] && 0 === $color[$i]) {
                $visit($i);
            }
        }
        for ($i = 0; $i < $count; ++$i) {
            if (0 === $color[$i]) {
                $visit($i);
            }
        }

        return $back;
    }

    /**
     * @param array<int, array{0: int, 1: int, ...}> $edges
     * @param array<int, true>                       $back
     *
     * @return array<int, int>
     */
    private static function assignRanks(int $count, array $edges, array $back): array
    {
        $out = array_fill(0, $count, []);
        $inDegree = array_fill(0, $count, 0);
        foreach ($edges as $e => $edge) {
            if (isset($back[$e])) {
                continue;
            }
            $out[$edge[0]][] = $edge[1];
            ++$inDegree[$edge[1]];
        }

        $rank = array_fill(0, $count, 0);
        $ready = [];
        for ($i = 0; $i < $count; ++$i) {
            if (0 === $inDegree[$i]) {
                $ready[] = $i;
            }
        }
        $sources = $ready;
        while ([] !== $ready) {
            $u = array_shift($ready);
            foreach ($out[$u] as $v) {
                $rank[$v] = max($rank[$v], $rank[$u] + 1);
                if (0 === --$inDegree[$v]) {
                    $ready[] = $v;
                }
            }
        }

        // A source sits just above its nearest successor rather than at the
        // top, so its edges stay short. Its successors do not move, so one
        // pass settles every source.
        foreach ($sources as $u) {
            if ([] !== $out[$u]) {
                $rank[$u] = min(array_map(static fn (int $v): int => $rank[$v], $out[$u])) - 1;
            }
        }

        return $rank;
    }

    /**
     * @param array<int, array{0: int, 1: int, ...}> $edges
     * @param array<int, int>                        $rank
     *
     * @return array<int, list<int>>
     */
    private static function orderLayers(int $count, array $edges, array $rank): array
    {
        $layers = [];
        for ($i = 0; $i < $count; ++$i) {
            $layers[$rank[$i]][] = $i;
        }
        ksort($layers);

        $neighbors = array_fill(0, $count, []);
        foreach ($edges as $edge) {
            $neighbors[$edge[0]][] = $edge[1];
            $neighbors[$edge[1]][] = $edge[0];
        }

        $rankKeys = array_keys($layers);
        for ($sweep = 0; $sweep < self::ORDERING_SWEEPS; ++$sweep) {
            foreach ([1, -1] as $step) {
                $ranks = 1 === $step ? $rankKeys : array_reverse($rankKeys);
                foreach ($ranks as $r) {
                    $adjacent = $r - $step;
                    if (!isset($layers[$adjacent])) {
                        continue;
                    }
                    $position = array_flip($layers[$adjacent]);
                    $current = array_flip($layers[$r]);
                    usort($layers[$r], static function (int $a, int $b) use ($neighbors, $position, $current): int {
                        $bary = static function (int $vertex) use ($neighbors, $position, $current): float {
                            $sum = 0.0;
                            $n = 0;
                            foreach ($neighbors[$vertex] as $other) {
                                if (isset($position[$other])) {
                                    $sum += (float) $position[$other];
                                    ++$n;
                                }
                            }

                            return $n > 0 ? $sum / $n : (float) $current[$vertex];
                        };

                        return $bary($a) <=> $bary($b);
                    });
                }
            }
        }

        return $layers;
    }
}
