<?php

declare(strict_types=1);

namespace Atelier\Diagram\Flow;

use Atelier\Diagram\Exception\InvalidArgumentException;
use Atelier\Diagram\Model\DiagramModel;
use Atelier\Diagram\Model\Direction;
use Atelier\Diagram\Model\StyleSheet;
use Atelier\Diagram\Model\Title;

/**
 * Minimal directed flowchart model.
 */
final readonly class Flowchart implements DiagramModel
{
    /**
     * Words Mermaid's flowchart lexer reads as keywords, so never as a node
     * id or a class name.
     */
    public const string MERMAID_KEYWORD = '/^(?:class|classDef|end|flowchart|graph|interpolate|linkStyle|style|subgraph)$/';

    /**
     * @param non-empty-list<FlowNode> $nodes
     * @param list<FlowEdge>           $edges
     * @param list<FlowSubgraph>       $subgraphs
     * @param StyleSheet               $styles    classes and styles of the nodes and subgraphs, by id, and of the edges, by edge index
     */
    public function __construct(
        public Direction $direction,
        public array $nodes,
        public array $edges,
        public ?Title $title = null,
        public array $subgraphs = [],
        public StyleSheet $styles = new StyleSheet(),
    ) {
        if ([] === $nodes) {
            throw new InvalidArgumentException('Flowchart must contain at least one node.');
        }

        $known = [];
        foreach ($nodes as $node) {
            if (isset($known[$node->id])) {
                throw new InvalidArgumentException(\sprintf('Duplicate flow node id "%s".', $node->id));
            }
            $known[$node->id] = true;
        }

        $subgraphIds = [];
        foreach ($subgraphs as $subgraph) {
            if (isset($subgraphIds[$subgraph->id])) {
                throw new InvalidArgumentException(\sprintf('Duplicate flow subgraph id "%s".', $subgraph->id));
            }
            $subgraphIds[$subgraph->id] = true;

            foreach ($subgraph->nodeIds as $nodeId) {
                if (!isset($known[$nodeId])) {
                    throw new InvalidArgumentException(\sprintf('Flow subgraph "%s" references unknown node "%s".', $subgraph->id, $nodeId));
                }
            }
        }

        // An edge may end at a subgraph, as in Mermaid: it meets the frame.
        foreach ($edges as $edge) {
            if (!isset($known[$edge->from]) && !isset($subgraphIds[$edge->from])) {
                throw new InvalidArgumentException(\sprintf('Flow edge references unknown node "%s".', $edge->from));
            }
            if (!isset($known[$edge->to]) && !isset($subgraphIds[$edge->to])) {
                throw new InvalidArgumentException(\sprintf('Flow edge references unknown node "%s".', $edge->to));
            }
        }

        foreach ($subgraphs as $subgraph) {
            if (null !== $subgraph->parentId && !isset($subgraphIds[$subgraph->parentId])) {
                throw new InvalidArgumentException(\sprintf('Flow subgraph "%s" references unknown parent subgraph "%s".', $subgraph->id, $subgraph->parentId));
            }
        }

        foreach ([...array_keys($styles->classes), ...array_keys($styles->styles)] as $nodeId) {
            if (!isset($known[$nodeId]) && !isset($subgraphIds[$nodeId])) {
                throw new InvalidArgumentException(\sprintf('Flow style references unknown node or subgraph "%s".', $nodeId));
            }
        }
        foreach (array_keys($styles->linkStyles) as $index) {
            if ($index >= \count($edges)) {
                throw new InvalidArgumentException(\sprintf('Flow link style index %d is out of range: the flowchart has %d edges.', $index, \count($edges)));
            }
        }
    }
}
