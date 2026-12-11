<?php

declare(strict_types=1);

namespace Atelier\Diagram\Gantt;

/**
 * Places each task of a chart in time as Mermaid does: a task without an id
 * is known as `task1`, `task2`… counting only such tasks, and the chart is
 * computed in passes over every task, in order, each pass using the dates
 * the passes before it found, until every task has an end or eleven passes
 * have run. Times are in UTC milliseconds.
 */
final readonly class GanttSchedule
{
    /** Mermaid compiles the tasks once, then up to ten more times. */
    private const int PASSES = 11;

    /**
     * @param non-empty-list<GanttTask> $tasks
     * @param non-empty-list<int>       $starts
     * @param non-empty-list<int>       $ends
     */
    private function __construct(
        public array $tasks,
        public array $starts,
        public array $ends,
    ) {
    }

    public static function of(GanttChart $chart): self
    {
        $tasks = $chart->tasks();
        $index = self::index($tasks);

        if ($tasks[0]->start->isPrevious()) {
            throw new GanttTaskException(\sprintf('Gantt task "%s" starts when the task before it ends, but it is the first task.', $tasks[0]->label), 0);
        }

        /** @var list<int|null> $starts */
        $starts = [];
        foreach ($tasks as $_) {
            $starts[] = null;
        }
        $ends = $starts;
        $processed = array_fill(0, \count($tasks), false);

        for ($pass = 0; $pass < self::PASSES && \in_array(false, $processed, true); ++$pass) {
            foreach ($tasks as $position => $task) {
                if ($task->start->isPrevious()) {
                    $starts[$position] = $ends[$position - 1];
                } else {
                    // A start Mermaid cannot find yet keeps the one an earlier pass found.
                    $starts[$position] = self::start($task->start, $index, $ends) ?? $starts[$position];
                }
                if (null === $starts[$position]) {
                    continue;
                }
                $ends[$position] = self::end($task->end, $starts[$position], $index, $starts)
                    ?? ($task->end->duration instanceof GanttDuration ? throw new GanttTaskException(\sprintf('Gantt task "%s" lasts past the year 275760, the last date Mermaid can hold; Mermaid would give it no length.', $task->label), $position) : null);
                $processed[$position] = $processed[$position] || null !== $ends[$position];
            }
        }

        $placed = [];
        foreach ($tasks as $position => $task) {
            if (!$processed[$position] || null === $starts[$position] || null === $ends[$position]) {
                throw new GanttTaskException(\sprintf('Gantt task "%s" cannot be placed in time: its "after" and "until" references form a cycle.', $task->label), $position);
            }
            if ($ends[$position] < $starts[$position]) {
                throw new GanttTaskException(\sprintf('Gantt task "%s" ends before it starts.', $task->label), $position);
            }
            $placed[] = [$starts[$position], $ends[$position]];
        }

        $starts = array_column($placed, 0);
        $ends = array_column($placed, 1);
        \assert([] !== $tasks && [] !== $starts && [] !== $ends);

        return new self($tasks, $starts, $ends);
    }

    public function first(): int
    {
        return min($this->starts);
    }

    public function last(): int
    {
        return max($this->ends);
    }

    /**
     * Position of each id, written or implicit.
     *
     * @param list<GanttTask> $tasks
     *
     * @return array<string, int>
     */
    private static function index(array $tasks): array
    {
        $index = [];
        $implicit = 0;
        foreach ($tasks as $position => $task) {
            $id = $task->id ?? 'task'.++$implicit;
            if (isset($index[$id])) {
                throw new GanttTaskException(\sprintf('Duplicate gantt task id "%s".', $id), $position);
            }
            $index[$id] = $position;
        }

        foreach ($tasks as $position => $task) {
            foreach ([...$task->start->after, ...$task->end->until] as $reference) {
                if (!isset($index[$reference])) {
                    throw new GanttTaskException(\sprintf('Gantt task "%s" refers to unknown task "%s".', $task->label, $reference), $position);
                }
            }
        }

        return $index;
    }

    /**
     * The end of the latest task referred to; a task with no end yet is
     * picked first and never replaced, as Mermaid compares it.
     *
     * @param array<string, int>   $index
     * @param array<int, int|null> $ends
     */
    private static function start(GanttStart $start, array $index, array $ends): ?int
    {
        if (null !== $start->date) {
            return GanttTime::toMilliseconds($start->date);
        }

        return self::pick($start->after, $index, $ends, static fn (int $candidate, int $chosen): bool => $candidate > $chosen);
    }

    /**
     * @param array<string, int>   $index
     * @param array<int, int|null> $starts
     */
    private static function end(GanttEnd $end, int $start, array $index, array $starts): ?int
    {
        if (null !== $end->date) {
            return GanttTime::toMilliseconds($end->date);
        }
        if (null !== $end->duration) {
            return $end->duration->addTo($start);
        }

        return self::pick($end->until, $index, $starts, static fn (int $candidate, int $chosen): bool => $candidate < $chosen);
    }

    /**
     * @param list<string>             $ids
     * @param array<string, int>       $index
     * @param array<int, int|null>     $times
     * @param \Closure(int, int): bool $better
     */
    private static function pick(array $ids, array $index, array $times, \Closure $better): ?int
    {
        $chosen = null;
        foreach ($ids as $id) {
            $position = $index[$id];
            if (null === $chosen) {
                $chosen = $position;
            } elseif (null !== $times[$position] && null !== $times[$chosen] && $better($times[$position], $times[$chosen])) {
                $chosen = $position;
            }
        }

        return null === $chosen ? null : $times[$chosen];
    }
}
