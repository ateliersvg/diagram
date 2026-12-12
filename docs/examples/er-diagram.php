<?php

use Atelier\Diagram\Diagram;

$diagram = Diagram::er()
    ->title('Orders')
    ->attribute('CUSTOMER', 'int', 'id', ['PK'])
    ->attribute('CUSTOMER', 'string', 'email', ['UK'])
    ->attribute('ORDER', 'int', 'id', ['PK'])
    ->attribute('ORDER', 'int', 'customer_id', ['FK'], 'the buyer')
    ->attribute('ORDER', 'string', 'status')
    ->entity('LINE-ITEM')
    ->entity('PRODUCT')
    ->relationship('CUSTOMER', '||', 'ORDER', 'o{', 'places')
    ->relationship('ORDER', '||', 'LINE-ITEM', '|{', 'contains')
    ->relationship('PRODUCT', '||', 'LINE-ITEM', 'o{', 'is listed in', identifying: false)
    ->diagram();

return $diagram;
