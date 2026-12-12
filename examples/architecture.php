<?php

declare(strict_types=1);

use Atelier\Diagram\Architecture\ArchitectureDiagram;
use Atelier\Diagram\Architecture\ArchitectureSide;
use Atelier\Diagram\Diagram;

require_once dirname(__DIR__).'/vendor/autoload.php';

function buildArchitectureDiagram(): ArchitectureDiagram
{
    return Diagram::architecture()
        ->title('Checkout platform')
        ->group('Users', 'Users')
        ->person('Customer', 'Customer', 'Users')
        ->group('Web', 'Web tier')
        ->component('App', 'Frontend app', 'Web')
        ->component('Api', 'Checkout API', 'Web')
        ->queue('Events', 'Domain events', 'Web')
        ->group('Data', 'Data tier')
        ->database('Orders', 'Orders DB', 'Data')
        ->database('Ledger', 'Ledger DB', 'Data')
        ->external('Stripe', 'Payment provider')
        // The sides an edge leaves and enters by place the services, as in Mermaid.
        ->relationship('Customer', 'App', 'uses', ArchitectureSide::Right, ArchitectureSide::Left)
        ->relationship('App', 'Api', 'calls', ArchitectureSide::Right, ArchitectureSide::Left)
        ->relationship('Api', 'Orders', 'writes', ArchitectureSide::Right, ArchitectureSide::Left)
        ->relationship('Api', 'Events', 'publishes', ArchitectureSide::Bottom, ArchitectureSide::Top)
        ->relationship('Api', 'Stripe', 'charges', ArchitectureSide::Top, ArchitectureSide::Bottom)
        ->relationship('Events', 'Ledger', 'feeds', ArchitectureSide::Right, ArchitectureSide::Left)
        ->build();
}

function architectureMermaid(): string
{
    return <<<'MERMAID'
        architecture
            title Checkout platform
            group Users [Users]
                person Customer [Customer]
                external Stripe [Payment provider]
            group Web [Web tier]
                component App [Frontend app]
                component Api [Checkout API]
                queue Events [Domain events]
            group Data [Data tier]
                database Orders [Orders DB]
                database Ledger [Ledger DB]
            Customer -> App : uses
            App -> Api : calls
            Api -> Orders : writes
            Api -> Ledger : posts
            Api -> Stripe : charges
            Api -> Events : publishes
        MERMAID;
}

$scriptFilename = $_SERVER['SCRIPT_FILENAME'] ?? '';
if (\is_string($scriptFilename) && __FILE__ === realpath($scriptFilename)) {
    $outputDir = __DIR__.'/output';
    if (!is_dir($outputDir) && !mkdir($outputDir, 0o755, true)) {
        throw new RuntimeException(sprintf('Cannot create output directory: %s', $outputDir));
    }

    $targets = [
        'architecture-builder.svg' => Diagram::of(buildArchitectureDiagram()),
        'architecture-parsed.svg' => Diagram::fromMermaid(architectureMermaid()),
    ];

    foreach ($targets as $name => $diagram) {
        $target = $outputDir.'/'.$name;
        $diagram->saveSvg($target);
        echo 'Wrote '.$target.\PHP_EOL;
    }

    $target = $outputDir.'/architecture.md';
    file_put_contents($target, Diagram::of(buildArchitectureDiagram())->toMarkdown());
    echo 'Wrote '.$target.\PHP_EOL;
}
