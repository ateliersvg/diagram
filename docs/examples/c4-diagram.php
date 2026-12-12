<?php

use Atelier\Diagram\Diagram;

$diagram = Diagram::c4()
    ->containerView()
    ->title('Shop platform')
    ->person('buyer', 'Buyer', 'Places and tracks orders')
    ->boundary('shop', 'Shop Platform')
        ->container('web', 'Web App', 'Symfony', 'Checkout UI')
        ->container('api', 'API', 'PHP', 'Order orchestration')
        ->database('db', 'Orders DB', 'PostgreSQL', 'Order state')
    ->endBoundary()
    ->externalSystem('stripe', 'Stripe', 'Payment provider')
    ->relationship('buyer', 'web', 'orders', 'HTTPS')
    ->relationship('web', 'api', 'calls', 'JSON')
    ->relationship('api', 'db', 'reads and writes')
    ->relationship('buyer', 'stripe', 'pays', 'HTTPS')
    ->diagram();

return $diagram;
