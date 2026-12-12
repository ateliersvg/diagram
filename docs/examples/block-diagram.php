<?php

use Atelier\Diagram\Diagram;

$diagram = Diagram::block()
    ->title('Layout kernel')
    ->columns(3)
    ->block('Grid', 'Grid')
    ->block('Solver', 'LayoutSolver')
    ->block('Text', 'TextBlock')
    ->beginGroup('Primitives', 'Primitives', 3)
        ->block('Rect', 'Rect')
        ->block('Insets', 'Insets')
    ->endGroup()
    ->relationship('Solver', 'Grid')
    ->relationship('Solver', 'Text', 'measures')
    ->relationship('Grid', 'Rect')
    ->diagram();

return $diagram;
