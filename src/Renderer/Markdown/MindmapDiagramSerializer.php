<?php

declare(strict_types=1);

namespace Atelier\Diagram\Renderer\Markdown;

use Atelier\Diagram\Mindmap\MindmapDiagram;
use Atelier\Diagram\Mindmap\MindmapNode;
use Atelier\Diagram\Mindmap\MindmapShape;

final class MindmapDiagramSerializer
{
    public function serialize(MindmapDiagram $diagram): string
    {
        return implode("\n", ['mindmap', ...$this->nodeLines($diagram->root, 1)])."\n";
    }

    /**
     * @return list<string>
     */
    private function nodeLines(MindmapNode $node, int $depth): array
    {
        $lines = [str_repeat('  ', $depth).$this->nodeText($node)];
        foreach ($node->children as $child) {
            $lines = [...$lines, ...$this->nodeLines($child, $depth + 1)];
        }

        return $lines;
    }

    /**
     * A plain node is its label alone. A shaped one needs an id in front of
     * the delimiters, and quotes around a label that holds any of them.
     */
    private function nodeText(MindmapNode $node): string
    {
        MermaidSerializable::text($node->label, 'mindmap', 'node label', '/[\r\n]/', 'contains unsupported control characters');

        if (MindmapShape::Default === $node->shape) {
            // Mirrors MindmapDiagramParser: `f(x)` or `[WIP]` would come back as a shaped node.
            MermaidSerializable::text($node->label, 'mindmap', 'node label', '/\(\(|\)\)|^::|^(?:[A-Za-z_][A-Za-z0-9_-]*)?(?:\(|\[|\{\{|\)).*(?:\)|\]|\}\}|\()$/', 'reads as a shaped node; give the node that shape');

            return $node->label;
        }

        MermaidSerializable::strictId($node->id, 'mindmap', 'id of a shaped node');
        MermaidSerializable::text($node->label, 'mindmap', 'node label', '/"/', 'contains a double quote');
        [$open, $close] = $node->shape->delimiters();
        $label = 1 === preg_match('/[\[\](){}]/', $node->label) ? '"'.$node->label.'"' : $node->label;

        return $node->id.$open.$label.$close;
    }
}
