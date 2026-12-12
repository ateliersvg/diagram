<?php

use Atelier\Diagram\Diagram;
use Atelier\Diagram\Model\Direction;
use Atelier\Diagram\State\StateDiagramBuilder;

$diagram = Diagram::state()
    ->title('Order lifecycle')
    ->direction(Direction::LeftToRight)
    ->initial('Idle')
    ->composite('Checkout', fn (StateDiagramBuilder $checkout) => $checkout
        ->initial('Cart')
        ->transition('Cart', 'Paid', 'pay'), 'Checking out')
    ->transition('Idle', 'Checkout', 'add to cart')
    ->choice('ready')
    ->transition('Checkout', 'ready')
    ->transition('ready', 'Shipped', 'authorized')
    ->transition('ready', 'Idle', 'declined')
    ->final('Shipped')
    ->noteRightOf('Idle', 'Waits for a visitor')
    ->diagram();

return $diagram;
