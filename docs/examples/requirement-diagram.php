<?php

use Atelier\Diagram\Diagram;

$diagram = Diagram::requirement()
    ->requirement('checkout', [
        'id' => 'REQ-1',
        'text' => 'Customer can check out',
        'risk' => 'medium',
        'verifymethod' => 'test',
    ])
    ->requirement('receipt', [
        'id' => 'REQ-2',
        'text' => 'Customer gets a receipt',
        'risk' => 'low',
        'verifymethod' => 'inspection',
    ])
    ->element('cart', ['type' => 'component'])
    ->element('e2e', ['type' => 'test suite'])
    ->relationship('checkout', 'contains', 'receipt')
    ->relationship('cart', 'satisfies', 'checkout')
    ->relationship('e2e', 'verifies', 'checkout')
    ->diagram();

return $diagram;
