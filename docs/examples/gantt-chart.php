<?php

use Atelier\Diagram\Diagram;
use Atelier\Diagram\Gantt\GanttTag;

$diagram = Diagram::gantt()
    ->title('Release plan')
    ->dateFormat('YYYY-MM-DD')
    ->axisFormat('%b %d')
    ->section('Design')
    ->task('Research', '2026-01-05', '10d', id: 'research', tags: [GanttTag::Done])
    ->task('Prototype', 'after research', '2w', id: 'proto', tags: [GanttTag::Active])
    ->section('Build')
    ->task('API', 'after proto', '3w', id: 'api', tags: [GanttTag::Crit])
    ->task('Client', 'after proto', '25d', id: 'client')
    ->task('Docs', null, '8d')
    ->section('Launch')
    ->task('Beta', 'after api client', '1w', id: 'beta')
    ->task('Release', 'after beta', '0d', tags: [GanttTag::Milestone])
    ->diagram();

return $diagram;
