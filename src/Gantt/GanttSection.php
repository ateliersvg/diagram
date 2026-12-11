<?php

declare(strict_types=1);

namespace Atelier\Diagram\Gantt;

use Atelier\Diagram\Exception\InvalidArgumentException;

/**
 * A named group of tasks; the tasks written before any `section` form an
 * unnamed one.
 */
final readonly class GanttSection
{
    /**
     * @param non-empty-list<GanttTask> $tasks
     */
    public function __construct(
        public string $title,
        public array $tasks,
    ) {
        if ($title !== trim($title) || 1 === preg_match('/[\r\n]/', $title)) {
            throw new InvalidArgumentException(\sprintf('Gantt section title "%s" must be on one line, without surrounding spaces.', $title));
        }
        if ([] === $tasks) {
            throw new InvalidArgumentException(\sprintf('Gantt section "%s" must contain at least one task.', $title));
        }
    }
}
