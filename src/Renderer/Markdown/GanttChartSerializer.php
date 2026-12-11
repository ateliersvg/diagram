<?php

declare(strict_types=1);

namespace Atelier\Diagram\Renderer\Markdown;

use Atelier\Diagram\Exception\InvalidArgumentException;
use Atelier\Diagram\Gantt\GanttChart;
use Atelier\Diagram\Gantt\GanttDateFormat;
use Atelier\Diagram\Gantt\GanttEnd;
use Atelier\Diagram\Gantt\GanttTag;
use Atelier\Diagram\Gantt\GanttTask;

/**
 * Serializes GanttChart to canonical Mermaid gantt source: the title and
 * the formats, then each section and its tasks. A task is written in the
 * shortest of Mermaid's three forms that keeps it; one with an id and no
 * start of its own starts `after` the task before it, which is the same.
 *
 * @internal used by MarkdownRenderer
 */
final class GanttChartSerializer
{
    public function serialize(GanttChart $chart): string
    {
        $lines = ['gantt'];
        if (null !== $chart->title) {
            MermaidSerializable::text($chart->title->text, 'gantt chart', 'title', '/[\r\n]|#\w+;/', 'contains a line break or an entity such as "#35;"');
            $lines[] = '    title '.$chart->title->text;
        }
        if (null !== $chart->dateFormat) {
            $lines[] = '    dateFormat '.$chart->dateFormat->format;
        }
        if (null !== $chart->axisFormat) {
            $lines[] = '    axisFormat '.$chart->axisFormat->format;
        }
        if (null !== $chart->tickInterval) {
            $lines[] = '    tickInterval '.$chart->tickInterval->toMermaid();
        }

        $previous = null;
        $implicit = 0;
        foreach ($chart->sections as $section) {
            if ('' !== $section->title) {
                MermaidSerializable::text($section->title, 'gantt chart', \sprintf('title of section "%s"', $section->title), GanttChart::MERMAID_ENTITY, 'contains an entity such as "#35;"');
                $lines[] = '    section '.$section->title;
            }
            foreach ($section->tasks as $task) {
                $lines[] = '    '.$this->taskLine($task, $chart->dateFormat ?? new GanttDateFormat(), $previous);
                $previous = $task->id ?? 'task'.++$implicit;
            }
        }

        return implode("\n", $lines)."\n";
    }

    private function taskLine(GanttTask $task, GanttDateFormat $format, ?string $previous): string
    {
        if (str_contains($task->label, ':') || 1 === preg_match(GanttChart::MERMAID_ENTITY, $task->label) || 1 === preg_match(GanttChart::MERMAID_STATEMENT, $task->label)) {
            throw new InvalidArgumentException(\sprintf('Cannot render gantt chart to Mermaid: label of task "%s" holds a colon or an entity such as "#35;", or starts as a Mermaid statement or comment.', $task->label));
        }

        $start = match (true) {
            null !== $task->start->date => $this->date($task->start->date, $format, $task),
            [] !== $task->start->after => 'after '.implode(' ', $task->start->after),
            null !== $task->id => 'after '.$previous,
            default => null,
        };
        $items = [
            ...array_map(static fn (GanttTag $tag): string => $tag->value, $task->tags),
            ...(null === $task->id ? [] : [$task->id]),
            ...(null === $start ? [] : [$start]),
            $this->end($task->end, $format, $task),
        ];

        return $task->label.' : '.implode(', ', $items);
    }

    private function end(GanttEnd $end, GanttDateFormat $format, GanttTask $task): string
    {
        return match (true) {
            null !== $end->date => $this->date($end->date, $format, $task),
            null !== $end->duration => $end->duration->toMermaid(),
            default => 'until '.implode(' ', $end->until),
        };
    }

    private function date(\DateTimeImmutable $date, GanttDateFormat $format, GanttTask $task): string
    {
        if (!$format->holds($date)) {
            throw new InvalidArgumentException(\sprintf('Cannot render gantt chart to Mermaid: a date of task "%s" has a part the date format "%s" does not write.', $task->label, $format->format));
        }

        return $format->format($date);
    }
}
