<?php

declare(strict_types=1);

/*
 * Every figure of the documentation, as a closure that draws it.
 *
 * Returns figure path (relative to docs/images, without ".svg") => closure
 * returning the SVG. tools/generate-doc-figures.php writes them;
 * tests/Docs/DocFiguresTest checks that the committed files are exactly what
 * these closures draw, so a figure cannot drift from its source.
 *
 * A type page's figures are drawn from its example in docs/examples: the
 * Mermaid source (<page>.mmd) when the type has one, the builder (<page>.php)
 * otherwise. The page quotes the same files. Each figure has a Theme::default()
 * version and a Theme::dark() twin, both plain colours on an opaque canvas.
 */

use Atelier\Diagram\Diagram;
use Atelier\Diagram\Theme\Theme;

$root = dirname(__DIR__);
$examples = $root.'/docs/examples';

$source = static function (string $page) use ($examples): string {
    $source = file_get_contents($examples.'/'.$page.'.mmd');
    if (false === $source) {
        throw new RuntimeException(sprintf('Cannot read docs/examples/%s.mmd.', $page));
    }

    return $source;
};

$example = static function (string $page) use ($examples, $source): Diagram {
    if (is_file($examples.'/'.$page.'.mmd')) {
        return Diagram::fromMermaid($source($page));
    }

    $diagram = (static fn (string $file): mixed => require $file)($examples.'/'.$page.'.php');
    if (!$diagram instanceof Diagram) {
        throw new RuntimeException(sprintf('docs/examples/%s.php must return a Diagram.', $page));
    }

    return $diagram;
};

$presets = [
    'default' => Theme::default(...),
    'dark' => Theme::dark(...),
    'blueprint' => Theme::blueprint(...),
    'mono' => Theme::mono(...),
    'neutral' => Theme::neutral(...),
];

/*
 * Page => the preset its Themes section shows, other than default() and
 * dark(), which every page shows already.
 */
$pages = [
    'flowchart' => 'blueprint',
    'state-diagram' => 'neutral',
    'sequence-diagram' => 'mono',
    'class-diagram' => 'blueprint',
    'er-diagram' => 'neutral',
    'requirement-diagram' => 'mono',
    'c4-diagram' => 'neutral',
    'architecture-diagram' => 'blueprint',
    'block-diagram' => 'mono',
    'gantt-chart' => 'neutral',
    'timeline-diagram' => 'blueprint',
    'git-graph' => 'mono',
    'journey-diagram' => 'neutral',
    'pie-chart' => 'mono',
    'venn-diagram' => 'blueprint',
    'mindmap-diagram' => 'neutral',
    'kanban-diagram' => 'blueprint',
];

$figures = [];
foreach ($pages as $page => $preset) {
    $figures[$page] = static fn (): string => $example($page)->toSvg(Theme::default());
    $figures[$page.'-dark'] = static fn (): string => $example($page)->toSvg(Theme::dark());
    $figures[$page.'-theme'] = static fn (): string => $example($page)->toSvg($presets[$preset]());
}

// Variants a page shows in its "Layout and options" section.
$figures['flowchart-direction'] = static fn (): string => Diagram::fromMermaid(str_replace('flowchart TD', 'flowchart LR', $source('flowchart')))->toSvg(Theme::default());
$figures['state-diagram-direction'] = static fn (): string => Diagram::fromMermaid(str_replace("    direction LR\n", '', $source('state-diagram')))->toSvg(Theme::default());
$figures['venn-diagram-two-sets'] = static fn (): string => $example('venn-diagram-two-sets')->toSvg(Theme::default());

// One diagram in every preset, for the theming guide.
foreach ($presets as $name => $preset) {
    $figures['theme-'.$name] = static fn (): string => $example('state-diagram')->toSvg($preset());
}

// The README hero: exactly the Quick start source.
$quickStart = static function () use ($root): string {
    $readme = (string) file_get_contents($root.'/README.md');
    if (1 !== preg_match('/^## Quick start$.*?<<<\'MERMAID\'\R(.*?)\RMERMAID;/ms', $readme, $match)) {
        throw new RuntimeException('Could not find the Quick start source in README.md.');
    }

    return $match[1];
};
$figures['readme/quick-start-light'] = static fn (): string => Diagram::fromMermaid($quickStart())->toSvg(Theme::default());
$figures['readme/quick-start-dark'] = static fn (): string => Diagram::fromMermaid($quickStart())->toSvg(Theme::dark());

return $figures;
