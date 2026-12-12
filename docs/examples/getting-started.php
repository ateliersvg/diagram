<?php

use Atelier\Diagram\Diagram;
use Atelier\Diagram\Model\Direction;

$diagram = Diagram::flowchart()
    ->direction(Direction::LeftToRight)
    ->edge('Cart', 'Payment', 'checkout')
    ->edge('Payment', 'Receipt')
    ->diagram();

return $diagram;
