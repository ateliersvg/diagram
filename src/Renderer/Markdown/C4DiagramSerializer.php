<?php

declare(strict_types=1);

namespace Atelier\Diagram\Renderer\Markdown;

use Atelier\Diagram\C4\C4Attributes;
use Atelier\Diagram\C4\C4Boundary;
use Atelier\Diagram\C4\C4Diagram;
use Atelier\Diagram\C4\C4Element;
use Atelier\Diagram\C4\C4ElementKind;
use Atelier\Diagram\C4\C4Relationship;

final class C4DiagramSerializer
{
    public function serialize(C4Diagram $diagram): string
    {
        $lines = [$diagram->view->value];

        if (null !== $diagram->title) {
            MermaidSerializable::text($diagram->title->text, 'C4 diagram', 'title', '/[\r\n]/', 'contains unsupported control characters');
            $lines[] = '    title '.$diagram->title->text;
        }

        $elementsByBoundary = $this->elementsByBoundary($diagram);
        foreach ($diagram->boundaries as $boundary) {
            $lines = [...$lines, ...$this->boundaryLines($boundary, $elementsByBoundary[$boundary->id] ?? [])];
        }

        foreach ($elementsByBoundary[''] ?? [] as $element) {
            $lines[] = '    '.$this->elementLine($element);
        }

        foreach ($diagram->relationships as $relationship) {
            $lines[] = '    '.$this->relationshipLine($relationship);
        }

        return implode("\n", $lines)."\n";
    }

    /**
     * @return array<string, list<C4Element>>
     */
    private function elementsByBoundary(C4Diagram $diagram): array
    {
        $elementsByBoundary = [];
        foreach ($diagram->elements as $element) {
            $elementsByBoundary[$element->boundaryId ?? ''][] = $element;
        }

        return $elementsByBoundary;
    }

    /**
     * @param list<C4Element> $elements
     *
     * @return list<string>
     */
    private function boundaryLines(C4Boundary $boundary, array $elements): array
    {
        $this->assertSerializableId($boundary->id, 'boundary id');
        $lines = ['    '.$boundary->kind->macro().'('.$boundary->id.', '.$this->quoted($boundary->label->text, \sprintf('label of boundary "%s"', $boundary->id)).$this->attributes($boundary->attributes).') {'];
        foreach ($elements as $element) {
            $lines[] = '        '.$this->elementLine($element);
        }
        $lines[] = '    }';

        return $lines;
    }

    private function elementLine(C4Element $element): string
    {
        $this->assertSerializableId($element->id, 'element id');
        $args = [$element->id, $this->quoted($element->label->text, \sprintf('label of element "%s"', $element->id))];
        if ($this->supportsTechnology($element->kind)) {
            if (null !== $element->technology) {
                $args[] = $this->quoted($element->technology->text, \sprintf('technology of element "%s"', $element->id));
            }
            if (null !== $element->description) {
                if (null === $element->technology) {
                    $args[] = '""';
                }
                $args[] = $this->quoted($element->description->text, \sprintf('description of element "%s"', $element->id));
            }

            return $element->kind->macro().'('.implode(', ', $args).$this->attributes($element->attributes).')';
        }

        if (null !== $element->description) {
            $args[] = $this->quoted($element->description->text, \sprintf('description of element "%s"', $element->id));
        }

        return $element->kind->macro().'('.implode(', ', $args).$this->attributes($element->attributes).')';
    }

    private function relationshipLine(C4Relationship $relationship): string
    {
        $this->assertSerializableId($relationship->from, 'relationship source id');
        $this->assertSerializableId($relationship->to, 'relationship target id');
        $args = [$relationship->from, $relationship->to, $this->quoted($relationship->label->text, \sprintf('label of relationship "%s" to "%s"', $relationship->from, $relationship->to))];
        if (null !== $relationship->technology) {
            $args[] = $this->quoted($relationship->technology->text, \sprintf('technology of relationship "%s" to "%s"', $relationship->from, $relationship->to));
        }

        return 'Rel('.implode(', ', $args).$this->attributes($relationship->attributes).')';
    }

    /**
     * Mermaid reads `$name="value"` in any argument after the label; the
     * model checked the values.
     */
    private function attributes(C4Attributes $attributes): string
    {
        $written = '';
        foreach ($attributes->toArray() as $name => $value) {
            $written .= \sprintf(', $%s="%s"', $name, $value);
        }

        return $written;
    }

    private function supportsTechnology(C4ElementKind $kind): bool
    {
        return match ($kind) {
            C4ElementKind::Person, C4ElementKind::PersonExternal, C4ElementKind::System, C4ElementKind::SystemExternal => false,
            default => true,
        };
    }

    private function assertSerializableId(string $id, string $what): void
    {
        MermaidSerializable::strictId($id, 'C4 diagram', $what);
    }

    /**
     * A C4 string, each line break written as `<br/>`, where Mermaid breaks
     * the line. Mermaid ends the string at a double quote: none can be in it.
     */
    private function quoted(string $text, string $what): string
    {
        MermaidSerializable::text($text, 'C4 diagram', $what, '/"/', 'contains a double quote');

        return '"'.MermaidSerializable::lineBreaks($text).'"';
    }
}
