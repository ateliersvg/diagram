<?php

declare(strict_types=1);

/*
 * Checks a folder of Mermaid sources before you switch to this package: each
 * .mmd file is parsed in lenient mode, and every failure and warning is
 * printed with its line.
 *
 *   php examples/check-sources.php path/to/diagrams
 *
 * Without an argument it checks examples/mermaid.
 */

use Atelier\Diagram\Diagram;
use Atelier\Diagram\Parser\Support\ParserDiagnosticFormatter;

require dirname(__DIR__).'/vendor/autoload.php';

$folder = $argv[1] ?? __DIR__.'/mermaid';
$files = glob(rtrim($folder, '/').'/*.mmd') ?: [];

$failed = 0;
foreach ($files as $file) {
    $result = Diagram::tryFromMermaid((string) file_get_contents($file), strict: false);

    if ($result->isFailure()) {
        ++$failed;
        echo $file, ': ', ParserDiagnosticFormatter::format($result->getDiagnostic()), \PHP_EOL;
        continue;
    }

    foreach ($result->getWarnings() as $warning) {
        echo $file, ': ', ParserDiagnosticFormatter::format($warning), \PHP_EOL;
    }
}

echo \count($files) - $failed, ' of ', \count($files), ' sources read', \PHP_EOL;
exit($failed > 0 ? 1 : 0);
