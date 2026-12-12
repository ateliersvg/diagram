<?php

declare(strict_types=1);

namespace Atelier\Diagram\Layout\Graph;

use Atelier\Diagram\Model\Direction;
use Atelier\Layout\Geometry\Size;

/**
 * What a layered layout needs to know of a graph: the size of each node,
 * the edges, the room their labels take and the clusters around the nodes.
 *
 * @internal
 */
final readonly class Graph
{
    /**
     * @param array<string, Size>               $sizes       each node's size, by id, in order
     * @param list<array{0: string, 1: string}> $edges       [from id, to id]
     * @param array<int, Size>                  $labels      room each edge's label takes, by edge
     * @param array<string, Size>               $titles      room each cluster's title takes, by cluster
     * @param list<list<string>>|null           $layers      node ids rank by rank, when the diagram sets them; ranked from the edges otherwise
     * @param float                             $nodeGap     room between two nodes of a rank
     * @param float                             $rankGap     room between two ranks, at least
     * @param float                             $portPitch   largest spacing between two ports on one side, in spacing units: wide markers want more
     * @param float                             $stub        how far an edge runs straight out of a rank before it bends: long end markers want it
     * @param list<array{0: string, 1: string}> $attached    pairs of nodes drawn as one, such as a note beside its state: in one rank, they stay together, and no edge runs between them; in two, the first keeps level with the second
     * @param array<int, list<int>>             $clusterEnds by edge, the ends (0 for the source, 1 for the target) that stand for a cluster the edge ends on, rather than for the node given
     */
    public function __construct(
        public array $sizes,
        public array $edges,
        public Direction $direction = Direction::TopToBottom,
        public array $labels = [],
        public ?GraphClusters $clusters = null,
        public array $titles = [],
        public ?array $layers = null,
        public float $nodeGap = 24.0,
        public float $rankGap = 56.0,
        public float $portPitch = GraphRouter::PORT_PITCH,
        public float $stub = 0.0,
        public array $attached = [],
        public array $clusterEnds = [],
    ) {
    }
}
