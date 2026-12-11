<?php

declare(strict_types=1);

use Atelier\Diagram\Gantt\GanttChart;
use Atelier\Diagram\Gantt\GanttChartBuilder;
use Atelier\Diagram\Gantt\GanttTag;

function buildGanttChart(?string $title = 'Release plan'): GanttChart
{
    $builder = (new GanttChartBuilder())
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
        ->task('Release', 'after beta', '0d', tags: [GanttTag::Milestone]);

    return null === $title ? $builder->build() : $builder->title($title)->build();
}
