<?php

use Atelier\Diagram\Diagram;

$diagram = Diagram::pie()
    ->title('Where the build time goes')
    ->showData()
    ->slice('Tests', 42)
    ->slice('Static analysis', 21)
    ->slice('Dependencies', 18)
    ->slice('Docs', 11)
    ->slice('Packaging', 8)
    ->diagram();

return $diagram;
