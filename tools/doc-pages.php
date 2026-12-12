<?php

declare(strict_types=1);

/*
 * The diagram type pages, in the canonical order: page slug => its title and
 * the preset its Themes section shows besides default() and dark().
 *
 * tools/doc-figures.php draws their figures and tools/doc-gallery.php
 * writes docs/gallery.md from this list.
 */

return [
    'flowchart' => ['title' => 'Flowchart', 'preset' => 'blueprint'],
    'state-diagram' => ['title' => 'State', 'preset' => 'neutral'],
    'sequence-diagram' => ['title' => 'Sequence', 'preset' => 'mono'],
    'class-diagram' => ['title' => 'Class', 'preset' => 'blueprint'],
    'er-diagram' => ['title' => 'ER', 'preset' => 'neutral'],
    'requirement-diagram' => ['title' => 'Requirement', 'preset' => 'mono'],
    'c4-diagram' => ['title' => 'C4', 'preset' => 'neutral'],
    'architecture-diagram' => ['title' => 'Architecture', 'preset' => 'blueprint'],
    'block-diagram' => ['title' => 'Block', 'preset' => 'mono'],
    'gantt-chart' => ['title' => 'Gantt', 'preset' => 'neutral'],
    'timeline-diagram' => ['title' => 'Timeline', 'preset' => 'blueprint'],
    'git-graph' => ['title' => 'Git graph', 'preset' => 'mono'],
    'journey-diagram' => ['title' => 'Journey', 'preset' => 'neutral'],
    'pie-chart' => ['title' => 'Pie', 'preset' => 'mono'],
    'venn-diagram' => ['title' => 'Venn', 'preset' => 'blueprint'],
    'mindmap-diagram' => ['title' => 'Mindmap', 'preset' => 'neutral'],
    'kanban-diagram' => ['title' => 'Kanban', 'preset' => 'blueprint'],
];
