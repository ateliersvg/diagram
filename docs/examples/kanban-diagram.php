<?php

use Atelier\Diagram\Diagram;

$diagram = Diagram::kanban()
    ->title('Delivery board')
    ->column('todo', 'Todo')
    ->card('todo', 'REQ-1', 'Write parser')
    ->card('todo', 'UI-2', 'Review SVG output', ticket: 'MC-2037', assigned: 'knsv', priority: 'High')
    ->column('doing', 'Doing')
    ->card('doing', 'LAY-3', 'Layout docs')
    ->column('done', 'Done')
    ->card('done', 'SCN-1', 'Scene renderer')
    ->diagram();

return $diagram;
