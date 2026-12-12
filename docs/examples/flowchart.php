<?php

use Atelier\Diagram\Diagram;
use Atelier\Diagram\Flow\FlowchartBuilder;
use Atelier\Diagram\Flow\FlowLine;
use Atelier\Diagram\Flow\FlowShape;
use Atelier\Diagram\Model\ArrowHead;

$diagram = Diagram::flowchart()
    ->title('Order flow')
    ->node('A', 'Order placed', FlowShape::Stadium)
    ->node('B', 'In stock?', FlowShape::Diamond)
    ->node('D', 'Backlog', FlowShape::Cylinder)
    ->node('F', 'Shipped', FlowShape::Circle)
    ->node('G', 'Refund', FlowShape::Rounded)
    ->subgraph('pay', 'Payment', fn (FlowchartBuilder $pay) => $pay
        ->node('C', 'Charge card', FlowShape::Subroutine)
        ->node('E', 'Fraud check', FlowShape::Hexagon))
    ->edge('A', 'B')
    ->edge('B', 'C', 'yes')
    ->edge('B', 'D', 'no', FlowLine::Dotted)
    ->edge('C', 'E')
    ->edge('E', 'F', 'passed', FlowLine::Thick)
    ->edge('E', 'G', 'failed', head: ArrowHead::Cross)
    ->diagram();

return $diagram;
