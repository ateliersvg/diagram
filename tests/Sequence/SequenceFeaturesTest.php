<?php

declare(strict_types=1);

namespace Atelier\Diagram\Tests\Sequence;

use Atelier\Diagram\Exception\InvalidArgumentException;
use Atelier\Diagram\Exception\ParseException;
use Atelier\Diagram\Layout\Sequence\SequenceLayoutEngine;
use Atelier\Diagram\Model\ArrowHead;
use Atelier\Diagram\Parser\SequenceDiagramParser;
use Atelier\Diagram\Renderer\Markdown\SequenceDiagramSerializer;
use Atelier\Diagram\Scene\CircleNode;
use Atelier\Diagram\Scene\LineNode;
use Atelier\Diagram\Scene\PathNode;
use Atelier\Diagram\Scene\RectNode;
use Atelier\Diagram\Scene\TextNode;
use Atelier\Diagram\Sequence\MessageArrow;
use Atelier\Diagram\Sequence\NotePlacement;
use Atelier\Diagram\Sequence\SequenceBlock;
use Atelier\Diagram\Sequence\SequenceBlockKind;
use Atelier\Diagram\Sequence\SequenceDiagram;
use Atelier\Diagram\Sequence\SequenceDiagramBuilder;
use Atelier\Diagram\Sequence\SequenceNote;
use Atelier\Diagram\Theme\Theme;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(MessageArrow::class)]
#[CoversClass(NotePlacement::class)]
#[CoversClass(SequenceBlock::class)]
#[CoversClass(SequenceBlockKind::class)]
#[CoversClass(SequenceNote::class)]
#[CoversClass(SequenceDiagram::class)]
#[CoversClass(SequenceDiagramBuilder::class)]
#[CoversClass(SequenceDiagramParser::class)]
#[CoversClass(SequenceDiagramSerializer::class)]
#[CoversClass(SequenceLayoutEngine::class)]
final class SequenceFeaturesTest extends TestCase
{
    #[DataProvider('arrows')]
    public function testParsesAndSerializesEachArrow(string $token, MessageArrow $arrow, bool $dashed, ArrowHead $head): void
    {
        $diagram = (new SequenceDiagramParser())->parse("sequenceDiagram\n    A".$token."B: ping\n");

        $this->assertSame($arrow, $diagram->messages[0]->arrow);
        $this->assertSame($dashed, $arrow->isDashed());
        $this->assertSame($head, $arrow->head());
        $this->assertStringEndsWith('    A'.$token."B: ping\n", (new SequenceDiagramSerializer())->serialize($diagram));
    }

    /**
     * @return iterable<string, array{string, MessageArrow, bool, ArrowHead}>
     */
    public static function arrows(): iterable
    {
        yield 'solid arrow' => ['->>', MessageArrow::Solid, false, ArrowHead::Arrow];
        yield 'dashed arrow' => ['-->>', MessageArrow::Dashed, true, ArrowHead::Arrow];
        yield 'solid line' => ['->', MessageArrow::SolidLine, false, ArrowHead::None];
        yield 'dashed line' => ['-->', MessageArrow::DashedLine, true, ArrowHead::None];
        yield 'solid cross' => ['-x', MessageArrow::SolidCross, false, ArrowHead::Cross];
        yield 'dashed cross' => ['--x', MessageArrow::DashedCross, true, ArrowHead::Cross];
        yield 'solid async' => ['-)', MessageArrow::SolidAsync, false, ArrowHead::Open];
        yield 'dashed async' => ['--)', MessageArrow::DashedAsync, true, ArrowHead::Open];
    }

    public function testParsesActorsNotesAndAutonumber(): void
    {
        $diagram = (new SequenceDiagramParser())->parse(<<<'MERMAID'
            sequenceDiagram
                autonumber
                actor U as User
                participant A as API
                Note over U,A: Checkout starts
                U->>A: Pay
                Note right of A: Idempotent
                note left of U: Waits
            MERMAID);

        $this->assertTrue($diagram->autonumber);
        $this->assertTrue($diagram->participants[0]->actor);
        $this->assertFalse($diagram->participants[1]->actor);
        $this->assertSame(
            [['Checkout starts', ['U', 'A'], NotePlacement::Over, -1], ['Idempotent', ['A'], NotePlacement::RightOf, 0], ['Waits', ['U'], NotePlacement::LeftOf, 0]],
            array_map(static fn (SequenceNote $note): array => [$note->text, $note->participants, $note->placement, $note->afterMessageIndex], $diagram->notes),
        );
    }

    public function testActivationShorthandOpensOnTheReceiverAndClosesOnTheSender(): void
    {
        $diagram = (new SequenceDiagramParser())->parse("sequenceDiagram\n    A->>+B: ask\n    B-->>-A: answer\n");

        $this->assertCount(1, $diagram->activations);
        $this->assertSame(['B', 0, 1], [$diagram->activations[0]->participant, $diagram->activations[0]->firstMessageIndex, $diagram->activations[0]->lastMessageIndex]);
    }

    public function testParsesCriticalBreakAndRectBlocks(): void
    {
        $diagram = (new SequenceDiagramParser())->parse(<<<'MERMAID'
            sequenceDiagram
                rect rgb(191, 223, 255)
                    critical Payment
                        A->>B: charge
                    option Timeout
                        A->>B: cancel
                    end
                end
                break Out of stock
                    B-->>A: sorry
                end
            MERMAID);

        $this->assertSame(
            [[SequenceBlockKind::Critical, 'Payment', 0, 1], [SequenceBlockKind::Rect, 'rgb(191, 223, 255)', 0, 1], [SequenceBlockKind::Break, 'Out of stock', 2, 2]],
            array_map(static fn (SequenceBlock $block): array => [$block->kind, $block->label, $block->firstMessageIndex, $block->lastMessageIndex], $diagram->blocks),
        );
        $this->assertSame('Timeout', $diagram->blocks[0]->branches[1]->label);
    }

    public function testRectRejectsSomethingThatIsNotAColour(): void
    {
        $this->expectException(ParseException::class);
        $this->expectExceptionMessage('Sequence rect expects a colour');

        (new SequenceDiagramParser())->parse("sequenceDiagram\n    rect not a colour!\n    A->>B: x\n    end\n");
    }

    public function testOptionOutsideCriticalIsRejected(): void
    {
        try {
            (new SequenceDiagramParser())->parse("sequenceDiagram\n    loop L\n    A->>B: x\n    option Y\n    A->>B: y\n    end\n");
            $this->fail('Expected a ParseException.');
        } catch (ParseException $exception) {
            $this->assertSame('parser.branch_context', $exception->getDiagnostic()->code);
            $this->assertSame(4, $exception->getLineNumber());
        }
    }

    public function testNestedBlocksSerializeOutermostFirstAndRoundTrip(): void
    {
        $source = <<<'MERMAID'
            sequenceDiagram
                autonumber
                actor U as User
                participant A
                Note over U,A: Start
                loop Retry
                alt Saved
                U->>A: save
                else Conflict
                opt Notify
                A--xU: conflict
                Note right of A: Logged
                end
                end
                end

            MERMAID;
        $canonical = implode("\n", array_map(static fn (string $line): string => '' === $line || 'sequenceDiagram' === $line ? $line : '    '.ltrim($line), explode("\n", $source)));
        $serializer = new SequenceDiagramSerializer();
        $parser = new SequenceDiagramParser();

        $this->assertSame($canonical, $serializer->serialize($parser->parse($source)));
        $this->assertSame($canonical, $serializer->serialize($parser->parse($canonical)));
    }

    public function testClosureFragmentsComputeTheMessageRanges(): void
    {
        $diagram = (new SequenceDiagramBuilder())
            ->message('A', 'B', 'hello')
            ->loop('Retry', static fn (SequenceDiagramBuilder $loop) => $loop
                ->message('A', 'B', 'try')
                ->alt([
                    'Saved' => static fn (SequenceDiagramBuilder $saved) => $saved->message('B', 'A', 'ok', MessageArrow::Dashed),
                    'Conflict' => static fn (SequenceDiagramBuilder $conflict) => $conflict->message('B', 'A', 'no', MessageArrow::DashedCross),
                ]))
            ->highlight('rgb(0, 0, 0)', static fn (SequenceDiagramBuilder $shade) => $shade->message('A', 'B', 'bye'))
            ->build();

        [$alt, $loop, $rect] = $diagram->blocks;
        $this->assertSame([SequenceBlockKind::Alt, 'Saved', 2, 3], [$alt->kind, $alt->label, $alt->firstMessageIndex, $alt->lastMessageIndex]);
        $this->assertSame([['Saved', 2, 2], ['Conflict', 3, 3]], array_map(static fn ($branch): array => [$branch->label, $branch->firstMessageIndex, $branch->lastMessageIndex], $alt->branches));
        $this->assertSame([SequenceBlockKind::Loop, 1, 3], [$loop->kind, $loop->firstMessageIndex, $loop->lastMessageIndex]);
        $this->assertSame([SequenceBlockKind::Rect, 'rgb(0, 0, 0)', 4, 4], [$rect->kind, $rect->label, $rect->firstMessageIndex, $rect->lastMessageIndex]);
    }

    public function testClosureFragmentsMatchTheParsedForm(): void
    {
        $built = (new SequenceDiagramBuilder())
            ->par([
                'Email' => static fn (SequenceDiagramBuilder $b) => $b->message('A', 'B', 'mail'),
                'SMS' => static fn (SequenceDiagramBuilder $b) => $b->message('A', 'C', 'text'),
            ])
            ->opt('Audit', static fn (SequenceDiagramBuilder $b) => $b->message('A', 'D', 'log'))
            ->critical(['Commit' => static fn (SequenceDiagramBuilder $b) => $b->message('A', 'D', 'commit')])
            ->break('Failure', static fn (SequenceDiagramBuilder $b) => $b->message('D', 'A', 'abort'))
            ->build();

        $parsed = (new SequenceDiagramParser())->parse((new SequenceDiagramSerializer())->serialize($built));

        $this->assertEquals($built, $parsed);
    }

    public function testAnEmptyBranchIsRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Sequence alt branch "Nothing" must contain at least one message.');

        (new SequenceDiagramBuilder())->alt([
            'Something' => static fn (SequenceDiagramBuilder $b) => $b->message('A', 'B', 'x'),
            'Nothing' => static fn (SequenceDiagramBuilder $b) => $b,
        ]);
    }

    public function testNoteBuildersDeclareTheirParticipants(): void
    {
        $diagram = (new SequenceDiagramBuilder())
            ->noteOver('A', 'Alone')
            ->message('A', 'B', 'x')
            ->noteOver('A', 'Both', 'B')
            ->noteLeftOf('A', 'Left')
            ->noteRightOf('C', 'Right')
            ->build();

        $this->assertSame(['A', 'B', 'C'], array_map(static fn ($participant): string => $participant->id, $diagram->participants));
        $this->assertSame([-1, 0, 0, 0], array_map(static fn (SequenceNote $note): int => $note->afterMessageIndex, $diagram->notes));
    }

    public function testNoteValidation(): void
    {
        foreach ([
            static fn () => new SequenceNote(' ', ['A']),
            static fn () => new SequenceNote('x', ['A', 'B', 'C']),
            static fn () => new SequenceNote('x', ['A', 'B'], NotePlacement::LeftOf),
            static fn () => new SequenceNote('x', ['A'], NotePlacement::Over, -2),
        ] as $invalid) {
            try {
                $invalid();
                $this->fail('Expected an InvalidArgumentException.');
            } catch (InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function testNotesAndActorsAreDrawn(): void
    {
        $theme = Theme::default();
        $plain = (new SequenceLayoutEngine())->layout((new SequenceDiagramBuilder())->message('U', 'A', 'Pay')->build(), $theme);
        $rich = (new SequenceLayoutEngine())->layout(
            (new SequenceDiagramBuilder())->autonumber()->actor('U')->message('U', 'A', 'Pay')->noteRightOf('A', 'Idempotent')->build(),
            $theme,
        );

        $texts = array_map(static fn (TextNode $node): string => $node->text, array_values(array_filter($rich->nodes, static fn ($node): bool => $node instanceof TextNode)));
        $this->assertContains('Idempotent', $texts);
        $this->assertContains('1', $texts);
        // The actor head and the message number.
        $this->assertCount(2, array_filter($rich->nodes, static fn ($node): bool => $node instanceof CircleNode));
        // The note lengthens the diagram.
        $this->assertGreaterThan($plain->height, $rich->height);
    }

    public function testANestedBlockIsDrawnInsideItsParent(): void
    {
        $scene = (new SequenceLayoutEngine())->layout(
            (new SequenceDiagramBuilder())
                ->loop('Outer', static fn (SequenceDiagramBuilder $outer) => $outer
                    ->message('A', 'B', 'one')
                    ->opt('Inner', static fn (SequenceDiagramBuilder $inner) => $inner->message('B', 'A', 'two')))
                ->build(),
            Theme::default(),
        );

        $frames = array_values(array_filter($scene->nodes, static fn ($node): bool => $node instanceof RectNode && 6.0 === $node->cornerRadius));
        $this->assertCount(2, $frames);
        [$inner, $outer] = $frames[0]->width < $frames[1]->width ? [$frames[0], $frames[1]] : [$frames[1], $frames[0]];

        $this->assertGreaterThan($outer->x, $inner->x);
        $this->assertGreaterThan($outer->y, $inner->y);
        $this->assertLessThan($outer->x + $outer->width, $inner->x + $inner->width);
        $this->assertLessThan($outer->y + $outer->height, $inner->y + $inner->height);
    }

    public function testARectBlockPaintsItsColourBehindTheLifelines(): void
    {
        $scene = (new SequenceLayoutEngine())->layout(
            (new SequenceDiagramBuilder())->highlight('rgb(191, 223, 255)', static fn (SequenceDiagramBuilder $b) => $b->message('A', 'B', 'x'))->build(),
            Theme::default(),
        );

        $first = $scene->nodes[0];
        $this->assertInstanceOf(RectNode::class, $first);
        $this->assertSame('rgb(191, 223, 255)', $first->style->fill);
        $this->assertSame(0.35, $first->style->opacity);
    }

    public function testANoteOverTwoParticipantsSpansBothLifelines(): void
    {
        $theme = Theme::default();
        $scene = (new SequenceLayoutEngine())->layout(
            (new SequenceDiagramParser())->parse("sequenceDiagram\n    participant A\n    participant B\n    A->>B: Pay\n    Note over A,B: Ok\n"),
            $theme,
        );

        $boxes = array_values(array_filter($scene->nodes, static fn ($node): bool => $node instanceof RectNode));
        $participants = array_slice($boxes, 0, 2);
        $widest = max(array_map(static fn (RectNode $rect): float => $rect->width, $boxes));

        $this->assertGreaterThan($participants[1]->x - $participants[0]->x, $widest);
    }

    public function testALostMessageEndsInACross(): void
    {
        $scene = (new SequenceLayoutEngine())->layout(
            (new SequenceDiagramParser())->parse("sequenceDiagram\n    A-xB: lost\n"),
            Theme::default(),
        );

        $crosses = array_filter($scene->nodes, static fn ($node): bool => $node instanceof PathNode && 1 === preg_match('/^M \\S+ \\S+ L \\S+ \\S+ M \\S+ \\S+ L \\S+ \\S+$/', $node->data));
        $this->assertCount(1, $crosses);
    }

    public function testNestedBlocksOpeningOnTheSameMessageStackTheirHeaders(): void
    {
        $theme = Theme::default();
        $single = (new SequenceLayoutEngine())->layout(
            (new SequenceDiagramParser())->parse("sequenceDiagram\n    loop Retry\n    A->>B: x\n    end\n"),
            $theme,
        );
        $nested = (new SequenceLayoutEngine())->layout(
            (new SequenceDiagramParser())->parse("sequenceDiagram\n    loop Retry\n    alt Saved\n    A->>B: x\n    end\n    end\n"),
            $theme,
        );

        $this->assertGreaterThan($single->height, $nested->height);
    }

    public function testCriticalOpensItsFurtherBranchesWithOption(): void
    {
        $this->assertSame('option', SequenceBlockKind::Critical->branchKeyword());
        $this->assertSame('else', SequenceBlockKind::Alt->branchKeyword());
        $this->assertNull(SequenceBlockKind::Loop->branchKeyword());
    }

    public function testAFragmentNeedsABranch(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Sequence alt block must have at least one branch.');

        (new SequenceDiagramBuilder())->alt([]);
    }

    #[DataProvider('misplacedNotes')]
    public function testANoteMustStayInsideTheDiagram(SequenceNote $note, string $message): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage($message);

        $diagram = (new SequenceDiagramBuilder())->message('A', 'B', 'x')->build();
        new SequenceDiagram($diagram->participants, $diagram->messages, notes: [$note]);
    }

    /**
     * @return iterable<string, array{SequenceNote, string}>
     */
    public static function misplacedNotes(): iterable
    {
        yield 'unknown participant' => [new SequenceNote('Hi', ['Ghost']), 'Sequence note references unknown participant "Ghost".'];
        yield 'after the last message' => [new SequenceNote('Hi', ['A'], afterMessageIndex: 5), 'Sequence note references a message outside the diagram.'];
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function notesAtFragmentEdges(): iterable
    {
        $head = "sequenceDiagram\n    participant A\n    participant B\n";
        yield 'after end' => [$head."    loop L\n    A->>B: x\n    end\n    Note over A: after\n    A->>B: y\n"];
        yield 'first in a block' => [$head."    A->>B: w\n    loop L\n    Note over A: first\n    A->>B: x\n    end\n"];
        yield 'after else' => [$head."    alt ok\n    A->>B: m\n    else ko\n    Note over A: n\n    A->>B: m2\n    end\n"];
        yield 'between two ends' => [$head."    loop L\n    opt O\n    A->>B: x\n    end\n    Note over A: in loop\n    end\n    Note over A: last\n"];
    }

    #[DataProvider('notesAtFragmentEdges')]
    public function testANoteAtTheEdgeOfAFragmentKeepsItsPlace(string $source): void
    {
        $this->assertSame($source, (new SequenceDiagramSerializer())->serialize((new SequenceDiagramParser())->parse($source)));
    }

    public function testTheBuilderPlacesANoteAfterTheFragmentItFollows(): void
    {
        $diagram = (new SequenceDiagramBuilder())
            ->loop('L', static fn (SequenceDiagramBuilder $loop): SequenceDiagramBuilder => $loop->noteOver('A', 'first')->message('A', 'B', 'x'))
            ->noteOver('A', 'after')
            ->message('A', 'B', 'y')
            ->build();

        $this->assertSame([1, 1], array_map(static fn (SequenceNote $note): int => $note->boundaries, $diagram->notes));
        $this->assertStringContainsString("    loop L\n    Note over A: first\n    A->>B: x\n    end\n    Note over A: after\n", (new SequenceDiagramSerializer())->serialize($diagram));
    }

    public function testANoteAfterAFragmentIsDrawnBelowItsFrameAndANoteInsideWithinIt(): void
    {
        $scene = (new SequenceLayoutEngine())->layout((new SequenceDiagramParser())->parse("sequenceDiagram\n    A->>B: w\n    loop L\n    Note over A: inside\n    A->>B: x\n    end\n    Note over A: after\n    A->>B: y\n"), Theme::default());

        $frame = array_values(array_filter($scene->nodes, static fn ($node): bool => $node instanceof RectNode && 6.0 === $node->cornerRadius))[0];
        $notes = array_values(array_filter($scene->nodes, static fn ($node): bool => $node instanceof RectNode && 2.0 === $node->cornerRadius));
        $this->assertGreaterThan($frame->y, $notes[0]->y);
        $this->assertLessThan($frame->y + $frame->height, $notes[0]->y + $notes[0]->height);
        $this->assertGreaterThan($frame->y + $frame->height, $notes[1]->y);
    }

    public function testABlockWithoutABranchKeywordCannotHoldTwoBranches(): void
    {
        $diagram = new SequenceDiagram(
            [new \Atelier\Diagram\Sequence\Participant('A', 'A'), new \Atelier\Diagram\Sequence\Participant('B', 'B')],
            [new \Atelier\Diagram\Sequence\Message('A', 'B', 'x'), new \Atelier\Diagram\Sequence\Message('A', 'B', 'y')],
            blocks: [new SequenceBlock(SequenceBlockKind::Break, 'b', 0, 1, [new \Atelier\Diagram\Sequence\SequenceBlockBranch('a', 0, 0), new \Atelier\Diagram\Sequence\SequenceBlockBranch('c', 1, 1)])],
        );

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('a break block has a single branch');
        (new SequenceDiagramSerializer())->serialize($diagram);
    }

    public function testANoteBesideALifelineNamesOneParticipant(): void
    {
        $this->expectException(ParseException::class);
        $this->expectExceptionMessage('A sequence note beside a lifeline names one participant');

        (new SequenceDiagramParser())->parse("sequenceDiagram\n    A->>B: m\n    Note left of A,B: spans\n");
    }

    public function testHighlightTakesAColourTheParserReads(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Sequence rect expects a colour such as rgb(191, 223, 255), "light blue" given.');

        (new SequenceDiagramBuilder())->highlight('light blue', static fn (SequenceDiagramBuilder $b): SequenceDiagramBuilder => $b->message('A', 'B', 'x'));
    }

    public function testANoteBesideAnOuterLifelineGetsRoomOutsideIt(): void
    {
        $scene = (new SequenceLayoutEngine())->layout((new SequenceDiagramParser())->parse("sequenceDiagram\n    A->>B: m\n    B->>C: n\n    Note left of A: Validates the token\n    Note right of C: Logs the full request\n"), Theme::default());

        $lifelines = array_values(array_map(static fn (LineNode $line): float => $line->x1, array_filter($scene->nodes, static fn ($node): bool => $node instanceof LineNode && $node->x1 === $node->x2)));
        $notes = array_values(array_filter($scene->nodes, static fn ($node): bool => $node instanceof RectNode && 2.0 === $node->cornerRadius));
        $this->assertLessThan($lifelines[0], $notes[0]->x + $notes[0]->width);
        $this->assertGreaterThan($lifelines[2], $notes[1]->x);
        $this->assertLessThanOrEqual($scene->width, $notes[1]->x + $notes[1]->width);
    }

    public function testANoteAfterTheLastFragmentIsDrawnBelowItsFrame(): void
    {
        $scene = (new SequenceLayoutEngine())->layout((new SequenceDiagramParser())->parse("sequenceDiagram\n    loop L\n    A->>B: x\n    end\n    Note over A: last\n"), Theme::default());

        $frame = array_values(array_filter($scene->nodes, static fn ($node): bool => $node instanceof RectNode && 6.0 === $node->cornerRadius))[0];
        $note = array_values(array_filter($scene->nodes, static fn ($node): bool => $node instanceof RectNode && 2.0 === $node->cornerRadius))[0];
        $this->assertGreaterThan($frame->y + $frame->height, $note->y);
        $this->assertLessThanOrEqual($scene->height, $note->y + $note->height);
    }

    public function testANoteCountsNoNegativeBoundaries(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new SequenceNote('x', ['A'], NotePlacement::Over, 0, -1);
    }
}
