<?php

declare(strict_types=1);

namespace Atelier\Diagram\Renderer\Markdown;

use Atelier\Diagram\Architecture\ArchitectureDiagram;
use Atelier\Diagram\Architecture\ArchitectureNode;
use Atelier\Diagram\Architecture\ArchitectureNodeKind;
use Atelier\Diagram\Architecture\ArchitectureRelationship;
use Atelier\Diagram\Architecture\ArchitectureSide;
use Atelier\Diagram\Exception\InvalidArgumentException;

/**
 * Writes the Mermaid `architecture-beta` grammar.
 *
 * A node kind becomes the icon of its service, and a component is written
 * without one. Mermaid wants a side on both ends of an edge and the model
 * keeps none, so every edge leaves on the right and arrives on the left.
 *
 * Mermaid cannot read an id that opens with one of its side letters (`L`,
 * `R`, `T`, `B`) or with `title`, nor one that is a keyword: such an id is
 * written with a leading underscore.
 */
final class ArchitectureDiagramSerializer
{
    public function serialize(ArchitectureDiagram $diagram): string
    {
        $this->assertDistinctIds($diagram);

        $lines = ['architecture-beta'];
        if (null !== $diagram->title) {
            $this->assertSerializableText($diagram->title->text, 'title');
            $lines[] = '    title '.$diagram->title->text;
        }

        $nodesByGroup = $this->nodesByGroup($diagram);
        foreach ($nodesByGroup[''] ?? [] as $node) {
            $lines[] = '    '.$this->nodeLine($node);
        }
        foreach ($diagram->groups as $group) {
            $this->assertSerializableId($group->id, 'group id');
            $lines[] = '    group '.$this->id($group->id).$this->label($group->label->text, \sprintf('label of group "%s"', $group->id));
            foreach ($nodesByGroup[$group->id] ?? [] as $node) {
                $lines[] = '    '.$this->nodeLine($node).' in '.$this->id($group->id);
            }
        }
        foreach ($diagram->relationships as $relationship) {
            $lines[] = '    '.$this->relationshipLine($relationship);
        }

        return implode("\n", $lines)."\n";
    }

    /**
     * @return array<string, list<ArchitectureNode>>
     */
    private function nodesByGroup(ArchitectureDiagram $diagram): array
    {
        $nodesByGroup = [];
        foreach ($diagram->nodes as $node) {
            $nodesByGroup[$node->groupId ?? ''][] = $node;
        }

        return $nodesByGroup;
    }

    private function nodeLine(ArchitectureNode $node): string
    {
        $this->assertSerializableId($node->id, 'node id');
        $icon = match ($node->kind) {
            ArchitectureNodeKind::Person => '(user)',
            ArchitectureNodeKind::System => '(cloud)',
            ArchitectureNodeKind::Container => '(server)',
            ArchitectureNodeKind::Database => '(database)',
            ArchitectureNodeKind::Queue => '(queue)',
            ArchitectureNodeKind::External => '(internet)',
            ArchitectureNodeKind::Component => '',
        };

        return 'service '.$this->id($node->id).$icon.$this->label($node->label->text, \sprintf('label of node "%s"', $node->id));
    }

    private function relationshipLine(ArchitectureRelationship $relationship): string
    {
        $this->assertSerializableId($relationship->from, 'relationship source id');
        $this->assertSerializableId($relationship->to, 'relationship target id');

        $link = null === $relationship->label
            ? '--'
            : '-'.$this->label($relationship->label->text, \sprintf('label of relationship "%s" to "%s"', $relationship->from, $relationship->to)).'-';
        $link = ($relationship->arrowAtFrom ? '<' : '').$link.($relationship->arrowAtTo ? '>' : '');
        // Mermaid needs a side; an edge without one leaves rightwards.
        $fromSide = $relationship->fromSide ?? ArchitectureSide::Right;
        $toSide = $relationship->toSide ?? ArchitectureSide::Left;

        return $this->id($relationship->from).':'.$fromSide->value.' '.$link.' '.$toSide->value.':'.$this->id($relationship->to);
    }

    private function id(string $id): string
    {
        return 1 === preg_match(ArchitectureDiagram::MERMAID_KEYWORD_ID, $id) ? '_'.$id : $id;
    }

    /**
     * Two ids may meet once one of them is escaped: `_Buyer` and `Buyer`.
     */
    private function assertDistinctIds(ArchitectureDiagram $diagram): void
    {
        $written = [];
        foreach ([...$diagram->groups, ...$diagram->nodes] as $item) {
            $id = $this->id($item->id);
            if (isset($written[$id])) {
                throw new InvalidArgumentException(\sprintf('Cannot render architecture diagram to Mermaid: ids "%s" and "%s" are both written "%s".', $written[$id], $item->id, $id));
            }
            $written[$id] = $item->id;
        }
    }

    /**
     * A bracketed label, quoted when it holds more than words.
     */
    private function label(string $text, string $what): string
    {
        $this->assertSerializableText($text, $what);

        return 1 === preg_match('/^[\w ]+$/', $text) ? '['.$text.']' : '["'.str_replace('"', '\\"', $text).'"]';
    }

    private function assertSerializableId(string $id, string $what): void
    {
        MermaidSerializable::strictId($id, 'architecture diagram', $what);
    }

    private function assertSerializableText(string $text, string $what): void
    {
        // Mermaid takes `\"` and `\'` out of a quoted label and nothing else.
        MermaidSerializable::text($text, 'architecture diagram', $what, '/[\r\n]|\\\\(?:\'|$)/', "contains a line break, a \\' or a trailing backslash");
    }
}
