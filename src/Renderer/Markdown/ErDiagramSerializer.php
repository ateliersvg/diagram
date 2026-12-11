<?php

declare(strict_types=1);

namespace Atelier\Diagram\Renderer\Markdown;

use Atelier\Diagram\Er\ErAttribute;
use Atelier\Diagram\Er\ErDiagram;
use Atelier\Diagram\Er\ErEntity;
use Atelier\Diagram\Er\ErRelationship;
use Atelier\Diagram\Exception\InvalidArgumentException;

final class ErDiagramSerializer
{
    public function serialize(ErDiagram $diagram): string
    {
        $lines = [...MermaidSerializable::frontmatter($diagram->title, 'ER diagram'), 'erDiagram'];

        foreach ($diagram->entities as $entity) {
            $lines = [...$lines, ...$this->entityLines($entity)];
        }

        foreach ($diagram->relationships as $relationship) {
            $lines[] = '    '.$this->relationshipLine($relationship);
        }

        $styles = $diagram->styles;
        foreach ([...MermaidStyleStatements::classDefs($styles), ...MermaidStyleStatements::classesByRank($styles), ...MermaidStyleStatements::styles($styles)] as $line) {
            $lines[] = '    '.$line;
        }

        return implode("\n", $lines)."\n";
    }

    /**
     * @return list<string>
     */
    private function entityLines(ErEntity $entity): array
    {
        $this->assertSerializableId($entity->id, 'entity id');

        if ([] === $entity->attributes) {
            return ['    '.$entity->id.' {', '    }'];
        }

        $lines = ['    '.$entity->id.' {'];
        foreach ($entity->attributes as $attribute) {
            $lines[] = '        '.$this->attributeLine($attribute);
        }
        $lines[] = '    }';

        return $lines;
    }

    private function attributeLine(ErAttribute $attribute): string
    {
        $this->assertSerializableToken($attribute->type, 'attribute type');
        MermaidSerializable::strictId($attribute->name, 'ER diagram', 'attribute name');

        $line = $attribute->type.' '.$attribute->name;
        if ([] !== $attribute->keys) {
            $line .= ' '.implode(', ', $attribute->keys);
        }
        if (null !== $attribute->comment) {
            MermaidSerializable::text($attribute->comment, 'ER diagram', \sprintf('comment of attribute "%s"', $attribute->name), '/[\r\n"]/', 'contains a line break or a double quote');
            $line .= ' "'.$attribute->comment.'"';
        }

        return $line;
    }

    private function relationshipLine(ErRelationship $relationship): string
    {
        $this->assertSerializableId($relationship->from, 'relationship source id');
        $this->assertSerializableId($relationship->to, 'relationship target id');

        $line = \sprintf('%s %s %s', $relationship->from, $relationship->edgeToken(), $relationship->to);
        if (null === $relationship->label) {
            return $line;
        }

        $this->assertSerializableText($relationship->label->text, \sprintf('label of relationship "%s" to "%s"', $relationship->from, $relationship->to));

        $label = $relationship->label->text;
        if (1 !== preg_match('/^[A-Za-z0-9_-]+$/', $label)) {
            // Mermaid reads a bare label as one word; anything longer travels in quotes.
            MermaidSerializable::text($label, 'ER diagram', \sprintf('label of relationship "%s" to "%s"', $relationship->from, $relationship->to), '/"/', 'contains a double quote');
            $label = '"'.$label.'"';
        }

        return $line.' : '.$label;
    }

    private function assertSerializableId(string $id, string $what): void
    {
        if (1 !== preg_match('/^[A-Za-z_][A-Za-z0-9_-]*$/', $id)) {
            throw new InvalidArgumentException(\sprintf('Cannot render ER diagram to Mermaid: %s "%s" is not a supported identifier.', $what, $id));
        }
    }

    private function assertSerializableToken(string $token, string $what): void
    {
        MermaidSerializable::token($token, 'ER diagram', $what);
    }

    private function assertSerializableText(string $text, string $what): void
    {
        MermaidSerializable::text($text, 'ER diagram', $what, '/[\r\n]/', 'contains unsupported control characters');
    }
}
