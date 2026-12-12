<?php

use Atelier\Diagram\Diagram;

$diagram = Diagram::venn()
    ->set('Frontend', 42)
    ->set('Backend', 35)
    ->regionLabel('A', 'CSS')
    ->regionLabel('B', 'SQL')
    ->regionLabel('AB', 'HTTP')
    ->withLegend()
    ->diagram();

return $diagram;
