<?php

use Atelier\Diagram\Diagram;

$diagram = Diagram::venn()
    ->title('Web skills')
    ->set('Frontend', 42)
    ->set('Backend', 35)
    ->set('Ops', 18)
    ->regionLabel('A', 'CSS')
    ->regionLabel('B', 'SQL')
    ->regionLabel('C', 'Terraform')
    ->regionLabel('AB', 'HTTP')
    ->regionLabel('BC', 'Docker')
    ->regionLabel('ABC', 'Git')
    ->diagram();

return $diagram;
