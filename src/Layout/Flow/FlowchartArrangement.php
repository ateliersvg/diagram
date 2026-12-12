<?php

declare(strict_types=1);

namespace Atelier\Diagram\Layout\Flow;

use Atelier\Diagram\Flow\FlowNode;
use Atelier\Diagram\Layout\Support\LabelLines;
use Atelier\Diagram\Scene\NodeInterface;
use Atelier\Layout\Connection\OrthogonalConnection;
use Atelier\Layout\Geometry\Rect;

/**
 * Where a flowchart's nodes and edges go: the geometry the drawing is made of.
 *
 * @internal
 */
final readonly class FlowchartArrangement
{
    /**
     * @param array<string, Rect>             $frames        each node's box, by id
     * @param list<OrthogonalConnection>      $connections   one per edge, in the flowchart's order, ending on the shapes' outlines
     * @param array<string, Rect>             $clusters      each subgraph's frame, by id, outermost first
     * @param array<string, Rect>             $clusterTitles each subgraph's title, by id
     * @param array<int, list<NodeInterface>> $labels        each edge label's halo and text, by edge
     * @param array<int, Rect>                $labelFrames   each edge label's halo, by edge
     * @param int                             $passes        placement passes it took to settle
     * @param array<string, LabelLines>       $nodeLabels    each node's label, as lines
     * @param array<string, LabelLines>       $titleLines    each subgraph's title, as lines
     * @param list<FlowNode>                  $nodes         the nodes drawn: the flowchart's, then each subgraph left without one
     */
    public function __construct(
        public float $width,
        public float $height,
        public array $frames,
        public array $connections,
        public array $clusters = [],
        public array $clusterTitles = [],
        public array $labels = [],
        public array $labelFrames = [],
        public int $passes = 1,
        public array $nodeLabels = [],
        public array $titleLines = [],
        public array $nodes = [],
    ) {
    }
}
