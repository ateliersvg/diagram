<?php

declare(strict_types=1);

namespace Atelier\Diagram\Renderer\Markdown;

use Atelier\Diagram\Kanban\KanbanDiagram;

final class KanbanDiagramSerializer
{
    public function serialize(KanbanDiagram $diagram): string
    {
        // Mermaid kanban has no title statement; the title travels in frontmatter.
        $lines = [...MermaidSerializable::frontmatter($diagram->title, 'kanban'), 'kanban'];

        foreach ($diagram->columns as $column) {
            $this->assertSerializableText($column->label, 'column label');
            $lines[] = \sprintf('    %s[%s]', $column->id, $column->label);

            foreach ($column->cards as $card) {
                $label = MermaidSerializable::lineBreaks($card->label);
                $this->assertSerializableText($label, 'card label');
                $metadata = [];
                foreach (['ticket' => $card->ticket, 'assigned' => $card->assigned, 'priority' => $card->priority] as $key => $value) {
                    if (null === $value) {
                        continue;
                    }
                    MermaidSerializable::text($value, 'kanban', 'card '.$key, "/[\r\n'}]/", 'contains unsupported characters');
                    $metadata[] = \sprintf("%s: '%s'", $key, $value);
                }
                $lines[] = \sprintf('        %s[%s]', $card->id, $label).([] === $metadata ? '' : '@{ '.implode(', ', $metadata).' }');
            }
        }

        return implode("\n", $lines)."\n";
    }

    private function assertSerializableText(string $text, string $what): void
    {
        MermaidSerializable::text($text, 'kanban', $what, '/[\r\n]/', 'contains unsupported control characters');
        MermaidSerializable::text($text, 'kanban', $what, '/\]/', 'contains unsupported bracket syntax');
    }
}
