<?php

declare(strict_types=1);

/*
 * Draws the example of every diagram type page, from docs/examples, in the
 * default and the dark theme:
 *
 *   examples/output/types/<type>.svg
 *   examples/output/types/<type>-dark.svg
 *
 * A type with a Mermaid example (<type>.mmd) is read from it; Venn diagrams,
 * which have none, are built in PHP (<type>.php).
 */

use Atelier\Diagram\Diagram;
use Atelier\Diagram\Theme\Theme;

require dirname(__DIR__).'/vendor/autoload.php';

$examples = dirname(__DIR__).'/docs/examples';
$outputDir = __DIR__.'/output/types';
if (!is_dir($outputDir) && !mkdir($outputDir, 0o755, true)) {
    throw new RuntimeException(sprintf('Cannot create output directory: %s', $outputDir));
}

foreach (glob($examples.'/*.php') ?: [] as $builder) {
    $type = basename($builder, '.php');
    $mermaid = $examples.'/'.$type.'.mmd';

    $diagram = is_file($mermaid)
        ? Diagram::fromMermaid((string) file_get_contents($mermaid))
        : (static fn (): mixed => require $builder)();
    if (!$diagram instanceof Diagram) {
        throw new RuntimeException(sprintf('%s does not return a Diagram.', $builder));
    }

    $diagram->saveSvg($outputDir.'/'.$type.'.svg', Theme::default());
    $diagram->saveSvg($outputDir.'/'.$type.'-dark.svg', Theme::dark());
    echo 'Wrote '.$outputDir.'/'.$type.'.svg and its dark twin'.\PHP_EOL;
}
