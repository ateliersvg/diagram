<?php

use Atelier\Diagram\Diagram;
use Atelier\Diagram\Mindmap\MindmapShape;

$diagram = Diagram::mindmap()
    ->root('Atelier', 'root', MindmapShape::Circle)
    ->child('root', 'Layout', 'layout', MindmapShape::Square)
    ->child('layout', 'Grid')
    ->child('layout', 'Stack')
    ->child('root', 'Diagram', 'diagram', MindmapShape::Rounded)
    ->child('diagram', 'Sequence', 'seq', MindmapShape::Hexagon)
    ->child('diagram', 'Timeline')
    ->child('root', 'SVG', 'svg', MindmapShape::Cloud)
    ->child('svg', 'Optimizer')
    ->child('svg', 'Sanitizer')
    ->diagram();

return $diagram;
