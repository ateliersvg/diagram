<?php

use Atelier\Diagram\Diagram;
use Atelier\Diagram\Git\CommitType;

$diagram = Diagram::git()
    ->title('Release history')
    ->commit('init')
    ->branch('feature')
    ->commit('parser')
    ->commit('fix', tag: 'beta')
    ->checkout('main')
    ->commit('docs')
    ->cherryPick('fix')
    ->merge('feature', tag: 'v1.0', type: CommitType::Highlight)
    ->commit('revert', type: CommitType::Reverse)
    ->diagram();

return $diagram;
