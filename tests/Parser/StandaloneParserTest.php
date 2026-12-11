<?php

declare(strict_types=1);

namespace Atelier\Diagram\Tests\Parser;

use Atelier\Diagram\Exception\ParseException;
use Atelier\Diagram\Parser\ArchitectureDiagramParser;
use Atelier\Diagram\Parser\BlockDiagramParser;
use Atelier\Diagram\Parser\C4DiagramParser;
use Atelier\Diagram\Parser\ClassDiagramParser;
use Atelier\Diagram\Parser\ErDiagramParser;
use Atelier\Diagram\Parser\FlowchartParser;
use Atelier\Diagram\Parser\GitGraphParser;
use Atelier\Diagram\Parser\JourneyDiagramParser;
use Atelier\Diagram\Parser\KanbanDiagramParser;
use Atelier\Diagram\Parser\MermaidDiagramParserInterface;
use Atelier\Diagram\Parser\MindmapDiagramParser;
use Atelier\Diagram\Parser\RequirementDiagramParser;
use Atelier\Diagram\Parser\SequenceDiagramParser;
use Atelier\Diagram\Parser\StateDiagramParser;
use Atelier\Diagram\Parser\Support\HeaderParser;
use Atelier\Diagram\Parser\Support\LineParserRunner;
use Atelier\Diagram\Parser\TimelineDiagramParser;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * A grammar parser used on its own, without the dispatcher, reads the same
 * preamble as Diagram::fromMermaid().
 */
#[CoversClass(ArchitectureDiagramParser::class)]
#[CoversClass(BlockDiagramParser::class)]
#[CoversClass(C4DiagramParser::class)]
#[CoversClass(ClassDiagramParser::class)]
#[CoversClass(ErDiagramParser::class)]
#[CoversClass(FlowchartParser::class)]
#[CoversClass(GitGraphParser::class)]
#[CoversClass(JourneyDiagramParser::class)]
#[CoversClass(KanbanDiagramParser::class)]
#[CoversClass(MindmapDiagramParser::class)]
#[CoversClass(RequirementDiagramParser::class)]
#[CoversClass(SequenceDiagramParser::class)]
#[CoversClass(StateDiagramParser::class)]
#[CoversClass(TimelineDiagramParser::class)]
#[CoversClass(HeaderParser::class)]
#[CoversClass(LineParserRunner::class)]
final class StandaloneParserTest extends TestCase
{
    #[DataProvider('grammars')]
    public function testReadsThePreamble(MermaidDiagramParserInterface $parser, string $body): void
    {
        $model = $parser->parse("---\ntitle: Launch plan\n---\n%% generated\n".$body);

        $this->assertIsObject($model);
    }

    #[DataProvider('grammars')]
    public function testRejectsASourceWithoutStatements(MermaidDiagramParserInterface $parser, string $_body): void
    {
        $this->expectException(ParseException::class);

        $parser->parse("---\ntitle: Launch plan\n---\n%% nothing else\n");
    }

    /**
     * @return iterable<string, array{MermaidDiagramParserInterface, string}>
     */
    public static function grammars(): iterable
    {
        yield 'architecture' => [new ArchitectureDiagramParser(), "architecture\n    accTitle: Services\n    component App [App]\n"];
        yield 'block' => [new BlockDiagramParser(), "block\n    accTitle: Blocks\n    block A [A]\n"];
        yield 'c4' => [new C4DiagramParser(), "C4Context\n    accTitle: Context\n    Person(a, \"A\")\n"];
        yield 'class' => [new ClassDiagramParser(), "classDiagram\n    accTitle: Classes\n    class A\n"];
        yield 'er' => [new ErDiagramParser(), "erDiagram\n    accTitle: Schema\n    A ||--o{ B : has\n"];
        yield 'flowchart' => [new FlowchartParser(), "flowchart TD\n    accTitle: Flow\n    A --> B\n"];
        yield 'git' => [new GitGraphParser(), "gitGraph\n    accTitle: History\n    commit\n"];
        yield 'journey' => [new JourneyDiagramParser(), "journey\n    accTitle: Journey\n    section Browse\n        Open page: 5: Me\n"];
        yield 'kanban' => [new KanbanDiagramParser(), "kanban\n    accTitle: Board\n    todo [Todo]\n        a [Task]\n"];
        yield 'mindmap' => [new MindmapDiagramParser(), "mindmap\n    accTitle: Ideas\n  root((Root))\n"];
        yield 'requirement' => [new RequirementDiagramParser(), "requirementDiagram\n    accTitle: Needs\n    requirement R {\n        id: 1\n    }\n"];
        yield 'sequence' => [new SequenceDiagramParser(), "sequenceDiagram\n    accTitle: Calls\n    A->>B: hi\n"];
        yield 'state' => [new StateDiagramParser(), "stateDiagram-v2\n    accTitle: States\n    A --> B\n"];
        yield 'timeline' => [new TimelineDiagramParser(), "timeline\n    accTitle: History\n    section S\n        Event : 2026\n"];
    }
}
