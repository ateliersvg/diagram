<?php

declare(strict_types=1);

/*
 * A tour of the Mermaid the package reads: every source in examples/mermaid
 * is parsed, drawn, and written back as canonical Mermaid.
 *
 *   examples/output/mermaid-tour/<name>.svg   the drawing
 *   examples/output/mermaid-tour/<name>.mmd   the canonical form, which Mermaid reads too
 *
 * Sources are parsed in lenient mode: the presentation statements a strict
 * parse rejects (click, a style property outside the supported set) are
 * dropped and listed, and supported classDef, class, style and linkStyle
 * statements are drawn; see lenient-styles.mmd.
 */

use Atelier\Diagram\Diagram;
use Atelier\Diagram\Parser\Support\ParserDiagnosticFormatter;

require dirname(__DIR__).'/vendor/autoload.php';

$outputDir = __DIR__.'/output/mermaid-tour';
if (!is_dir($outputDir) && !mkdir($outputDir, 0o755, true)) {
    throw new RuntimeException(sprintf('Cannot create output directory: %s', $outputDir));
}

$sources = glob(__DIR__.'/mermaid/*.mmd');
if (false === $sources) {
    throw new RuntimeException('Cannot list examples/mermaid.');
}

foreach ($sources as $source) {
    $name = basename($source, '.mmd');
    $result = Diagram::tryFromMermaid((string) file_get_contents($source), strict: false);

    $diagram = $result->getModel();
    if (!$diagram instanceof Diagram) {
        $diagnostic = $result->getDiagnostic();
        echo $name.': '.(null === $diagnostic ? 'rejected' : ParserDiagnosticFormatter::format($diagnostic)).\PHP_EOL;
        continue;
    }

    $diagram->saveSvg($outputDir.'/'.$name.'.svg');
    file_put_contents($outputDir.'/'.$name.'.mmd', $diagram->toMermaid());
    echo 'Wrote '.$outputDir.'/'.$name.'.svg'.\PHP_EOL;

    foreach ($result->getWarnings() as $warning) {
        echo '  '.str_replace("\n", "\n  ", ParserDiagnosticFormatter::format($warning)).\PHP_EOL;
    }
}
