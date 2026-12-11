<?php

declare(strict_types=1);

namespace Atelier\Diagram\Gantt;

use Atelier\Diagram\Exception\InvalidArgumentException;

/**
 * A task that cannot be placed in time, with its position among the tasks
 * of the chart, counted from 0 in source order.
 */
final class GanttTaskException extends InvalidArgumentException
{
    public function __construct(string $message, public readonly int $position)
    {
        parent::__construct($message);
    }
}
