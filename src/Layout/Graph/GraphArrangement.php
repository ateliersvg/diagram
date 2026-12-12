<?php

declare(strict_types=1);

namespace Atelier\Diagram\Layout\Graph;

use Atelier\Layout\Connection\OrthogonalConnection;
use Atelier\Layout\Geometry\Rect;

/**
 * Where a layered layout put a graph's nodes, edges and clusters.
 *
 * @internal
 */
final readonly class GraphArrangement
{
    /**
     * @param array<string, Rect>        $frames        each node's box, by id
     * @param list<OrthogonalConnection> $connections   one per edge, in order, from frame to frame
     * @param array<string, Rect>        $clusters      each cluster's frame, by id, outermost first
     * @param array<string, Rect>        $clusterTitles each cluster's title, by id
     * @param array<string, int>         $rankOf        each node's rank, in the order drawn along the flow
     * @param int                        $passes        placement passes it took to settle
     */
    public function __construct(
        public float $width,
        public float $height,
        public array $frames,
        public array $connections,
        public array $clusters = [],
        public array $clusterTitles = [],
        public array $rankOf = [],
        public int $passes = 1,
    ) {
    }
}
