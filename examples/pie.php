<?php

declare(strict_types=1);

use Atelier\Diagram\Pie\PieChart;
use Atelier\Diagram\Pie\PieChartBuilder;

function buildPieChart(?string $title = 'Where the build time goes'): PieChart
{
    $builder = (new PieChartBuilder())
        ->slice('Tests', 42)
        ->slice('Static analysis', 21)
        ->slice('Dependencies', 18)
        ->slice('Docs', 11)
        ->slice('Packaging', 8);

    return null === $title ? $builder->build() : $builder->title($title)->build();
}
