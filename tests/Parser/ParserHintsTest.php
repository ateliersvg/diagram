<?php

declare(strict_types=1);

namespace Atelier\Diagram\Tests\Parser;

use Atelier\Diagram\Diagram;
use Atelier\Diagram\Exception\ParseException;
use Atelier\Diagram\Parser\FlowchartParser;
use Atelier\Diagram\Parser\MermaidGrammarRegistry;
use Atelier\Diagram\Parser\MermaidParser;
use Atelier\Diagram\Parser\Support\ParseErrors;
use Atelier\Diagram\Parser\Support\Preamble;
use Atelier\Diagram\Parser\Support\SyntaxHints;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(SyntaxHints::class)]
#[CoversClass(ParseErrors::class)]
#[CoversClass(MermaidParser::class)]
#[CoversClass(MermaidGrammarRegistry::class)]
#[CoversClass(Preamble::class)]
#[CoversClass(FlowchartParser::class)]
final class ParserHintsTest extends TestCase
{
    /**
     * @return iterable<string, array{string, string}>
     */
    public static function mistakes(): iterable
    {
        yield 'a flowchart link with one dash' => ["flowchart LR\n    A -> B\n", 'Unsupported flowchart syntax: a link takes two dashes, as in "A --> B"'];
        yield 'a shape in braces' => ["flowchart LR\n    A@{ shape: rect }\n", 'the "@{ shape: … }" form is not supported; write the shape in brackets'];
        yield 'a link both ways' => ["flowchart LR\n    A <--> B\n", 'bidirectional links are not supported'];
        yield 'a circle-ended link' => ["flowchart LR\n    A --o B\n", 'circle-ended links are not supported'];
        yield 'a slanted shape' => ["flowchart LR\n    A[/Input/]\n", 'slanted shapes such as "[/Label/]" are not supported'];
        yield 'a markdown node label' => ["flowchart LR\n    A[\"`**Bold**`\"]\n", 'Markdown labels are not supported; write the label without backticks'];
        yield 'a markdown link label' => ["flowchart LR\n    A -->|\"`*go*`\"| B\n", 'Markdown labels are not supported'];
        yield 'a state transition with one dash' => ["stateDiagram-v2\n    A -> B\n", 'Unsupported state diagram syntax: a transition takes two dashes'];
        yield 'a concurrency region' => ["stateDiagram-v2\n    A --> B\n    --\n", 'concurrency regions ("--") are not supported'];
        yield 'a created participant' => ["sequenceDiagram\n    destroy A\n", 'participant creation and destruction are not supported'];
        yield 'a box' => ["sequenceDiagram\n    box Aqua Group\n", '"box" groups are not supported'];
        yield 'excluded days' => ["gantt\n    weekend friday\n    A : 2026-01-05, 1d\n", 'move task dates and are not supported'];
        yield 'a vertical marker' => ["gantt\n    A : crit, vert, 2026-01-05, 1d\n", 'the "vert" tag is not supported'];
        yield 'a block arrow' => ["block\n    a<[\"Next\"]>(right)\n", 'block arrows are not supported'];
        yield 'another mistake' => ["pie\n    slices\n", 'Unsupported pie chart syntax at line 2'];
        yield 'a dash and an arrow in a label' => ["flowchart LR\n    A[\"a->b\"] --o B\n", 'circle-ended links are not supported'];
        yield 'a dash and an arrow in a link label' => ["flowchart LR\n    A -->|a->b| B@{ shape: rect }\n", 'the "@{ shape: … }" form is not supported'];
        yield 'a dash and an arrow in a bracket' => ["flowchart LR\n    A[x->y] --o B\n", 'circle-ended links are not supported'];
        yield 'a dash and an arrow in a state note' => ["stateDiagram-v2\n    note \"a->b\" as N\n", 'Unsupported state diagram syntax at line 2'];
        yield 'autonumber with three decimals' => ["sequenceDiagram\n    autonumber 1.125\n    A->>B: hi\n", 'Unsupported sequence diagram syntax at line 2'];
        yield 'a semicolon right after an autonumber number' => ["sequenceDiagram\n    autonumber 10;\n    A->>B: hi\n", 'Mermaid reads no ";" right after an autonumber number'];
        yield 'a semicolon right after an autonumber step' => ["sequenceDiagram\n    autonumber 10 5;\n    A->>B: hi\n", 'Mermaid reads no ";" right after an autonumber number'];
        yield 'a group span before its label' => ["block-beta\n    block:g:2[\"Label\"]\n        a\n    end\n", 'Mermaid reads the span after the label, as in "block:id[\\"Label\\"]:2"'];
        yield 'an order in a branch name' => ["gitGraph\n    branch \"my order: 1\"\n", 'Unsupported gitGraph syntax at line 2'];
    }

    #[DataProvider('mistakes')]
    public function testACommonMistakeSaysWhatToWriteInstead(string $source, string $message): void
    {
        $this->assertStringContainsString($message, self::failure($source)->getMessage());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function presentation(): iterable
    {
        yield 'a state default class' => ["stateDiagram-v2\n    [*] --> A\n    classDef default fill:#f00\n"];
        yield 'a state style on an unknown state' => ["stateDiagram-v2\n    [*] --> A\n    style B fill:#f00\n"];
        yield 'an entity style with a dot' => ["erDiagram\n    A\n    style A stroke-width:1.5px\n"];
        yield 'a block class given before its block' => ["block-beta\n    class A hot\n    A\n"];
        yield 'a flowchart click' => ["flowchart LR\n    A --> B\n    click A call f()\n"];
        yield 'a flowchart style the grammar rejects' => ["flowchart LR\n    A --> B\n    style A fill:rgb(1,2,3)\n"];
        yield 'a class css class on an unknown class' => ["classDiagram\n    class A\n    cssClass \"B\" hot\n"];
    }

    #[DataProvider('presentation')]
    public function testAStrictParseSaysALenientOneWouldDropAPresentationStatement(string $source): void
    {
        $exception = self::failure($source);

        $this->assertStringContainsString('; it only changes the look: parse with strict: false to drop it at line', $exception->getMessage());
        $this->assertStringEndsWith('parse with strict: false to drop it', $exception->getDiagnostic()->message);
        $this->assertInstanceOf(ParseException::class, $exception->getPrevious());
        $this->assertTrue(Diagram::tryFromMermaid($source, strict: false)->isSuccess(), 'A lenient parse drops it.');
    }

    public function testAStatementThatChangesMoreThanTheLookGetsNoLenientHint(): void
    {
        $this->assertStringNotContainsString('strict: false', self::failure("stateDiagram-v2\n    A -> B\n")->getMessage());
        $this->assertStringNotContainsString('strict: false', self::failure("classDiagram\n    class A:::foo junk\n")->getMessage(), 'A lenient parse strips the class and still rejects the rest.');
        $this->assertStringNotContainsString('strict: false', self::failure("stateDiagram-v2\n    A:::hot\n")->getMessage(), 'A lenient parse strips the class and keeps the line.');
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function headers(): iterable
    {
        yield 'another case' => ['stateDiagram-V2', 'Unknown diagram header "stateDiagram-V2", did you mean "stateDiagram-v2"?'];
        yield 'a header cut short' => ['sequence', 'Unknown diagram header "sequence", did you mean "sequenceDiagram"?'];
        yield 'a header with more' => ['journeys', 'Unknown diagram header "journeys", did you mean "journey"?'];
        yield 'a letter off' => ['gant', 'Unknown diagram header "gant", did you mean "gantt"?'];
        yield 'two letters off' => ['kanbna', 'Unknown diagram header "kanbna", did you mean "kanban"?'];
        yield 'the start of several' => ['C4Con', 'Unknown diagram header "C4Con", did you mean "C4Context" or "C4Container"?'];
        yield 'a header and more' => ['graphviz', 'Unknown diagram header, expected "stateDiagram-v2"'];
        yield 'two letters off a short word' => ['pets', 'Unknown diagram header, expected "stateDiagram-v2"'];
        yield 'a Mermaid type in another case' => ['Info', 'Unknown diagram header, expected "stateDiagram-v2"'];
        yield 'a Mermaid type not read here' => ['xychart-beta', 'Mermaid "xychart-beta" diagrams are not supported, expected "stateDiagram-v2"'];
        yield 'too short to guess' => ['pi', 'Unknown diagram header, expected "stateDiagram-v2"'];
        yield 'nothing near' => ['whiteboard', 'Unknown diagram header, expected "stateDiagram-v2"'];
    }

    #[DataProvider('headers')]
    public function testAnUnknownHeaderSuggestsTheOneMeant(string $header, string $message): void
    {
        $exception = self::failure($header."\n    a\n");

        $this->assertStringStartsWith($message, $exception->getMessage());
        $this->assertSame('parser.unknown_header', $exception->getDiagnostic()->code);
        $this->assertSame(1, $exception->getLineNumber());
    }

    public function testTheHintsAreStaticOnly(): void
    {
        $constructor = new \ReflectionMethod(SyntaxHints::class, '__construct');

        $this->assertTrue($constructor->isPrivate());
        $constructor->invoke((new \ReflectionClass(SyntaxHints::class))->newInstanceWithoutConstructor());
        $this->assertNull(SyntaxHints::for('pie chart', 'A -> B'));
    }

    private static function failure(string $source): ParseException
    {
        try {
            Diagram::fromMermaid($source);
        } catch (ParseException $exception) {
            return $exception;
        }

        self::fail('Expected a ParseException for: '.$source);
    }
}
