<?php

declare(strict_types=1);

namespace Atelier\Diagram\Renderer\Markdown;

use Atelier\Diagram\Exception\InvalidArgumentException;
use Atelier\Diagram\Requirement\RequirementDiagram;
use Atelier\Diagram\Requirement\RequirementNode;
use Atelier\Diagram\Requirement\RequirementRelationship;

final class RequirementDiagramSerializer
{
    /** Words Mermaid's requirement lexer reads as keywords wherever they stand. */
    private const string KEYWORDS = 'requirementDiagram|id|text|risk|verifyMethod|requirement|functionalRequirement|interfaceRequirement|performanceRequirement|physicalRequirement|designConstraint|low|medium|high|analysis|demonstration|inspection|test|element|contains|copies|derives|satisfies|verifies|refines|traces|type|docref|style|classDef|class';

    public function serialize(RequirementDiagram $diagram): string
    {
        $lines = [...MermaidSerializable::frontmatter($diagram->title, 'requirement diagram'), 'requirementDiagram'];

        foreach ($diagram->nodes as $node) {
            $lines = [...$lines, ...$this->nodeLines($node)];
        }

        foreach ($diagram->relationships as $relationship) {
            $lines[] = '    '.$this->relationshipLine($relationship);
        }

        return implode("\n", $lines)."\n";
    }

    /**
     * @return list<string>
     */
    private function nodeLines(RequirementNode $node): array
    {
        $this->assertSerializableId($node->id, 'node id');
        $lines = ['    '.$node->kind->value.' '.$node->id.' {'];

        foreach ($node->fields as $name => $value) {
            $this->assertSerializableFieldName($name);
            // A risk or a verify method is a keyword, never quoted.
            $keyword = \is_array(array_change_key_case($node->kind->fields())[strtolower($name)] ?? null);
            if ($keyword && 1 !== preg_match('/^\w+$/', $value)) {
                throw new InvalidArgumentException(\sprintf('Cannot render requirement diagram to Mermaid: field "%s" of node "%s" must be one word.', $name, $node->id));
            }
            $lines[] = '        '.$name.': '.($keyword ? $value : $this->value($value, \sprintf('field "%s" of node "%s"', $name, $node->id)));
        }

        $lines[] = '    }';

        return $lines;
    }

    private function relationshipLine(RequirementRelationship $relationship): string
    {
        $this->assertSerializableId($relationship->from, 'relationship source id');
        $this->assertSerializableId($relationship->to, 'relationship target id');

        return \sprintf('%s - %s -> %s', $relationship->from, $relationship->kind->value, $relationship->to);
    }

    private function assertSerializableId(string $id, string $what): void
    {
        MermaidSerializable::strictId($id, 'requirement diagram', $what);
    }

    private function assertSerializableFieldName(string $name): void
    {
        MermaidSerializable::fieldName($name, 'requirement diagram');
    }

    /**
     * A field value as Mermaid's lexer reads it. A plain word or sentence
     * goes bare unless it starts with one of Mermaid's keywords; anything
     * else is quoted, and a value holding a double quote, which no quoted
     * value can, goes bare when Mermaid reads it so.
     */
    private function value(string $value, string $what): string
    {
        MermaidSerializable::text($value, 'requirement diagram', $what, '/[\r\n]/', 'contains a line break');
        // Mermaid's lexer reads a line holding "direction LR" (or TB, BT, RL) as a direction, quoted or not.
        MermaidSerializable::text($value, 'requirement diagram', $what, '/direction\s+(?:TB|BT|RL|LR)/i', 'holds "direction" and a direction, such as "direction LR", which Mermaid reads as a direction statement, quoted or not');
        $keyword = 1 === preg_match('/^(?:'.self::KEYWORDS.')\b|^title\s|^acc(?:Title|Descr)/i', $value);
        if (!str_contains($value, '"')) {
            return !$keyword && 1 === preg_match('/^[A-Za-z0-9_. ]+$/', $value) ? $value : '"'.$value.'"';
        }
        if (!$keyword && 1 === preg_match('/^\w[^:,{}<>\-=]*$/', $value)) {
            return $value;
        }

        throw new InvalidArgumentException(\sprintf('Cannot render requirement diagram to Mermaid: %s contains a double quote, which Mermaid reads only in a bare value that starts with a letter or digit, not with a keyword, and holds none of : , { } < > - =.', $what));
    }
}
