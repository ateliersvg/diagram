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
        $settings = $diagram->colorByDepth ? ['---', 'config:', '  mindmap:', '    colorBy: depth', '---'] : [];

        return implode("\n", [...$settings, 'mindmap', ...$this->nodeLines($diagram->root, 1)])."\n";
    }

    /**
     * @return list<string>
     */
    private function nodeLines(MindmapNode $node, int $depth): array
    {
        $lines = [str_repeat('  ', $depth).$this->nodeText($node)];
        if (null !== $node->icon) {
            $lines[] = str_repeat('  ', $depth + 1).'::icon('.$node->icon.')';
        }
        if ([] !== $node->classes) {
            $lines[] = str_repeat('  ', $depth + 1).':::'.implode(' ', $node->classes);
        }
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
        MermaidSerializable::nonEmpty($node->label, 'mindmap', 'node label');
        $label = MermaidSerializable::lineBreaks($node->label);

        if (MindmapShape::Default === $node->shape) {
            // Mirrors MindmapDiagramParser: `f(x)` or `[WIP]` would come back as a shaped node.
            MermaidSerializable::text($label, 'mindmap', 'node label', '/\(\(|\)\)|^::|^(?:[A-Za-z_][A-Za-z0-9_-]*)?(?:\(|\[|\{\{|\)).*(?:\)|\]|\}\}|\()$/', 'reads as a shaped node; give the node that shape');

            return $label;
        }

        MermaidSerializable::strictId($node->id, 'mindmap', 'id of a shaped node');
        MermaidSerializable::text($label, 'mindmap', 'node label', '/"/', 'contains a double quote');
        [$open, $close] = $node->shape->delimiters();
        $label = 1 === preg_match('/[\[\](){}]/', $label) ? '"'.$label.'"' : $label;

        return $node->id.$open.$label.$close;
    }
}
