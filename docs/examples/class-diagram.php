<?php

use Atelier\Diagram\ClassDiagram\ClassRelationKind;
use Atelier\Diagram\Diagram;

$diagram = Diagram::classDiagram()
    ->title('Shapes and orders')
    ->class('Shape', 'interface')
    ->member('Shape', '+area() float')
    ->member('Circle', '-float radius')
    ->member('Circle', '+area() float')
    ->class('Order')
    ->class('OrderLine')
    ->class('Product')
    ->implements('Circle', 'Shape')
    ->relation('OrderLine', 'Order', 'contains', ClassRelationKind::Composition, '1..*', '1')
    ->relation('OrderLine', 'Product')
    ->diagram();

return $diagram;
