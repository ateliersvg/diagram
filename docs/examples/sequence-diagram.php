<?php

use Atelier\Diagram\Diagram;
use Atelier\Diagram\Sequence\MessageArrow;
use Atelier\Diagram\Sequence\SequenceDiagramBuilder;

$diagram = Diagram::sequence()
    ->title('Checkout')
    ->autonumber()
    ->actor('User', 'Customer')
    ->participant('Api', 'API')
    ->participant('Db', 'Database')
    ->message('User', 'Api', 'Pay')
    ->activate('Api')
    ->noteOver('Api', 'Unique index on cart id', 'Db')
    ->loop('Up to 3 times', fn (SequenceDiagramBuilder $retry) => $retry
        ->message('Api', 'Db', 'INSERT order')
        ->alt([
            'Saved' => fn (SequenceDiagramBuilder $saved) => $saved
                ->message('Db', 'Api', 'id', MessageArrow::Dashed),
            'Conflict' => fn (SequenceDiagramBuilder $conflict) => $conflict
                ->message('Db', 'Api', 'duplicate key', MessageArrow::DashedCross),
        ]))
    ->message('Api', 'User', 'Receipt', MessageArrow::Dashed)
    ->deactivate('Api')
    ->diagram();

return $diagram;
