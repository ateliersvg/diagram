<?php

declare(strict_types=1);

namespace Atelier\Diagram\Renderer\Markdown;

use Atelier\Diagram\Exception\InvalidArgumentException;
use Atelier\Diagram\Flow\Flowchart;
use Atelier\Diagram\Flow\FlowEdge;
use Atelier\Diagram\Flow\FlowLine;
use Atelier\Diagram\Flow\FlowNode;
use Atelier\Diagram\Flow\FlowSubgraph;
use Atelier\Diagram\Model\ArrowHead;
use Atelier\Diagram\Model\Direction;
use Atelier\Diagram\Model\StyleSheet;

/**
 * Serializes Flowchart to canonical Mermaid flowchart source.
 *
 * @internal used by MarkdownRenderer
 */
final class FlowchartSerializer
{
    public function serialize(Flowchart $flowchart): string
    {
        $lines = [
            ...MermaidSerializable::frontmatter($flowchart->title, 'flowchart'),
            'flowchart '.(Direction::TopToBottom === $flowchart->direction ? 'TD' : $flowchart->direction->keyword()),
        ];

        // Flowchart rejects a subgraph that lists an unknown node, so every
        // subgraph node id is a key of this map.
        $nodesById = [];
        foreach ($flowchart->nodes as $node) {
            $nodesById[$node->id] = $node;
        }

        $declared = [];
        foreach ($this->topLevelSubgraphs($flowchart) as $subgraph) {
            $lines = [...$lines, ...$this->subgraphLines($flowchart, $nodesById, $subgraph, 1, $declared)];
        }

        foreach ($flowchart->nodes as $node) {
            if ($this->nodeBelongsToSubgraph($flowchart, $node->id)) {
                continue;
            }
            $lines[] = '    '.$this->nodeLine($node);
        }

        foreach ($flowchart->edges as $edge) {
            $lines[] = '    '.$this->edgeLine($edge);
        }

        return implode("\n", [...$lines, ...$this->styleLines($flowchart->styles)])."\n";
    }

    /**
     * `classDef`, then `class`, `style` by element and `linkStyle` by edge,
     * after the structure. The class given last wins, so the `class` lines
     * give each element its classes in its own order: first every first
     * class, grouped by class, then every second one, and so on. Edges are
     * written one a line in model order, so a `linkStyle` index counts them
     * as the model does.
     *
     * @return list<string>
     */
    private function styleLines(StyleSheet $styles): array
    {
        $lines = [];
        foreach ($styles->classDefs as $name => $style) {
            $lines[] = '    classDef '.$this->className($name).' '.$style->toMermaid();
        }

        for ($rank = 0; [] !== $byClass = $this->classesOfRank($styles, $rank); ++$rank) {
            foreach ($byClass as $name => $ids) {
                $lines[] = '    class '.implode(',', $ids).' '.$this->className($name);
            }
        }

        foreach ($styles->styles as $nodeId => $style) {
            $lines[] = '    style '.$nodeId.' '.$style->toMermaid();
        }
        if (null !== $styles->defaultLinkStyle) {
            $lines[] = '    linkStyle default '.$styles->defaultLinkStyle->toMermaid();
        }
        foreach ($styles->linkStyles as $index => $style) {
            $lines[] = '    linkStyle '.$index.' '.$style->toMermaid();
        }

        return $lines;
    }

    /**
     * Ids by class, for the class each element was given in position $rank.
     *
     * @return array<string, non-empty-list<string>>
     */
    private function classesOfRank(StyleSheet $styles, int $rank): array
    {
        $byClass = [];
        foreach ($styles->classes as $id => $names) {
            if (isset($names[$rank])) {
                $byClass[$names[$rank]][] = $id;
            }
        }

        return $byClass;
    }

    private function className(string $name): string
    {
        if (1 === preg_match(Flowchart::MERMAID_KEYWORD, $name)) {
            throw new InvalidArgumentException(\sprintf('Cannot render flowchart to Mermaid: class "%s" is a Mermaid keyword.', $name));
        }

        return $name;
    }

    /**
     * A subgraph, its nodes and the subgraphs in it. A node listed in two
     * subgraphs is declared in the first and named again in the second, so
     * a subgraph whose every node another one took keeps its place.
     *
     * @param array<string, FlowNode> $nodesById
     * @param array<string, true>     $declared  nodes written so far
     *
     * @return list<string>
     */
    private function subgraphLines(Flowchart $flowchart, array $nodesById, FlowSubgraph $subgraph, int $indentLevel, array &$declared): array
    {
        $this->assertSerializableId($subgraph->id, 'subgraph id');

        $indent = str_repeat('    ', $indentLevel);
        $lines = [$indent.\sprintf('subgraph %s [%s]', $subgraph->id, MermaidSerializable::label($subgraph->label, 'flowchart', \sprintf('label of subgraph "%s"', $subgraph->id)))];
        $children = $this->childSubgraphs($flowchart, $subgraph->id);
        $childrenByNode = [];
        foreach ($children as $child) {
            foreach ($child->nodeIds as $nodeId) {
                $childrenByNode[$nodeId][] = $child;
            }
        }

        $emittedChildren = [];
        foreach ($subgraph->nodeIds as $nodeId) {
            if (isset($childrenByNode[$nodeId])) {
                foreach ($childrenByNode[$nodeId] as $child) {
                    if (!isset($emittedChildren[$child->id])) {
                        $lines = [...$lines, ...$this->subgraphLines($flowchart, $nodesById, $child, $indentLevel + 1, $declared)];
                        $emittedChildren[$child->id] = true;
                    }
                }
                continue;
            }
            $lines[] = str_repeat('    ', $indentLevel + 1).(isset($declared[$nodeId]) ? $nodeId : $this->nodeLine($nodesById[$nodeId]));
            $declared[$nodeId] = true;
        }
        $lines[] = $indent.'end';

        return $lines;
    }

    /**
     * @return list<FlowSubgraph>
     */
    private function topLevelSubgraphs(Flowchart $flowchart): array
    {
        return array_values(array_filter(
            $flowchart->subgraphs,
            static fn (FlowSubgraph $subgraph): bool => null === $subgraph->parentId,
        ));
    }

    /**
     * @return list<FlowSubgraph>
     */
    private function childSubgraphs(Flowchart $flowchart, string $parentId): array
    {
        return array_values(array_filter(
            $flowchart->subgraphs,
            static fn (FlowSubgraph $subgraph): bool => $subgraph->parentId === $parentId,
        ));
    }

    private function nodeBelongsToSubgraph(Flowchart $flowchart, string $nodeId): bool
    {
        foreach ($flowchart->subgraphs as $subgraph) {
            if (\in_array($nodeId, $subgraph->nodeIds, true)) {
                return true;
            }
        }

        return false;
    }

    private function nodeLine(FlowNode $node): string
    {
        $this->assertSerializableId($node->id, 'node id');
        [$open, $close] = $node->shape->delimiters();

        return $node->id.$open.MermaidSerializable::label($node->label, 'flowchart', \sprintf('label of node "%s"', $node->id)).$close;
    }

    private function edgeLine(FlowEdge $edge): string
    {
        $this->assertSerializableId($edge->from, 'edge source id');
        $this->assertSerializableId($edge->to, 'edge target id');

        $link = match ($edge->head) {
            ArrowHead::Arrow => match ($edge->line) {
                FlowLine::Solid => '-->',
                FlowLine::Dotted => '-.->',
                FlowLine::Thick => '==>',
            },
            ArrowHead::None => match ($edge->line) {
                FlowLine::Solid => '---',
                FlowLine::Dotted => '-.-',
                FlowLine::Thick => '===',
            },
            ArrowHead::Cross => match ($edge->line) {
                FlowLine::Solid => '--x',
                FlowLine::Dotted => '-.-x',
                FlowLine::Thick => '==x',
            },
            ArrowHead::Open => throw new InvalidArgumentException(\sprintf('Cannot render flowchart to Mermaid: edge "%s" to "%s" uses an open arrowhead.', $edge->from, $edge->to)),
        };

        if (null === $edge->label) {
            return \sprintf('%s %s %s', $edge->from, $link, $edge->to);
        }

        return \sprintf('%s %s|%s| %s', $edge->from, $link, MermaidSerializable::label($edge->label->text, 'flowchart', \sprintf('label of edge "%s" to "%s"', $edge->from, $edge->to)), $edge->to);
    }

    private function assertSerializableId(string $id, string $what): void
    {
        MermaidSerializable::strictId($id, 'flowchart', $what);
        if (1 === preg_match(Flowchart::MERMAID_KEYWORD, $id)) {
            throw new InvalidArgumentException(\sprintf('Cannot render flowchart to Mermaid: %s "%s" is a Mermaid keyword.', $what, $id));
        }
    }
}
