<?php

declare(strict_types=1);

namespace Atelier\Diagram\Tests\Parser;

use Atelier\Diagram\Diagram;
use Atelier\Diagram\Exception\InvalidArgumentException;
use Atelier\Diagram\Flow\Flowchart;
use Atelier\Diagram\Flow\FlowchartBuilder;
use Atelier\Diagram\Journey\JourneyDiagramBuilder;
use Atelier\Diagram\Parser\MermaidParser;
use Atelier\Diagram\Parser\Support\ParserValues;
use Atelier\Diagram\Renderer\Markdown\MarkdownRenderer;
use Atelier\Diagram\Renderer\Markdown\MermaidSerializable;
use Atelier\Diagram\Timeline\TimelineDiagramBuilder;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Mermaid's `<br>` is read as a line break in the model and written back as
 * `<br/>`, so parse, write, parse again lands on the same model.
 */
#[CoversClass(ParserValues::class)]
#[CoversClass(MermaidSerializable::class)]
#[CoversClass(\Atelier\Diagram\Renderer\Markdown\TimelineDiagramSerializer::class)]
final class LineBreakRoundTripTest extends TestCase
{
    /**
     * @return iterable<string, array{string, string}>
     */
    public static function sources(): iterable
    {
        yield 'flowchart node' => ["flowchart TD\n    A[\"one<br>two\"] -->|go<BR/>now| B{yes<br />no}\n", "one\ntwo"];
        yield 'sequence message' => ["sequenceDiagram\n    A->>B: GET /orders<br>with cookie\n", "GET /orders\nwith cookie"];
        yield 'state label' => ["stateDiagram-v2\n    state \"Waiting for<br>payment\" as W\n    [*] --> W\n", "Waiting for\npayment"];
        yield 'timeline event' => ["timeline\n    2024 : Steam <br>power\n", "Steam\npower"];
        yield 'mindmap node' => ["mindmap\n  root\n    On effectiveness<br/>and features\n", "On effectiveness\nand features"];
        yield 'block' => ["block-beta\n    a[\"Order<br>API\"]\n", "Order\nAPI"];
        yield 'class relation' => ["classDiagram\n    A --> B : bills<br>once\n", "bills\nonce"];
        yield 'er relationship' => ["erDiagram\n    A ||--o{ B : \"places<br>online\"\n", "places\nonline"];
        yield 'kanban card' => ["kanban\n    todo[To do]\n        c[Write<br>docs]\n", "Write\ndocs"];
    }

    #[DataProvider('sources')]
    public function testBrIsALineBreakAndTheRoundTripIsAFixedPoint(string $source, string $label): void
    {
        $parser = new MermaidParser();
        $renderer = new MarkdownRenderer();

        $model = $parser->parse($source);
        $this->assertStringContainsString(var_export($label, true), var_export($model, true));

        $written = $renderer->renderMermaid($model);
        $this->assertStringContainsString(str_replace("\n", str_starts_with($source, 'timeline') ? '<br>' : '<br/>', $label), $written);
        $this->assertEquals($model, $parser->parse($written));
        $this->assertSame($written, $renderer->renderMermaid($parser->parse($written)));
    }

    public function testATimelineReadsOnlyTheExactBrAsABreak(): void
    {
        $source = "timeline\n    2024 : Steam<br/>power : Water<BR>wheel : Wind<br>mill\n";

        $this->assertSame($source, Diagram::fromMermaid($source)->toMermaid());
    }

    public function testATimelineEventWithBrAsTextCannotBeWritten(): void
    {
        $this->expectException(InvalidArgumentException::class);

        (new TimelineDiagramBuilder())->event('a<br>b', '2024')->diagram()->toMermaid();
    }

    public function testBuilderBreaksAreWrittenAsTheyReadBack(): void
    {
        foreach (["a\n" => "a\n", "\na" => "\na", "a \n b" => "a\nb"] as $label => $read) {
            $written = (new FlowchartBuilder())->node('A', $label)->diagram()->toMermaid();
            $model = Diagram::fromMermaid($written)->getModel();
            \assert($model instanceof Flowchart);

            $this->assertSame($read, $model->nodes[0]->label, json_encode($label));
            $this->assertSame($written, Diagram::fromMermaid($written)->toMermaid(), json_encode($label));
        }
    }

    public function testABreakAtEitherEndOfAKanbanCardOrAStateIsKept(): void
    {
        foreach (["kanban\n  todo[To do]\n    c[<br/>a]\n    d[a<br/>]\n", "stateDiagram-v2\n    state \"<br/>Busy\" as B {\n        [*] --> W\n    }\n"] as $source) {
            $written = Diagram::fromMermaid($source)->toMermaid();

            $this->assertStringContainsString('<br/>', $written);
            $this->assertEquals(Diagram::fromMermaid($source)->getModel(), Diagram::fromMermaid($written)->getModel());
        }
    }

    public function testAJourneyTaskKeepsBrAsTextAndRejectsALineBreak(): void
    {
        $source = "journey\n    section S\n        Make tea<br>now: 5: Me\n";
        $this->assertStringContainsString('Make tea<br>now: 5: Me', Diagram::fromMermaid($source)->toMermaid());

        $this->expectException(InvalidArgumentException::class);
        (new JourneyDiagramBuilder())->section('S')->task("Make tea\nnow", 5, ['Me'])->diagram()->toMermaid();
    }
}
