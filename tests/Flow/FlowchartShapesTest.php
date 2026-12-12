<?php

declare(strict_types=1);

namespace Atelier\Diagram\Tests\Flow;

use Atelier\Diagram\Diagram;
use Atelier\Diagram\Exception\InvalidArgumentException;
use Atelier\Diagram\Exception\ParseException;
use Atelier\Diagram\Flow\Flowchart;
use Atelier\Diagram\Flow\FlowchartBuilder;
use Atelier\Diagram\Flow\FlowEdge;
use Atelier\Diagram\Flow\FlowLine;
use Atelier\Diagram\Flow\FlowNode;
use Atelier\Diagram\Flow\FlowShape;
use Atelier\Diagram\Layout\Flow\FlowchartLayoutEngine;
use Atelier\Diagram\Model\ArrowHead;
use Atelier\Diagram\Model\Direction;
use Atelier\Diagram\Model\LineStyle;
use Atelier\Diagram\Parser\FlowchartParser;
use Atelier\Diagram\Renderer\Markdown\FlowchartSerializer;
use Atelier\Diagram\Scene\CircleNode;
use Atelier\Diagram\Scene\LineNode;
use Atelier\Diagram\Scene\PathNode;
use Atelier\Diagram\Scene\RectNode;
use Atelier\Diagram\Scene\TextNode;
use Atelier\Diagram\Theme\Theme;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(FlowShape::class)]
#[CoversClass(FlowLine::class)]
#[CoversClass(FlowNode::class)]
#[CoversClass(FlowEdge::class)]
#[CoversClass(FlowchartBuilder::class)]
#[CoversClass(FlowchartParser::class)]
#[CoversClass(FlowchartSerializer::class)]
#[CoversClass(FlowchartLayoutEngine::class)]
final class FlowchartShapesTest extends TestCase
{
    #[DataProvider('shapes')]
    public function testParsesAndSerializesEachShape(string $declaration, FlowShape $shape): void
    {
        $flowchart = (new FlowchartParser())->parse("flowchart TD\n    ".$declaration."\n");

        $this->assertSame($shape, $flowchart->nodes[0]->shape);
        $this->assertSame('Label', $flowchart->nodes[0]->label);
        $this->assertSame("flowchart TD\n    ".$declaration."\n", (new FlowchartSerializer())->serialize($flowchart));
    }

    /**
     * @return iterable<string, array{string, FlowShape}>
     */
    public static function shapes(): iterable
    {
        yield 'rectangle' => ['A[Label]', FlowShape::Rectangle];
        yield 'rounded' => ['A(Label)', FlowShape::Rounded];
        yield 'stadium' => ['A([Label])', FlowShape::Stadium];
        yield 'subroutine' => ['A[[Label]]', FlowShape::Subroutine];
        yield 'cylinder' => ['A[(Label)]', FlowShape::Cylinder];
        yield 'circle' => ['A((Label))', FlowShape::Circle];
        yield 'diamond' => ['A{Label}', FlowShape::Diamond];
        yield 'hexagon' => ['A{{Label}}', FlowShape::Hexagon];
    }

    #[DataProvider('links')]
    public function testParsesAndSerializesEachLink(string $link, FlowLine $line, ArrowHead $head): void
    {
        $flowchart = (new FlowchartParser())->parse("flowchart LR\n    A ".$link." B\n");

        $this->assertSame($line, $flowchart->edges[0]->line);
        $this->assertSame($head, $flowchart->edges[0]->head);
        $this->assertStringEndsWith('    A '.$link." B\n", (new FlowchartSerializer())->serialize($flowchart));
    }

    /**
     * @return iterable<string, array{string, FlowLine, ArrowHead}>
     */
    public static function links(): iterable
    {
        yield 'solid arrow' => ['-->', FlowLine::Solid, ArrowHead::Arrow];
        yield 'solid open' => ['---', FlowLine::Solid, ArrowHead::None];
        yield 'solid cross' => ['--x', FlowLine::Solid, ArrowHead::Cross];
        yield 'dotted cross' => ['-.-x', FlowLine::Dotted, ArrowHead::Cross];
        yield 'thick cross' => ['==x', FlowLine::Thick, ArrowHead::Cross];
        yield 'dotted arrow' => ['-.->', FlowLine::Dotted, ArrowHead::Arrow];
        yield 'dotted open' => ['-.-', FlowLine::Dotted, ArrowHead::None];
        yield 'thick arrow' => ['==>', FlowLine::Thick, ArrowHead::Arrow];
        yield 'thick open' => ['===', FlowLine::Thick, ArrowHead::None];
    }

    #[DataProvider('labelledLinks')]
    public function testReadsALinkLabelInEitherSpelling(string $statement, string $label, FlowLine $line): void
    {
        $edge = (new FlowchartParser())->parse("flowchart LR\n    ".$statement."\n")->edges[0];

        $this->assertSame($label, $edge->label?->text);
        $this->assertSame($line, $edge->line);
    }

    /**
     * @return iterable<string, array{string, string, FlowLine}>
     */
    public static function labelledLinks(): iterable
    {
        yield 'pipes' => ['A -->|yes| B', 'yes', FlowLine::Solid];
        yield 'quoted pipes' => ['A -->|"a | b"| B', 'a | b', FlowLine::Solid];
        yield 'inline solid' => ['A -- yes --> B', 'yes', FlowLine::Solid];
        yield 'inline dotted' => ['A -. maybe .-> B', 'maybe', FlowLine::Dotted];
        yield 'inline thick' => ['A == always ==> B', 'always', FlowLine::Thick];
        yield 'longer link' => ['A ---->|far| B', 'far', FlowLine::Solid];
    }

    public function testAChainDeclaresOneEdgePerHop(): void
    {
        $flowchart = (new FlowchartParser())->parse("flowchart LR\n    A[Start] --> B{Ready?} -->|yes| C([Ship])\n");

        $this->assertSame(['A', 'B', 'C'], array_map(static fn (FlowNode $node): string => $node->id, $flowchart->nodes));
        $this->assertSame([['A', 'B', null], ['B', 'C', 'yes']], array_map(static fn (FlowEdge $edge): array => [$edge->from, $edge->to, $edge->label?->text], $flowchart->edges));
        $this->assertSame(FlowShape::Diamond, $flowchart->nodes[1]->shape);
    }

    public function testAnAmpersandGroupFansOutOnBothSides(): void
    {
        $flowchart = (new FlowchartParser())->parse("flowchart LR\n    A & B --> C & D\n");

        $this->assertSame([['A', 'C'], ['A', 'D'], ['B', 'C'], ['B', 'D']], array_map(static fn (FlowEdge $edge): array => [$edge->from, $edge->to], $flowchart->edges));
    }

    public function testABareReferenceKeepsTheShapeDeclaredEarlier(): void
    {
        $flowchart = (new FlowchartParser())->parse("flowchart LR\n    A{Ready?}\n    A --> B\n    B --> A\n");

        $this->assertSame(FlowShape::Diamond, $flowchart->nodes[0]->shape);
        $this->assertSame('Ready?', $flowchart->nodes[0]->label);
    }

    #[DataProvider('headers')]
    public function testReadsTheHeaderKeywordAndDirection(string $header, Direction $direction): void
    {
        $this->assertSame($direction, (new FlowchartParser())->parse($header."\n    A --> B\n")->direction);
    }

    /**
     * @return iterable<string, array{string, Direction}>
     */
    public static function headers(): iterable
    {
        yield 'flowchart TD' => ['flowchart TD', Direction::TopToBottom];
        yield 'graph alias' => ['graph LR', Direction::LeftToRight];
        yield 'right to left' => ['flowchart RL', Direction::RightToLeft];
        yield 'bottom to top' => ['graph BT', Direction::BottomToTop];
        yield 'no direction' => ['flowchart', Direction::TopToBottom];
    }

    public function testATitleTravelsInFrontmatter(): void
    {
        $source = "---\ntitle: \"Order: flow\"\n---\nflowchart RL\n    A[Start]\n    B[End]\n    A --> B\n";
        $flowchart = (new FlowchartParser())->parse($source);

        $this->assertSame('Order: flow', $flowchart->title?->text);
        $this->assertSame($source, (new FlowchartSerializer())->serialize($flowchart));
    }

    public function testALabelHoldingSyntaxCharactersIsQuoted(): void
    {
        $flowchart = (new FlowchartBuilder())->node('A', 'call(x) | pipe')->edge('A', 'B', 'a [b]')->build();
        $mermaid = (new FlowchartSerializer())->serialize($flowchart);

        $this->assertStringContainsString('A["call(x) | pipe"]', $mermaid);
        $this->assertStringContainsString('A -->|"a [b]"| B', $mermaid);
        $this->assertSame($mermaid, (new FlowchartSerializer())->serialize((new FlowchartParser())->parse($mermaid)));
    }

    public function testASlantedShapeIsRejected(): void
    {
        $this->expectException(ParseException::class);
        $this->expectExceptionMessage('Unsupported flowchart syntax');

        (new FlowchartParser())->parse("flowchart TD\n    A[/Parallelogram/]\n");
    }

    public function testAnOpenArrowheadHasNoMermaidForm(): void
    {
        $flowchart = (new FlowchartBuilder())->edge('A', 'B', head: ArrowHead::Open)->build();

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('open arrowhead');

        (new FlowchartSerializer())->serialize($flowchart);
    }

    public function testASubgraphClosureCollectsTheNodesItTouches(): void
    {
        $flowchart = (new FlowchartBuilder())
            ->node('Cart')
            ->subgraph('pay', 'Payment', static fn (FlowchartBuilder $pay) => $pay
                ->edge('Cart', 'Card')
                ->subgraph('fraud', 'Fraud checks', static fn (FlowchartBuilder $fraud) => $fraud->node('Score', shape: FlowShape::Diamond))
                ->edge('Card', 'Score'))
            ->edge('Score', 'Done')
            ->build();

        [$fraud, $pay] = $flowchart->subgraphs;
        $this->assertSame(['fraud', ['Score'], 'pay', 1], [$fraud->id, $fraud->nodeIds, $fraud->parentId, $fraud->depth]);
        $this->assertSame(['pay', ['Cart', 'Card', 'Score'], null, 0], [$pay->id, $pay->nodeIds, $pay->parentId, $pay->depth]);
        $this->assertSame(FlowShape::Diamond, $flowchart->nodes[2]->shape);
    }

    public function testASubgraphClosureThatAddsNothingIsRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Flow subgraph "empty" must contain at least one node.');

        (new FlowchartBuilder())->subgraph('empty', 'Empty', static fn (FlowchartBuilder $builder) => $builder);
    }

    public function testDiagramWrapsTheBuiltModel(): void
    {
        $diagram = (new FlowchartBuilder())->edge('A', 'B')->diagram();

        $this->assertInstanceOf(Flowchart::class, $diagram->getModel());
    }

    public function testEachShapeIsDrawnWithItsOwnOutline(): void
    {
        $scene = (new FlowchartLayoutEngine())->layout(
            (new FlowchartBuilder())
                ->node('circle', 'Circle', FlowShape::Circle)
                ->node('diamond', 'Diamond', FlowShape::Diamond)
                ->node('stadium', 'Stadium', FlowShape::Stadium)
                ->node('sub', 'Subroutine', FlowShape::Subroutine)
                ->node('db', 'Database', FlowShape::Cylinder)
                ->build(),
            Theme::default(),
        );

        $circles = array_values(array_filter($scene->nodes, static fn ($node): bool => $node instanceof CircleNode));
        $this->assertCount(1, $circles);

        $paths = array_values(array_filter($scene->nodes, static fn ($node): bool => $node instanceof PathNode));
        $this->assertCount(3, $paths);
        $this->assertStringEndsWith('Z', $paths[0]->data);
        // A cylinder is one filled body, lid included, then the lid's front rim.
        [$body, $rim] = [$paths[1], $paths[2]];
        $this->assertSame(Theme::default()->nodeFillColor, $body->style->fill);
        $this->assertStringEndsWith('Z', $body->data);
        $this->assertSame(1, substr_count($body->data, 'M '), 'one subpath, so no part of the lid cancels out');
        $this->assertNull($rim->style->fill);
        $this->assertSame(1, substr_count($rim->data, ' A '));

        $stadium = array_values(array_filter($scene->nodes, static fn ($node): bool => $node instanceof RectNode && $node->cornerRadius === $node->height / 2.0));
        $this->assertCount(1, $stadium);

        // A subroutine is a rectangle with a rule inside each end.
        $this->assertCount(2, array_filter($scene->nodes, static fn ($node): bool => $node instanceof LineNode));
    }

    public function testADiamondIsWideEnoughToHoldItsLabel(): void
    {
        $theme = Theme::default();
        $scene = (new FlowchartLayoutEngine())->layout((new FlowchartBuilder())->node('A', 'A fairly long decision label', FlowShape::Diamond)->build(), $theme);

        $diamond = array_values(array_filter($scene->nodes, static fn ($node): bool => $node instanceof PathNode))[0];
        preg_match_all('/-?\d+(?:\.\d+)?/', $diamond->data, $numbers);
        $xs = [(float) $numbers[0][0], (float) $numbers[0][2], (float) $numbers[0][4], (float) $numbers[0][6]];
        $label = array_values(array_filter($scene->nodes, static fn ($node): bool => $node instanceof TextNode))[0];

        $this->assertGreaterThan(1.3 * 0.5 * $theme->fontSize * mb_strlen($label->text), max($xs) - min($xs));
    }

    public function testEdgeStrokeFollowsTheLineKind(): void
    {
        $scene = (new FlowchartLayoutEngine())->layout(
            (new FlowchartBuilder())
                ->edge('A', 'B', line: FlowLine::Dotted, head: ArrowHead::None)
                ->edge('B', 'C', line: FlowLine::Thick)
                ->build(),
            Theme::default(),
        );

        $lines = array_values(array_filter($scene->nodes, static fn ($node): bool => $node instanceof LineNode));
        $this->assertSame(LineStyle::Dotted, $lines[0]->style->lineStyle);
        $this->assertSame(2.0 * $lines[0]->style->strokeWidth, $lines[1]->style->strokeWidth);
        // One arrowhead only: the dotted edge has none.
        $this->assertCount(1, array_filter($scene->nodes, static fn ($node): bool => $node instanceof PathNode));
    }

    public function testAReversedDirectionFlipsTheRankOrder(): void
    {
        $top = static function (Direction $direction): array {
            $scene = (new FlowchartLayoutEngine())->layout((new FlowchartBuilder())->direction($direction)->edge('A', 'B')->build(), Theme::default());
            $texts = array_values(array_filter($scene->nodes, static fn ($node): bool => $node instanceof TextNode));

            return ['A' => [$texts[0]->x, $texts[0]->y], 'B' => [$texts[1]->x, $texts[1]->y]];
        };

        $this->assertLessThan($top(Direction::TopToBottom)['B'][1], $top(Direction::TopToBottom)['A'][1]);
        $this->assertGreaterThan($top(Direction::BottomToTop)['B'][1], $top(Direction::BottomToTop)['A'][1]);
        $this->assertLessThan($top(Direction::LeftToRight)['B'][0], $top(Direction::LeftToRight)['A'][0]);
        $this->assertGreaterThan($top(Direction::RightToLeft)['B'][0], $top(Direction::RightToLeft)['A'][0]);
    }

    public function testABackEdgeAcrossANodeIsRoutedAroundIt(): void
    {
        $scene = (new FlowchartLayoutEngine())->layout(
            (new FlowchartBuilder())->edge('A', 'B')->edge('B', 'C')->edge('C', 'A')->build(),
            Theme::default(),
        );

        $nodeRects = array_values(array_filter($scene->nodes, static fn ($node): bool => $node instanceof RectNode));
        $right = max(array_map(static fn (RectNode $rect): float => $rect->x + $rect->width, $nodeRects));
        $detours = array_values(array_filter($scene->nodes, static fn ($node): bool => $node instanceof PathNode && str_contains($node->data, ' L ') && !str_ends_with($node->data, 'Z')));

        $this->assertCount(1, $detours);
        preg_match_all('/[ML] (-?\d+(?:\.\d+)?) /', $detours[0]->data, $xs);
        $this->assertGreaterThan($right, max(array_map('floatval', $xs[1])));
        $this->assertGreaterThan($right, $scene->width - 4.0 * Theme::default()->spacingUnit + 1.0);
    }

    public function testARoundedNodeAndAHexagonAreDrawnInTheirShape(): void
    {
        $theme = Theme::default();
        $scene = (new FlowchartLayoutEngine())->layout(
            (new FlowchartBuilder())
                ->node('round', 'Rounded', FlowShape::Rounded)
                ->node('hex', 'Prepare', FlowShape::Hexagon)
                ->build(),
            $theme,
        );

        $rounded = array_values(array_filter($scene->nodes, static fn ($node): bool => $node instanceof RectNode && $node->cornerRadius > 4.0));
        $this->assertCount(1, $rounded);
        $this->assertLessThan($rounded[0]->height / 2.0, $rounded[0]->cornerRadius);

        $hexagon = array_values(array_filter($scene->nodes, static fn ($node): bool => $node instanceof PathNode))[0];
        $this->assertCount(6, explode(' L ', $hexagon->data));
        $this->assertStringEndsWith('Z', $hexagon->data);
    }

    public function testASubgraphNamedByABareIdOrByWordsOnly(): void
    {
        $named = (new FlowchartParser())->parse("flowchart TD\n    subgraph pay\n        A\n    end\n");
        $this->assertSame(['pay', 'pay'], [$named->subgraphs[0]->id, $named->subgraphs[0]->label]);

        $anonymous = (new FlowchartParser())->parse("flowchart TD\n    subgraph Payment step\n        A\n    end\n");
        $this->assertSame(['subGraph0', 'Payment step'], [$anonymous->subgraphs[0]->id, $anonymous->subgraphs[0]->label]);
    }

    #[DataProvider('unreadable')]
    public function testRejectsWhatItCannotRead(string $source, string $code): void
    {
        try {
            (new FlowchartParser())->parse($source);
            $this->fail('Expected a ParseException.');
        } catch (ParseException $exception) {
            $this->assertSame($code, $exception->getDiagnostic()->code);
        }
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function unreadable(): iterable
    {
        yield 'unknown direction' => ["flowchart XY\n    A\n", 'parser.expected_header'];
        yield 'link without a target' => ["flowchart TD\n    A -->\n", 'parser.unsupported_syntax'];
        yield 'unterminated quoted label' => ["flowchart TD\n    A[\"Open]\n", 'parser.unsupported_syntax'];
        yield 'unclosed shape' => ["flowchart TD\n    A[Open\n", 'parser.unsupported_syntax'];
    }

    #[DataProvider('labelsOpeningASlantedShape')]
    public function testALabelStartingWithASlashIsQuotedAndReadBack(string $label): void
    {
        $mermaid = Diagram::flowchart()->node('A', $label)->diagram()->toMermaid();

        $this->assertStringContainsString('A["'.$label.'"]', $mermaid);
        $node = Diagram::fromMermaid($mermaid)->getModel();
        $this->assertInstanceOf(Flowchart::class, $node);
        $this->assertSame($label, $node->nodes[0]->label);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function labelsOpeningASlantedShape(): iterable
    {
        yield 'slash' => ['/api/users'];
        yield 'backslash' => ['\\server\\share'];
    }

    #[DataProvider('labelsWithDoubleQuotes')]
    public function testADoubleQuoteInALabelSurvivesARoundTrip(string $source, string $written): void
    {
        $mermaid = Diagram::fromMermaid($source)->toMermaid();

        $this->assertStringContainsString($written, $mermaid);
        $this->assertSame($mermaid, Diagram::fromMermaid($mermaid)->toMermaid());
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function labelsWithDoubleQuotes(): iterable
    {
        yield 'node' => ["flowchart TD\n    A[He said \"hi\"]\n", 'A["He said #quot;hi#quot;"]'];
        yield 'edge' => ["flowchart TD\n    A -->|say \"x\"| B\n", 'A -->|"say #quot;x#quot;"| B'];
        yield 'entity' => ["flowchart TD\n    A[\"Say #quot;hi#quot;\"]\n", 'A["Say #quot;hi#quot;"]'];
    }

    public function testTheListFormOfASubgraphNestsInsideAClosure(): void
    {
        $flowchart = (new FlowchartBuilder())
            ->subgraph('outer', 'Outer', static fn (FlowchartBuilder $outer): FlowchartBuilder => $outer
                ->node('A')
                ->node('B')
                ->subgraph('inner', 'Inner', ['B']))
            ->build();

        $inner = $flowchart->subgraphs[0];
        $this->assertSame(['inner', 'outer', 1], [$inner->id, $inner->parentId, $inner->depth]);
        $this->assertSame(['A', 'B'], $flowchart->subgraphs[1]->nodeIds);
    }

    public function testAClosureThatThrowsLeavesNoSubgraphOpen(): void
    {
        $builder = (new FlowchartBuilder())->node('A');
        try {
            $builder->subgraph('broken', 'Broken', static fn (FlowchartBuilder $inner): FlowchartBuilder => $inner->edge('', 'A'));
            $this->fail('Expected an exception.');
        } catch (\InvalidArgumentException) {
        }

        $flowchart = $builder->subgraph('ok', 'OK', static fn (FlowchartBuilder $inner): FlowchartBuilder => $inner->node('B'))->build();

        $this->assertNull($flowchart->subgraphs[0]->parentId);
        $this->assertSame(['B'], $flowchart->subgraphs[0]->nodeIds);
    }

    public function testAGeneratedSubgraphIdSkipsTheIdsWrittenInTheSource(): void
    {
        $flowchart = (new FlowchartParser())->parse("flowchart TD\n    subgraph My Title\n        Y\n    end\n    subgraph subGraph0 [A]\n        X\n    end\n");

        $this->assertSame(['subGraph1', 'subGraph0'], array_map(static fn ($subgraph): string => $subgraph->id, $flowchart->subgraphs));
    }
}
