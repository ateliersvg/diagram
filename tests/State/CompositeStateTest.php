<?php

declare(strict_types=1);

namespace Atelier\Diagram\Tests\State;

use Atelier\Diagram\Diagram;
use Atelier\Diagram\Exception\InvalidArgumentException;
use Atelier\Diagram\Exception\InvalidDiagramException;
use Atelier\Diagram\Exception\ParseException;
use Atelier\Diagram\Layout\State\StateLayoutEngine;
use Atelier\Diagram\Model\Direction;
use Atelier\Diagram\Parser\StateDiagramParser;
use Atelier\Diagram\Renderer\Markdown\StateDiagramSerializer;
use Atelier\Diagram\Renderer\Svg\SvgRenderer;
use Atelier\Diagram\Scene\GroupNode;
use Atelier\Diagram\Scene\OrientedTextNode;
use Atelier\Diagram\Scene\PathNode;
use Atelier\Diagram\Scene\RectNode;
use Atelier\Diagram\Scene\TextNode;
use Atelier\Diagram\State\State;
use Atelier\Diagram\State\StateDiagram;
use Atelier\Diagram\State\StateDiagramBuilder;
use Atelier\Diagram\State\StateKind;
use Atelier\Diagram\State\StateNote;
use Atelier\Diagram\Theme\Theme;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(State::class)]
#[CoversClass(StateKind::class)]
#[CoversClass(StateNote::class)]
#[CoversClass(StateDiagram::class)]
#[CoversClass(StateDiagramBuilder::class)]
#[CoversClass(StateDiagramParser::class)]
#[CoversClass(StateDiagramSerializer::class)]
#[CoversClass(StateLayoutEngine::class)]
final class CompositeStateTest extends TestCase
{
    private const string SOURCE = <<<'MERMAID'
        ---
        title: Checkout session
        ---
        stateDiagram-v2
            direction LR
            [*] --> Idle
            state "Checking out" as Checkout {
                [*] --> Cart
                state Payment {
                    direction TB
                    [*] --> Card
                    Card --> [*]
                }
                Cart --> Payment : confirm
            }
            Idle --> Checkout : add to cart
            state ready <<choice>>
            Checkout --> ready
            ready --> Paid : authorized
            ready --> Idle : declined
            state split <<fork>>
            Paid --> split
            state merge <<join>>
            split --> Pack
            split --> Invoice
            Pack --> merge
            Invoice --> merge
            merge --> [*]
            note right of Idle: Waits for a visitor
            note left of Paid
                Money is captured
                before packing
            end note

        MERMAID;

    public function testParsesCompositesPseudoStatesAndNotes(): void
    {
        $diagram = (new StateDiagramParser())->parse(self::SOURCE);

        $this->assertSame('Checkout session', $diagram->title?->text);
        $this->assertSame(Direction::LeftToRight, $diagram->direction);

        $states = [];
        foreach ($diagram->states as $state) {
            $states[$state->id] = $state;
        }
        $this->assertSame(['Idle', 'Checkout', 'ready', 'Paid', 'split', 'merge', 'Pack', 'Invoice'], array_keys($states));
        $this->assertSame(StateKind::Choice, $states['ready']->kind);
        $this->assertSame(StateKind::Fork, $states['split']->kind);
        $this->assertSame(StateKind::Join, $states['merge']->kind);

        $checkout = $states['Checkout'];
        $this->assertSame('Checking out', $checkout->label);
        $this->assertNotNull($checkout->composite);
        // A composite flows like its parent until it says otherwise.
        $this->assertSame(Direction::LeftToRight, $checkout->composite->direction);
        $this->assertSame(['Cart', 'Payment'], array_map(static fn (State $state): string => $state->id, $checkout->composite->states));
        $this->assertSame(Direction::TopToBottom, $checkout->composite->states[1]->composite?->direction);

        $this->assertSame(
            [['Idle', 'Waits for a visitor', false], ['Paid', "Money is captured\nbefore packing", true]],
            array_map(static fn (StateNote $note): array => [$note->state, $note->text, $note->left], $diagram->notes),
        );
    }

    public function testSerializesBackToTheSameSource(): void
    {
        $serializer = new StateDiagramSerializer();
        $parser = new StateDiagramParser();

        $this->assertSame(self::SOURCE, $serializer->serialize($parser->parse(self::SOURCE)));
    }

    public function testTheBuilderProducesTheParsedModel(): void
    {
        $built = (new StateDiagramBuilder())
            ->initial('Idle')
            ->composite('Checkout', static fn (StateDiagramBuilder $inner) => $inner
                ->initial('Cart')
                ->transition('Cart', 'Paid', 'pay'), 'Checking out')
            ->transition('Idle', 'Checkout')
            ->choice('ready')
            ->transition('Checkout', 'ready')
            ->fork('split')
            ->join('merge')
            ->noteRightOf('Idle', 'Waits')
            ->noteLeftOf('Idle', 'Quiet')
            ->build();

        $parsed = (new StateDiagramParser())->parse((new StateDiagramSerializer())->serialize($built));

        $this->assertEquals($built, $parsed);
    }

    public function testAStateIdIsUniqueAcrossTheTree(): void
    {
        $this->expectException(InvalidDiagramException::class);
        $this->expectExceptionMessage('State "Cart" is declared in two scopes; transitions cannot cross a composite state boundary.');

        (new StateDiagramBuilder())
            ->composite('Checkout', static fn (StateDiagramBuilder $inner) => $inner->initial('Cart'))
            ->transition('Checkout', 'Cart')
            ->build();
    }

    public function testACrossingTransitionIsReportedAtTheHeader(): void
    {
        try {
            (new StateDiagramParser())->parse("stateDiagram-v2\n    state A {\n        [*] --> B\n    }\n    A --> B\n");
            $this->fail('Expected a ParseException.');
        } catch (ParseException $exception) {
            $this->assertSame('parser.semantic_error', $exception->getDiagnostic()->code);
            $this->assertStringContainsString('declared in two scopes', $exception->getMessage());
        }
    }

    public function testRedeclaringAStateKeepsItsKind(): void
    {
        $diagram = (new StateDiagramBuilder())->choice('ready')->transition('A', 'ready')->state('ready')->build();

        $this->assertSame(StateKind::Choice, $diagram->states[0]->kind);
    }

    public function testACompositeCannotBecomeAPseudoState(): void
    {
        $this->expectException(InvalidDiagramException::class);

        (new StateDiagramBuilder())->composite('A', static fn (StateDiagramBuilder $inner) => $inner->state('B'))->choice('A');
    }

    public function testUnclosedCompositeAndNoteAreReported(): void
    {
        foreach ([
            "stateDiagram-v2\n    state A {\n        [*] --> B\n" => 2,
            "stateDiagram-v2\n    A --> B\n    note right of A\n        never closed\n" => 3,
            "stateDiagram-v2\n    A --> B\n    }\n" => 3,
        ] as $source => $line) {
            try {
                (new StateDiagramParser())->parse($source);
                $this->fail('Expected a ParseException.');
            } catch (ParseException $exception) {
                $this->assertSame($line, $exception->getDiagnostic()->span->startLine);
            }
        }
    }

    public function testAnEmptyCompositeIsReportedOnItsOpeningLine(): void
    {
        try {
            (new StateDiagramParser())->parse("stateDiagram-v2\n    A --> B\n    state C {\n    }\n");
            $this->fail('Expected a ParseException.');
        } catch (ParseException $exception) {
            $this->assertSame(3, $exception->getLineNumber());
            $this->assertStringContainsString('Composite state "C" is empty', $exception->getMessage());
        }
    }

    public function testAStateLeftToTransitionsKeepsItsPlaceBeforeAPseudoState(): void
    {
        $diagram = (new StateDiagramBuilder())->transition('A', 'C')->choice('C')->build();
        $mermaid = (new StateDiagramSerializer())->serialize($diagram);

        $this->assertSame(['A', 'C'], array_map(static fn (State $state): string => $state->id, (new StateDiagramParser())->parse($mermaid)->states));
        $this->assertSame($mermaid, (new StateDiagramSerializer())->serialize((new StateDiagramParser())->parse($mermaid)));
    }

    public function testANoteWithACarriageReturnIsWrittenAsABlock(): void
    {
        $diagram = (new StateDiagramBuilder())->state('A')->noteRightOf('A', "a\rb")->build();

        $this->assertStringContainsString("note right of A\n        a\n        b\n    end note", (new StateDiagramSerializer())->serialize($diagram));
    }

    public function testAPseudoStateHasNoLabel(): void
    {
        foreach ([
            static fn (): StateDiagramBuilder => (new StateDiagramBuilder())->state('R', 'Ready?')->choice('R'),
            static fn (): StateDiagramBuilder => (new StateDiagramBuilder())->fork('F')->state('F', 'Split'),
        ] as $build) {
            try {
                $build();
                $this->fail('Expected an InvalidDiagramException.');
            } catch (InvalidDiagramException $exception) {
                $this->assertStringContainsString('label', $exception->getMessage());
            }
        }
        $this->assertSame(StateKind::Choice, (new StateDiagramBuilder())->state('R')->choice('R')->build()->states[0]->kind);
    }

    public function testACompositeIsDrawnAsABoxAroundItsOwnLayout(): void
    {
        $theme = Theme::default();
        $inner = (new StateDiagramBuilder())->initial('Cart')->transition('Cart', 'Paid')->build();
        $scene = (new StateLayoutEngine())->layout(
            (new StateDiagramBuilder())->transition('Idle', 'Checkout')->composite('Checkout', $inner, 'Checking out')->build(),
            $theme,
        );
        $alone = (new StateLayoutEngine())->layout($inner, $theme);

        $groups = array_values(array_filter($scene->nodes, static fn ($node): bool => $node instanceof GroupNode));
        $this->assertCount(1, $groups);
        $this->assertGreaterThan(0.0, $groups[0]->translateX);
        $this->assertGreaterThan(0.0, $groups[0]->translateY);
        $this->assertContains('Cart', array_map(static fn (TextNode $node): string => $node->text, array_values(array_filter($groups[0]->children, static fn ($node): bool => $node instanceof TextNode))));

        // The frame is at least as large as the nested layout with tighter margins.
        $frame = array_values(array_filter($scene->nodes, static fn ($node): bool => $node instanceof RectNode))[1];
        $this->assertGreaterThan($alone->height - 4.0 * 4.0 * $theme->spacingUnit, $frame->height);
        $this->assertStringContainsString('transform="translate(', (new SvgRenderer())->render($scene));
    }

    public function testPseudoStatesAndNotesAreDrawn(): void
    {
        $scene = (new StateLayoutEngine())->layout(
            (new StateDiagramBuilder())->choice('ready')->transition('A', 'ready')->fork('split')->transition('ready', 'split')->noteRightOf('A', "Line one\nLine two")->build(),
            Theme::default(),
        );

        $texts = array_map(static fn (TextNode $node): string => $node->text, array_values(array_filter($scene->nodes, static fn ($node): bool => $node instanceof TextNode)));
        $this->assertSame(['A', 'Line one', 'Line two'], $texts);
        // The choice diamond is the one closed path that is not an arrowhead triangle.
        $closed = array_filter($scene->nodes, static fn ($node): bool => $node instanceof PathNode && 4 === substr_count($node->data, ' L ') + 1 && str_ends_with($node->data, 'Z'));
        $this->assertCount(1, $closed);
    }

    public function testAReversedDirectionMirrorsTheFlow(): void
    {
        $position = static function (Direction $direction): array {
            $scene = (new StateLayoutEngine())->layout((new StateDiagramBuilder())->direction($direction)->transition('A', 'B')->build(), Theme::default());
            $texts = array_values(array_filter($scene->nodes, static fn ($node): bool => $node instanceof TextNode));

            return [$texts[0]->x, $texts[0]->y, $texts[1]->x, $texts[1]->y];
        };

        [, $ay, , $by] = $position(Direction::BottomToTop);
        $this->assertGreaterThan($by, $ay);
        [$ax, , $bx] = $position(Direction::RightToLeft);
        $this->assertGreaterThan($bx, $ax);
    }

    public function testABackEdgeThatWouldCutThroughACompositeTakesALane(): void
    {
        $engine = new StateLayoutEngine();
        $lanes = static fn (StateDiagram $diagram): int => \count(array_filter(
            $engine->layout($diagram, Theme::default())->nodes,
            static fn ($node): bool => $node instanceof PathNode && str_contains($node->data, ' Q '),
        ));

        // Around plain states a back edge keeps its arch.
        $this->assertSame(0, $lanes((new StateDiagramBuilder())->transition('A', 'B')->transition('B', 'C')->transition('C', 'A')->build()));

        // `ready --> Idle` would arch through the tall Checkout composite.
        $this->assertSame(1, $lanes((new StateDiagramParser())->parse(self::SOURCE)));
    }

    public function testAPlainStateDeclarationNamesAState(): void
    {
        $diagram = (new StateDiagramParser())->parse("stateDiagram-v2\n    state Idle\n    Idle --> Done\n");

        $this->assertSame(['Idle', 'Done'], array_map(static fn (State $state): string => $state->id, $diagram->states));
    }

    public function testALabelOnARightToLeftEdgeStaysUpright(): void
    {
        $scene = (new StateLayoutEngine())->layout(
            (new StateDiagramParser())->parse("stateDiagram-v2\n    direction RL\n    Draft --> Review : submit\n"),
            Theme::default(),
        );

        $labels = array_values(array_filter($scene->nodes, static fn ($node): bool => $node instanceof OrientedTextNode && 'submit' === $node->text));
        $this->assertCount(1, $labels);
        $this->assertLessThanOrEqual(90.0, abs($labels[0]->rotationDegrees));
    }

    public function testANoteOnAStateOutsideTheDiagramIsLeftOut(): void
    {
        $diagram = new StateDiagram(Direction::TopToBottom, [new State('A')], [], notes: [new StateNote('Ghost', 'Lost')]);

        $scene = (new StateLayoutEngine())->layout($diagram, Theme::default());
        $this->assertSame([], array_values(array_filter($scene->nodes, static fn ($node): bool => ($node instanceof TextNode || $node instanceof OrientedTextNode) && 'Lost' === $node->text)));

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('note references unknown state "Ghost"');
        (new StateDiagramSerializer())->serialize($diagram);
    }

    #[DataProvider('invalidParts')]
    public function testRejectsEmptyParts(\Closure $build, string $message): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage($message);

        $build();
    }

    /**
     * @return iterable<string, array{\Closure(): mixed, string}>
     */
    public static function invalidParts(): iterable
    {
        yield 'blank state label' => [static fn (): State => new State('A', '  '), 'State "A" label must be a non-empty string.'];
        yield 'note without a state' => [static fn (): StateNote => new StateNote(' ', 'Text'), 'State note must name a state.'];
        yield 'pseudo-state holding a composite' => [static fn (): State => new State('c', null, StateKind::Choice, new StateDiagram(Direction::TopToBottom, [new State('X')], [])), 'State "c" cannot be both a choice and a composite.'];
        yield 'note without text' => [static fn (): StateNote => new StateNote('A', ' '), 'State note text must be non-empty.'];
    }

    public function testAPseudoStateCannotBecomeAComposite(): void
    {
        $this->expectException(InvalidDiagramException::class);
        $this->expectExceptionMessage('State "ready" is a choice and cannot become a composite.');

        (new StateDiagramBuilder())->choice('ready')->composite('ready', static fn (StateDiagramBuilder $inner): StateDiagramBuilder => $inner->transition('A', 'B'));
    }

    public function testAPseudoStateKeepsItsKind(): void
    {
        $this->expectException(InvalidDiagramException::class);
        $this->expectExceptionMessage('State "split" is a fork and cannot become a join.');

        (new StateDiagramBuilder())->fork('split')->join('split');
    }

    public function testDeclaringAPseudoStateAgainOrAfterItsFirstUseIsAccepted(): void
    {
        $diagram = (new StateDiagramBuilder())
            ->transition('Paid', 'split')
            ->fork('split')
            ->fork('split')
            ->build();

        $this->assertSame(StateKind::Fork, $diagram->states[1]->kind);
    }

    #[DataProvider('conflictingDeclarations')]
    public function testTheParserReportsAConflictingDeclarationWhereItIsWritten(string $source, string $message, int $line): void
    {
        try {
            (new StateDiagramParser())->parse($source);
            $this->fail('Expected a ParseException.');
        } catch (ParseException $exception) {
            $this->assertSame('parser.semantic_error', $exception->getDiagnostic()->code);
            $this->assertStringStartsWith($message, $exception->getMessage());
            $this->assertSame($line, $exception->getLineNumber());
        }
    }

    /**
     * @return iterable<string, array{string, string, int}>
     */
    public static function conflictingDeclarations(): iterable
    {
        yield 'choice, then composite' => ["stateDiagram-v2\n    state c <<choice>>\n    state c {\n        X --> Y\n    }\n", 'State "c" is a choice and cannot become a composite', 3];
        yield 'choice, then fork' => ["stateDiagram-v2\n    state A <<choice>>\n    state A <<fork>>\n", 'State "A" is a choice and cannot become a fork', 3];
    }

    public function testANoteOnSeveralLinesLeavesBlankRowsOut(): void
    {
        $mermaid = Diagram::of(Diagram::state()->transition('A', 'B')->noteRightOf('A', "Waits\n\nfor a visitor")->build())->toMermaid();
        $note = Diagram::fromMermaid($mermaid)->getModel();

        $this->assertInstanceOf(StateDiagram::class, $note);
        $this->assertSame("Waits\nfor a visitor", $note->notes[0]->text);
    }

    #[DataProvider('noteRowsMermaidMisreads')]
    public function testANoteRowMermaidWouldMisreadIsRejected(string $text, string $reading): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('holds a row Mermaid reads as "'.$reading.'"');

        Diagram::of(Diagram::state()->transition('A', 'B')->noteRightOf('A', $text)->build())->toMermaid();
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function noteRowsMermaidMisreads(): iterable
    {
        yield 'comment' => ["Waits\n%% for a visitor", 'a comment'];
        yield 'end of the note' => ["Waits\nend note", 'end note'];
    }

    public function testABackEdgeKeepsClearOfANoteBesideItsState(): void
    {
        $scene = (new StateLayoutEngine())->layout((new StateDiagramParser())->parse("stateDiagram-v2\n    A --> B\n    B --> A\n    note right of A: hi\n"), Theme::default());

        $note = self::noteFrame($scene->nodes);
        foreach ($scene->nodes as $node) {
            if ($node instanceof PathNode && str_contains($node->data, ' Q ')) {
                $this->assertFalse(self::pathCrosses($node->data, $note), $node->data);
            }
        }
    }

    public function testASelfLoopKeepsClearOfTheNextVertexInItsRank(): void
    {
        $scene = (new StateLayoutEngine())->layout((new StateDiagramParser())->parse("stateDiagram-v2\n    A --> A : again\n    note right of A: hi\n"), Theme::default());

        $note = self::noteFrame($scene->nodes);
        $loop = array_values(array_filter($scene->nodes, static fn ($node): bool => $node instanceof PathNode && str_contains($node->data, ' C ')))[0];
        $this->assertFalse(self::pathCrosses($loop->data, $note), $loop->data);
        $label = array_values(array_filter($scene->nodes, static fn ($node): bool => $node instanceof TextNode && 'again' === $node->text))[0];
        $this->assertLessThan($note[0], $label->x);
    }

    /**
     * @param list<\Atelier\Diagram\Scene\NodeInterface> $nodes
     *
     * @return array{0: float, 1: float, 2: float, 3: float} left, top, right, bottom
     */
    private static function noteFrame(array $nodes): array
    {
        $note = array_values(array_filter($nodes, static fn ($node): bool => $node instanceof RectNode && 2.0 === $node->cornerRadius))[0];

        return [$note->x, $note->y, $note->x + $note->width, $note->y + $note->height];
    }

    /**
     * Whether any point of the path, control points and points sampled along its segments, falls inside the frame.
     *
     * @param array{0: float, 1: float, 2: float, 3: float} $frame
     */
    private static function pathCrosses(string $data, array $frame): bool
    {
        preg_match_all('/(-?[0-9.]+) (-?[0-9.]+)/', $data, $match, \PREG_SET_ORDER);
        $points = array_map(static fn (array $pair): array => [(float) $pair[1], (float) $pair[2]], $match);
        for ($k = 1, $n = \count($points); $k < $n; ++$k) {
            for ($step = 0; $step <= 10; ++$step) {
                $x = $points[$k - 1][0] + ($points[$k][0] - $points[$k - 1][0]) * $step / 10;
                $y = $points[$k - 1][1] + ($points[$k][1] - $points[$k - 1][1]) * $step / 10;
                if ($x > $frame[0] && $x < $frame[2] && $y > $frame[1] && $y < $frame[3]) {
                    return true;
                }
            }
        }

        return false;
    }
}
