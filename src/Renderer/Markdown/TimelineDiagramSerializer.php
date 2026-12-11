<?php

declare(strict_types=1);

namespace Atelier\Diagram\Renderer\Markdown;

use Atelier\Diagram\Exception\InvalidArgumentException;
use Atelier\Diagram\Timeline\TimelineDiagram;

final class TimelineDiagramSerializer
{
    public function serialize(TimelineDiagram $diagram): string
    {
        $lines = ['timeline'];

        if (null !== $diagram->title) {
            $this->assertSerializableText($diagram->title->text, 'timeline title');
            $lines[] = '    title '.$diagram->title->text;
        }

        foreach ($diagram->sections as $index => $section) {
            $indent = '    ';
            if ('' !== $section->title) {
                $this->assertSerializableText($section->title, 'timeline section');
                $lines[] = '    section '.$section->title;
                $indent = '        ';
            } elseif ($index > 0) {
                throw new InvalidArgumentException('Cannot render timeline diagram to Mermaid: only the first section may be unnamed.');
            }

            // Mermaid order is the time period, then its events; consecutive
            // events of one period share a line.
            $period = null;
            foreach ($section->events as $event) {
                // A colon followed by a space separates a period from its
                // events: an event may hold `10:30`, a period no colon at all.
                MermaidSerializable::text($event->label, 'timeline diagram', 'timeline event label', '/[\r\n]|:(?:\s|$)/', 'contains a line break or a colon followed by a space');
                MermaidSerializable::text($event->date, 'timeline diagram', 'timeline event date', '/[\r\n:#]/', 'contains a line break, a colon or a #');
                if ($event->date === $period) {
                    $lines[array_key_last($lines)] .= ' : '.$event->label;
                    continue;
                }
                $period = $event->date;
                $lines[] = $indent.$event->date.' : '.$event->label;
            }
        }

        return implode("\n", $lines)."\n";
    }

    private function assertSerializableText(string $text, string $what): void
    {
        MermaidSerializable::text($text, 'timeline diagram', $what, '/[\r\n]/', 'contains unsupported control characters');
    }
}
