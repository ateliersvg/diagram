<?php

declare(strict_types=1);

namespace Atelier\Diagram\Mindmap;

use Atelier\Diagram\Model\DiagramModel;

final readonly class MindmapDiagram implements DiagramModel
{
    /**
     * @param bool $colorByDepth whether the nodes take a color per depth, as Mermaid's `colorBy: depth`, rather than per top-level branch
     */
    public function __construct(
        public MindmapNode $root,
        public bool $colorByDepth = false,
    ) {
    }

    /**
     * @return list<MindmapNode>
     */
    public function nodesDepthFirst(): array
    {
        return $this->walk($this->root);
    }

    /**
     * @return list<MindmapNode>
     */
    private function walk(MindmapNode $node): array
    {
        $nodes = [$node];

        foreach ($node->children as $child) {
            $nodes = [...$nodes, ...$this->walk($child)];
        }

        return $nodes;
    }
}
