<?php

declare(strict_types=1);

namespace Atelier\Diagram\Gantt;

use Atelier\Diagram\Exception\InvalidArgumentException;
use Atelier\Diagram\Model\DiagramModel;
use Atelier\Diagram\Model\Title;

/**
 * A gantt chart: tasks on a time axis, in sections. The constructor checks
 * that every task can be placed in time, as GanttSchedule places it.
 */
final readonly class GanttChart implements DiagramModel
{
    /**
     * A line Mermaid's gantt lexer reads as a statement other than a task,
     * or as a comment (a `%` first or second), so never as the start of a
     * task label.
     */
    public const string MERMAID_STATEMENT = '/^(?:accTitle\s*:|accDescr\s*[:{]|href\s+"|call\s|click\s|gantt\b|(?:dateFormat|axisFormat|tickInterval|includes|excludes|accDescription)\s[^#;]|todayMarker\s[^;]|inclusiveEndDates\b|topAxis\b|weekday\s+(?:monday|tuesday|wednesday|thursday|friday|saturday|sunday)\b|weekend\s+(?:friday|saturday)\b|(?:title|section)\s)|^[^}]?%|^\d{4}-\d{2}-\d{2}\b/i';

    /**
     * Text Mermaid reads as an HTML entity before it lexes the chart.
     */
    public const string MERMAID_ENTITY = '/#\w+;/';

    /**
     * @param non-empty-list<GanttSection> $sections   only the first may be unnamed
     * @param GanttDateFormat|null         $dateFormat null when the chart writes none: Mermaid then reads a start
     *                                                 only as `YYYY-MM-DD` and an end date not at all
     */
    public function __construct(
        public array $sections,
        public ?Title $title = null,
        public ?GanttDateFormat $dateFormat = null,
        public ?GanttAxisFormat $axisFormat = null,
        public ?GanttTickInterval $tickInterval = null,
    ) {
        if ([] === $sections) {
            throw new InvalidArgumentException('Gantt chart must contain at least one task.');
        }
        foreach ($sections as $index => $section) {
            if (0 !== $index && '' === $section->title) {
                throw new InvalidArgumentException('Only the first gantt section may be unnamed.');
            }
        }

        if (null === $dateFormat) {
            foreach ($this->tasks() as $position => $task) {
                if (null !== $task->end->date) {
                    throw new GanttTaskException(\sprintf('Gantt task "%s" ends on a date, which Mermaid reads only after a dateFormat line; without one it gives the task no length.', $task->label), $position);
                }
            }
        }

        GanttSchedule::of($this);
    }

    /**
     * @return list<GanttTask>
     */
    public function tasks(): array
    {
        return array_merge(...array_map(static fn (GanttSection $section): array => $section->tasks, $this->sections));
    }
}
