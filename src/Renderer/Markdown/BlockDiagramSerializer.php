<?php

declare(strict_types=1);

namespace Atelier\Diagram\Renderer\Markdown;

use Atelier\Diagram\Block\BlockDiagram;
use Atelier\Diagram\Exception\InvalidArgumentException;
use Atelier\Diagram\Flow\FlowLine;
use Atelier\Diagram\Model\ArrowHead;

/**
 * Writes the Mermaid `block-beta` grammar, the styles after the structure.
 * The title travels in the frontmatter, as the grammar has no statement
 * for it.
 */
final class BlockDiagramSerializer
{
    public function serialize(BlockDiagram $diagram): string
    {
        $lines = [...MermaidSerializable::frontmatter($diagram->title, 'block diagram'), 'block-beta'];

        $groups = $this->groupsById($diagram);
        // The model checks that every group lists known blocks.
        $nodes = [];
        foreach ($diagram->nodes as $node) {
            $nodes[$node->id] = $node;
        }
        if (null !== $diagram->columns) {
            $lines[] = '    columns '.$diagram->columns;
        }
        // The model checks that the order lists every block and group once.
        foreach ($diagram->items() as $item) {
            if (\is_int($item)) {
                $lines[] = '    '.self::space($item);
            } elseif (!isset($groups[$item])) {
                $lines[] = '    '.$this->blockToken($item, $nodes[$item]->label, 'block', $nodes[$item]->width);
            } else {
                $group = $groups[$item];
                $lines[] = '    block:'.$this->blockToken($group->id, $group->label, 'block group', $group->width);
                if (null !== $group->columns) {
                    $lines[] = '        columns '.$group->columns;
                }
                foreach ($group->items() as $groupItem) {
                    $lines[] = '        '.(\is_int($groupItem) ? self::space($groupItem) : $this->blockToken($groupItem, $nodes[$groupItem]->label, 'block', $nodes[$groupItem]->width));
                }
                $lines[] = '    end';
            }
        }

        foreach ($diagram->relationships as $relationship) {
            $this->assertSerializableId($relationship->from, 'block relationship source');
            $this->assertSerializableId($relationship->to, 'block relationship target');
            [$open, $close, $plain] = match ($relationship->line) {
                FlowLine::Solid => ['--', '--', '-'],
                FlowLine::Dotted => ['-.', '.-', ''],
                FlowLine::Thick => ['==', '==', '='],
            };
            $close .= match ($relationship->head) {
                ArrowHead::Arrow => '>',
                ArrowHead::None => $plain,
                ArrowHead::Cross => 'x',
                ArrowHead::Open => throw new InvalidArgumentException(\sprintf('Cannot render block diagram to Mermaid: link "%s" to "%s" uses an open arrowhead, which Mermaid does not draw on a block link.', $relationship->from, $relationship->to)),
            };
            $link = FlowLine::Dotted === $relationship->line ? '-'.$close : $close;
            if (null !== $relationship->label) {
                $this->assertSerializableText($relationship->label->text, 'block relationship label');
                $link = $open.' "'.MermaidSerializable::lineBreaks($relationship->label->text).'" '.$close;
            }
            $lines[] = '    '.$relationship->from.' '.$link.' '.$relationship->to;
        }

        $styles = $diagram->styles;
        foreach ([...MermaidStyleStatements::classDefs($styles), ...MermaidStyleStatements::classesByRank($styles), ...MermaidStyleStatements::styles($styles)] as $line) {
            $lines[] = '    '.$line;
        }

        return implode("\n", $lines)."\n";
    }

    /**
     * `id["Label"]:2`, the label before the span, as Mermaid reads a block
     * and a group alike.
     */
    private function blockToken(string $id, string $label, string $what, int $width): string
    {
        $this->assertSerializableId($id, $what.' id');
        $this->assertSerializableText($label, $what.' label');
        $span = 1 === $width ? '' : ':'.$width;
        $text = '["'.MermaidSerializable::lineBreaks($label).'"]';

        return $id.$text.$span;
    }

    private static function space(int $width): string
    {
        return 1 === $width ? 'space' : 'space:'.$width;
    }

    /**
     * @return array<string, \Atelier\Diagram\Block\BlockGroup>
     */
    private function groupsById(BlockDiagram $diagram): array
    {
        $groups = [];
        foreach ($diagram->groups as $group) {
            $groups[$group->id] = $group;
        }

        return $groups;
    }

    private function assertSerializableText(string $text, string $what): void
    {
        MermaidSerializable::text($text, 'block diagram', $what, '/"/', 'contains a double quote');
    }

    private function assertSerializableId(string $id, string $what): void
    {
        MermaidSerializable::strictId($id, 'block diagram', $what);
        // Mermaid reads these words as keywords wherever a block id stands.
        if (\in_array($id, ['block', 'class', 'classDef', 'default', 'end', 'interpolate', 'linkStyle', 'space', 'style'], true)) {
            throw new InvalidArgumentException(\sprintf('Cannot render block diagram to Mermaid: %s "%s" is a Mermaid keyword.', $what, $id));
        }
    }
}
