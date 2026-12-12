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
                $lines[] = '    section '.self::breaks($section->title, 'timeline section');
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
                $label = self::breaks($event->label, 'timeline event label', '/:(?:\s|$)/', 'contains a colon followed by a space');
                if ($event->date === $period) {
                    $lines[array_key_last($lines)] .= ' : '.$label;
                    continue;
                }
                $period = $event->date;
                $lines[] = $indent.self::breaks($event->date, 'timeline event date', '/[:#]/', 'contains a colon or a #').' : '.$label;
            }
        }

        return implode("\n", $lines)."\n";
    }

    private function assertSerializableText(string $text, string $what): void
    {
        MermaidSerializable::text($text, 'timeline diagram', $what, '/[\r\n]/', 'contains unsupported control characters');
    }

    /**
     * $text with each line break written as `<br>`, the one spelling the
     * timeline reads as a break; a `<br>` written as text would read back
     * as a break, so it is rejected, and so is what $unsupported matches.
     */
    private static function breaks(string $text, string $what, ?string $unsupported = null, string $message = ''): string
    {
        MermaidSerializable::text($text, 'timeline diagram', $what, '/<br>/', 'contains "<br>" as text');
        $text = (string) preg_replace('/[ \t]*(?:\r\n?|\n)[ \t]*/', '<br>', trim($text));
        if (null !== $unsupported) {
            MermaidSerializable::text($text, 'timeline diagram', $what, $unsupported, $message);
        }

        return $text;
    }
}
