<?php

declare(strict_types=1);

namespace Atelier\Diagram\Tests\Parser;

use Atelier\Diagram\Parser\ArchitectureDiagramParser;
use Atelier\Diagram\Parser\BlockDiagramParser;
use Atelier\Diagram\Parser\C4DiagramParser;
use Atelier\Diagram\Parser\ClassDiagramParser;
use Atelier\Diagram\Parser\ErDiagramParser;
use Atelier\Diagram\Parser\FlowchartParser;
use Atelier\Diagram\Parser\GitGraphParser;
use Atelier\Diagram\Parser\JourneyDiagramParser;
use Atelier\Diagram\Parser\KanbanDiagramParser;
use Atelier\Diagram\Parser\MermaidParser;
use Atelier\Diagram\Parser\SequenceDiagramParser;
use Atelier\Diagram\Parser\StateDiagramParser;
use Atelier\Diagram\Parser\TimelineDiagramParser;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(C4DiagramParser::class)]
#[CoversClass(ErDiagramParser::class)]
#[CoversClass(ClassDiagramParser::class)]
#[CoversClass(TimelineDiagramParser::class)]
#[CoversClass(StateDiagramParser::class)]
#[CoversClass(SequenceDiagramParser::class)]
#[CoversClass(KanbanDiagramParser::class)]
#[CoversClass(GitGraphParser::class)]
#[CoversClass(FlowchartParser::class)]
#[CoversClass(BlockDiagramParser::class)]
#[CoversClass(ArchitectureDiagramParser::class)]
#[CoversClass(JourneyDiagramParser::class)]
final class FrontmatterTitleTest extends TestCase
{
    #[DataProvider('bodies')]
    public function testEveryGrammarWithATitleReadsItFromTheFrontmatter(string $body): void
    {
        $model = (new MermaidParser())->parse("---\ntitle: Launch plan\n---\n".$body."\n");

        $this->assertTrue(property_exists($model, 'title'));
        $this->assertSame('Launch plan', $model->title?->text);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function bodies(): iterable
    {
        yield 'architecture' => ["architecture\n    component App [App]"];
        yield 'block' => ["block\n    block A [A]"];
        yield 'flowchart' => ["flowchart TD\n    A --> B"];
        yield 'git' => ["gitGraph\n    commit"];
        yield 'kanban' => ["kanban\n    todo [Todo]\n        a [Task]"];
        yield 'sequence' => ["sequenceDiagram\n    A->>B: hi"];
        yield 'state' => ["stateDiagram-v2\n    A --> B"];
        yield 'timeline' => ["timeline\n    section S\n        2026 : Event"];
        yield 'class' => ["classDiagram\n    class A"];
        yield 'er' => ["erDiagram\n    A ||--o{ B : has"];
        yield 'journey' => ["journey\n    section Browse\n        Open page: 5: Me"];
        yield 'c4' => ["C4Context\n    Person(a, \"A\")"];
    }
}
