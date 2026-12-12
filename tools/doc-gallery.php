<?php

declare(strict_types=1);

/*
 * The text of docs/gallery.md: every type page's example in the five
 * presets, from the figures tools/doc-figures.php draws.
 * tools/generate-doc-figures.php writes it; tests/Docs/DocFiguresTest checks
 * that the committed page is exactly this text.
 */

/** @var array<string, array{title: string, preset: string}> $pages */
$pages = require __DIR__.'/doc-pages.php';

$presets = ['default' => '', 'dark' => '-dark', 'blueprint' => null, 'mono' => null, 'neutral' => null];

$lines = [
    '---',
    'order: 36',
    'title: Gallery',
    'description: Every diagram type in each of the five theme presets.',
    '---',
    '# Gallery',
    '',
    'Every type page\'s example, unchanged, in the five presets. Click a type for its page; open an image for its full size.',
    'This page is written by `php tools/generate-doc-figures.php`.',
    '',
    '| Type | `default()` | `dark()` | `blueprint()` | `mono()` | `neutral()` |',
    '|---|---|---|---|---|---|',
];

foreach ($pages as $page => $info) {
    $cells = ['['.$info['title'].'](diagrams/'.$page.'.md)'];
    foreach ($presets as $preset => $suffix) {
        $image = null === $suffix ? 'images/gallery/'.$page.'-'.$preset.'.svg' : 'images/'.$page.$suffix.'.svg';
        $cells[] = '<a href="'.$image.'"><img src="'.$image.'" width="160" alt="'.$info['title'].' example, '.$preset.' preset"></a>';
    }
    $lines[] = '| '.implode(' | ', $cells).' |';
}

$lines[] = '';
$lines[] = 'See [Theming](guides/theming.md) for the values each preset sets.';

return implode("\n", $lines)."\n";
