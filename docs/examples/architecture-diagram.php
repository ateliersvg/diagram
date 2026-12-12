<?php

use Atelier\Diagram\Architecture\ArchitectureSide;
use Atelier\Diagram\Diagram;

$diagram = Diagram::architecture()
    ->title('Checkout platform')
    ->external('Stripe', 'Payment provider')
    ->group('Users', 'Users')
    ->person('Customer', 'Customer', 'Users')
    ->group('Web', 'Web tier')
    ->component('App', 'Frontend app', 'Web')
    ->component('Api', 'Checkout API', 'Web')
    ->queue('Events', 'Domain events', 'Web')
    ->group('Data', 'Data tier')
    ->database('Orders', 'Orders DB', 'Data')
    ->database('Accounts', 'Ledger DB', 'Data')
    ->relationship('Customer', 'App', 'uses', ArchitectureSide::Right, ArchitectureSide::Left)
    ->relationship('App', 'Api', 'calls', ArchitectureSide::Right, ArchitectureSide::Left)
    ->relationship('Api', 'Orders', 'writes', ArchitectureSide::Right, ArchitectureSide::Left)
    ->relationship('Api', 'Events', 'publishes', ArchitectureSide::Bottom, ArchitectureSide::Top)
    ->relationship('Api', 'Stripe', 'charges', ArchitectureSide::Top, ArchitectureSide::Bottom)
    ->relationship('Events', 'Accounts', 'feeds', ArchitectureSide::Right, ArchitectureSide::Left)
    ->diagram();

return $diagram;
