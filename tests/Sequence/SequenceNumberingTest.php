<?php

declare(strict_types=1);

namespace Atelier\Diagram\Tests\Sequence;

use Atelier\Diagram\Diagram;
use Atelier\Diagram\Exception\InvalidArgumentException;
use Atelier\Diagram\Exception\ParseException;
use Atelier\Diagram\Layout\Sequence\SequenceLayoutEngine;
use Atelier\Diagram\Parser\SequenceDiagramParser;
use Atelier\Diagram\Renderer\Markdown\SequenceDiagramSerializer;
use Atelier\Diagram\Sequence\Message;
use Atelier\Diagram\Sequence\Participant;
use Atelier\Diagram\Sequence\SequenceDiagram;
use Atelier\Diagram\Sequence\SequenceDiagramBuilder;
use Atelier\Diagram\Sequence\SequenceNumbering;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(SequenceNumbering::class)]
#[CoversClass(SequenceDiagram::class)]
#[CoversClass(SequenceDiagramBuilder::class)]
#[CoversClass(SequenceDiagramParser::class)]
#[CoversClass(SequenceDiagramSerializer::class)]
#[CoversClass(SequenceLayoutEngine::class)]
final class SequenceNumberingTest extends TestCase
{
    /**
     * @return iterable<string, array{string, list<string>}>
     */
    public static function numberings(): iterable
    {
        yield 'every message' => ["sequenceDiagram\n    autonumber\n    A->>B: a\n    B->>A: b\n", ['1', '2']];
        yield 'from the second message, which is the second' => ["sequenceDiagram\n    A->>B: a\n    autonumber\n    B->>A: b\n", ['2']];
        yield 'turned off, counting on' => ["sequenceDiagram\n    autonumber\n    A->>B: a\n    autonumber off\n    B->>A: b\n    autonumber\n    A->>B: c\n", ['1', '3']];
        yield 'a start and a step' => ["sequenceDiagram\n    autonumber 10 5\n    A->>B: a\n    B->>A: b\n", ['10', '15']];
        yield 'a start alone sets the step back to 1' => ["sequenceDiagram\n    autonumber 10 5\n    A->>B: a\n    autonumber 100\n    B->>A: b\n    A->>B: c\n", ['10', '100', '101']];
        yield 'a step of zero keeps the step' => ["sequenceDiagram\n    autonumber 10 5\n    A->>B: a\n    autonumber 100 0\n    B->>A: b\n    A->>B: c\n", ['10', '100', '105']];
        yield 'a plain autonumber keeps the count and the step' => ["sequenceDiagram\n    autonumber 10 5\n    A->>B: a\n    autonumber off\n    B->>A: b\n    autonumber\n    A->>B: c\n", ['10', '20']];
        yield 'a large number in plain digits' => ["sequenceDiagram\n    autonumber 12345678901234.5\n    A->>B: a\n", ['12345678901234.5']];
        yield 'decimals' => ["sequenceDiagram\n    autonumber 0.5 0.25\n    A->>B: a\n    B->>A: b\n", ['0.5', '0.75']];
        yield 'a zero start keeps the count' => ["sequenceDiagram\n    A->>B: a\n    autonumber 0 0\n    B->>A: b\n", ['2']];
        yield 'after the last message' => ["sequenceDiagram\n    A->>B: a\n    autonumber\n", []];
        yield 'off before every message' => ["sequenceDiagram\n    autonumber off\n    A->>B: a\n", []];
    }

    /**
     * @param list<string> $numbers
     */
    #[DataProvider('numberings')]
    public function testMessagesAreNumberedWhereMermaidNumbersThem(string $source, array $numbers): void
    {
        $diagram = Diagram::fromMermaid($source);
        preg_match_all('/<text[^>]*font-weight="bold"[^>]*>([^<]*)</', $diagram->toSvg(), $match);

        $this->assertSame($numbers, $match[1]);
        $this->assertSame($diagram->toMermaid(), Diagram::fromMermaid($diagram->toMermaid())->toMermaid());
    }

    public function testTheNumberingIsWrittenRightBeforeTheMessageItAppliesTo(): void
    {
        $source = "sequenceDiagram\n    participant A\n    participant B\n    A->>B: a\n    autonumber 10 5\n    loop retry\n    B->>A: b\n    autonumber off\n    end\n    A->>B: c\n    autonumber\n";

        $this->assertSame(
            "sequenceDiagram\n    participant A\n    participant B\n    A->>B: a\n    loop retry\n    autonumber 10 5\n    B->>A: b\n    end\n    autonumber off\n    A->>B: c\n    autonumber\n",
            Diagram::fromMermaid($source)->toMermaid(),
            'Between two messages, where it sits among block boundaries changes no number.',
        );
    }

    public function testOnePlainAutonumberFirstIsTheUsualNumbering(): void
    {
        $diagram = (new SequenceDiagramBuilder())->autonumber()->message('A', 'B', 'a')->build();

        $this->assertTrue($diagram->autonumber);
        $this->assertEquals([new SequenceNumbering(0)], $diagram->numbering);
        $this->assertFalse((new SequenceDiagramBuilder())->autonumber(false)->message('A', 'B', 'a')->build()->autonumber);
        $this->assertSame([], (new SequenceDiagramBuilder())->autonumber(false)->message('A', 'B', 'a')->build()->numbering);
        $this->assertEquals([new SequenceNumbering(1, true, 3.0)], (new SequenceDiagramBuilder())->message('A', 'B', 'a')->autonumber(start: 3)->build()->numbering);
    }

    public function testANumberingBuiltByHandIsWrittenAsItReadsBack(): void
    {
        $participants = [new Participant('A', 'A'), new Participant('B', 'B')];
        $messages = [new Message('A', 'B', 'a')];
        foreach ([[new SequenceNumbering(0)], [new SequenceNumbering(0, false)], [new SequenceNumbering(0, true, 0.0)], [new SequenceNumbering(0, false), new SequenceNumbering(1)]] as $numbering) {
            $written = (new SequenceDiagramSerializer())->serialize(new SequenceDiagram($participants, $messages, numbering: $numbering));

            $this->assertSame($written, Diagram::fromMermaid($written)->toMermaid());
        }
    }

    public function testANumberMermaidReadsOnlyAfterASpaceIsRejected(): void
    {
        $this->expectException(ParseException::class);

        (new SequenceDiagramParser())->parse("sequenceDiagram\n    autonumber 10\t5\n    A->>B: a\n");
    }

    public function testANumberingIsChecked(): void
    {
        $participants = [new Participant('A', 'A'), new Participant('B', 'B')];
        $messages = [new Message('A', 'B', 'a')];
        foreach ([
            'Sequence numbering must apply from message 0 or later, got -1.' => static fn () => new SequenceNumbering(-1),
            'Sequence numbering that hides the numbers takes no start or step.' => static fn () => new SequenceNumbering(0, false, 1.0),
            'Sequence numbering takes a step only after a start.' => static fn () => new SequenceNumbering(0, true, null, 2.0),
            'Sequence numbering takes a number of zero or more with at most two decimals, got -1.' => static fn () => new SequenceNumbering(0, true, -1.0),
            'Sequence numbering takes a number of zero or more with at most two decimals, got 0.125.' => static fn () => new SequenceNumbering(0, true, 1.0, 0.125),
            'Sequence diagram takes autonumber or a numbering, not both.' => static fn () => new SequenceDiagram($participants, $messages, autonumber: true, numbering: [new SequenceNumbering(0)]),
            'Sequence numbering must follow the messages in order, within the diagram.' => static fn () => new SequenceDiagram($participants, $messages, numbering: [new SequenceNumbering(2)]),
            'Sequence numbering must follow the messages in order, within the diagram' => static fn () => new SequenceDiagram($participants, $messages, numbering: [new SequenceNumbering(1), new SequenceNumbering(0)]),
        ] as $message => $build) {
            try {
                $build();
                $this->fail('Expected an InvalidArgumentException for: '.$message);
            } catch (InvalidArgumentException $exception) {
                $this->assertStringStartsWith($message, $exception->getMessage());
            }
        }
    }

    public function testANumberMermaidCannotReadIsRejected(): void
    {
        $this->expectException(ParseException::class);
        $this->expectExceptionMessage('Unsupported sequence diagram syntax at line 2');

        (new SequenceDiagramParser())->parse("sequenceDiagram\n    autonumber 1.125\n    A->>B: a\n");
    }
}
