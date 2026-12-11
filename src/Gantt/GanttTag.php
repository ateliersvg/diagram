<?php

declare(strict_types=1);

namespace Atelier\Diagram\Gantt;

/**
 * A Mermaid task tag, written before the task's id and dates.
 */
enum GanttTag: string
{
    case Active = 'active';
    case Done = 'done';
    case Crit = 'crit';
    case Milestone = 'milestone';
}
