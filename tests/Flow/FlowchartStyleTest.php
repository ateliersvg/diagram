<?php

declare(strict_types=1);

namespace Atelier\Diagram\Tests\Flow;

use Atelier\Diagram\Diagram;
use Atelier\Diagram\Exception\InvalidArgumentException;
use Atelier\Diagram\Exception\ParseException;
use Atelier\Diagram\Flow\Flowchart;
use Atelier\Diagram\Flow\FlowchartBuilder;
use Atelier\Diagram\Flow\FlowNode;
use Atelier\Diagram\Layout\Flow\FlowchartLayoutEngine;
use Atelier\Diagram\Model\Direction;
use Atelier\Diagram\Model\LineStyle;
use Atelier\Diagram\Model\Style;
use Atelier\Diagram\Model\StyleSheet;
use Atelier\Diagram\Parser\FlowchartParser;
use Atelier\Diagram\Parser\MermaidParser;
use Atelier\Diagram\Parser\Support\Preamble;
use Atelier\Diagram\Renderer\Markdown\FlowchartSerializer;
use Atelier\Diagram\Scene\LineNode;
use Atelier\Diagram\Scene\PathNode;
use Atelier\Diagram\Scene\RectNode;
use Atelier\Diagram\Scene\Scene;
use Atelier\Diagram\Scene\TextNode;
use Atelier\Diagram\Theme\Theme;
use Atelier\Layout\Text\FontWeight;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(Flowchart::class)]
#[CoversClass(FlowchartBuilder::class)]
#[CoversClass(FlowchartParser::class)]
#[CoversClass(FlowchartSerializer::class)]
#[CoversClass(FlowchartLayoutEngine::class)]
#[CoversClass(Preamble::class)]
#[CoversClass(StyleSheet::class)]
#[CoversClass(MermaidParser::class)]
#[CoversClass(Diagram::class)]
final class FlowchartStyleTest extends TestCase
{
    private const string STYLED = <<<'MERMAID'
        flowchart LR
            A[Start]:::warn --> B & C:::ok
            classDef warn,alert fill:#fde68a,stroke:#b45309,stroke-width:2px
            classDef default fill:#ffffff
            class B ok
            style C color:#ffffff,font-weight:bold
            linkStyle default stroke:#999999
            linkStyle 0,1 stroke:#e11d48,stroke-dasharray:5 5
        MERMAID;

    public function testEveryStyleStatementIsRead(): void
    {
        $styles = (new FlowchartParser())->parse(self::STYLED)->styles;

        $this->assertSame(['warn', 'alert', 'default'], array_keys($styles->classDefs));
        $this->assertSame(['A' => ['warn'], 'C' => ['ok'], 'B' => ['ok']], $styles->classes);
        $this->assertSame('color:#ffffff,font-weight:bold', $styles->styles['C']->toMermaid());
        $this->assertSame('stroke:#999999', $styles->defaultLinkStyle?->toMermaid());
        $this->assertSame([0, 1], array_keys($styles->linkStyles));
    }

    public function testStylesAreWrittenAfterTheStructureAndReadBackTheSame(): void
    {
        $mermaid = Diagram::fromMermaid(self::STYLED)->toMermaid();

        $this->assertSame(<<<'MERMAID'
            flowchart LR
                A[Start]
                B[B]
                C[C]
                A --> B
                A --> C
                classDef warn fill:#fde68a,stroke:#b45309,stroke-width:2px
                classDef alert fill:#fde68a,stroke:#b45309,stroke-width:2px
                classDef default fill:#ffffff
                class A warn
                class C,B ok
                style C color:#ffffff,font-weight:bold
                linkStyle default stroke:#999999
                linkStyle 0 stroke:#e11d48,stroke-dasharray:5 5
                linkStyle 1 stroke:#e11d48,stroke-dasharray:5 5

            MERMAID, $mermaid);
        $this->assertSame($mermaid, Diagram::fromMermaid($mermaid)->toMermaid());
    }

    public function testAStyleStatementDeclaresANodeItNames(): void
    {
        $flowchart = (new FlowchartParser())->parse("flowchart TD\n    A --> B\n    style C fill:#f00\n    class D hot\n");

        $this->assertSame(['A', 'B', 'C', 'D'], array_map(static fn (FlowNode $node): string => $node->id, $flowchart->nodes));
    }

    /**
     * @return iterable<string, array{string, int, string}>
     */
    public static function unreadableStyles(): iterable
    {
        yield 'unknown property' => ["flowchart TD\n    A --> B\n    style A font-size:20px\n", 3, 'Unsupported style property "font-size"'];
        yield 'interpolation' => ["flowchart TD\n    A --> B\n    linkStyle 0 interpolate basis\n", 3, 'is not a list of property:value pairs'];
        yield 'link before it is drawn' => ["flowchart TD\n    linkStyle 0 stroke:red\n    A --> B\n", 2, 'Edge style index 0 is out of range: 0 edges so far'];
    }

    #[DataProvider('unreadableStyles')]
    public function testAStyleThisPackageCannotDrawIsRejectedAtItsLine(string $source, int $lineNumber, string $message): void
    {
        try {
            (new FlowchartParser())->parse($source);
            $this->fail('Expected a ParseException.');
        } catch (ParseException $exception) {
            $this->assertSame($lineNumber, $exception->getLineNumber());
            $this->assertStringContainsString($message, $exception->getMessage());
        }
    }

    public function testLenientModeDrawsTheStylesItCanAndDropsTheRest(): void
    {
        $result = Diagram::tryFromMermaid("flowchart TD\n    A:::hot --> B\n    classDef hot fill:#f00\n    style B font-size:20px\n", strict: false);

        $this->assertTrue($result->isSuccess());
        $this->assertSame([4], array_map(static fn ($warning): int => $warning->lineNumber(), $result->getWarnings()));
        $this->assertStringContainsString("classDef hot fill:#f00\n    class A hot\n", $result->getModel()?->toMermaid() ?? '');
    }

    public function testTheBuilderTakesTheSameStatements(): void
    {
        $flowchart = (new FlowchartBuilder())
            ->edge('A', 'B')
            ->classDef('warn', 'fill:#fde68a')
            ->classDef('ok', new Style(['stroke' => 'green']))
            ->addClass('warn', 'A', 'C')
            ->addClass('warn', 'A')
            ->style('B', 'color:red')
            ->edgeStyle(0, 'stroke:blue')
            ->defaultEdgeStyle(new Style(['stroke-width' => '2']))
            ->build();

        $this->assertSame(['A' => ['warn'], 'C' => ['warn']], $flowchart->styles->classes);
        $this->assertSame(['A', 'B', 'C'], array_map(static fn (FlowNode $node): string => $node->id, $flowchart->nodes));
        $this->assertSame('stroke:blue', $flowchart->styles->linkStyles[0]->toMermaid());
        $this->assertSame('stroke-width:2', $flowchart->styles->defaultLinkStyle?->toMermaid());
    }

    public function testTheBuilderStylesOnlyAnEdgeItHas(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Edge style index 1 is out of range: 1 edges so far.');

        (new FlowchartBuilder())->edge('A', 'B')->edgeStyle(1, 'stroke:red');
    }

    public function testTheModelStylesOnlyNodesAndEdgesItHas(): void
    {
        $nodes = [new FlowNode('A', 'A')];
        foreach ([
            'Flow style references unknown node or subgraph "B".' => new StyleSheet(styles: ['B' => new Style(['fill' => 'red'])]),
            'Flow link style index 0 is out of range: the flowchart has 0 edges.' => new StyleSheet(linkStyles: [new Style(['stroke' => 'red'])]),
        ] as $message => $styles) {
            try {
                new Flowchart(Direction::TopToBottom, $nodes, [], styles: $styles);
                $this->fail('Expected an InvalidArgumentException.');
            } catch (InvalidArgumentException $exception) {
                $this->assertSame($message, $exception->getMessage());
            }
        }
    }

    public function testANodeIsDrawnWithTheThemeUnderItsStyle(): void
    {
        $scene = $this->layout("flowchart LR\n    A[Plain] --> B[Styled]\n    style B fill:#fde68a,stroke:#b45309,stroke-width:3px,stroke-dasharray:4 2,color:#7c2d12,font-weight:bold\n");
        $theme = Theme::default();

        [$plain, $styled] = array_values(array_filter($scene->nodes, static fn ($node): bool => $node instanceof RectNode));
        $this->assertSame([$theme->nodeFillColor, $theme->nodeStrokeColor, LineStyle::Solid], [$plain->style->fill, $plain->style->stroke, $plain->style->lineStyle]);
        $this->assertSame(['#fde68a', '#b45309', 3.0, LineStyle::Dashed], [$styled->style->fill, $styled->style->stroke, $styled->style->strokeWidth, $styled->style->lineStyle]);

        $text = $this->text($scene, 'Styled');
        $this->assertSame(['#7c2d12', FontWeight::Bold], [$text->style->fill, $text->style->fontWeight]);
        $this->assertSame([$theme->textColor, FontWeight::Normal], [$this->text($scene, 'Plain')->style->fill, $this->text($scene, 'Plain')->style->fontWeight]);
    }

    public function testABoldLabelGetsTheRoomItsWiderTextNeeds(): void
    {
        $label = 'A rather long label';
        $plain = array_values(array_filter($this->layout("flowchart LR\n    A[{$label}]\n")->nodes, static fn ($node): bool => $node instanceof RectNode))[0];
        $bold = array_values(array_filter($this->layout("flowchart LR\n    A[{$label}]\n    style A font-weight:bold\n")->nodes, static fn ($node): bool => $node instanceof RectNode))[0];

        $this->assertGreaterThan($plain->width, $bold->width);
    }

    public function testAnEdgeIsDrawnWithItsLinkStyle(): void
    {
        $scene = $this->layout("flowchart LR\n    A --> B\n    A -.-> C\n    A -- label --> D\n    linkStyle default stroke:#999999\n    linkStyle 0 stroke:#e11d48,stroke-width:3px,stroke-dasharray:5 5\n    linkStyle 1 stroke-dasharray:none\n    linkStyle 2 color:#2563eb\n");

        $lines = array_values(array_filter($scene->nodes, static fn ($node): bool => ($node instanceof LineNode || $node instanceof PathNode) && null === $node->style->fill));
        $this->assertSame(['#e11d48', 3.0, LineStyle::Dashed], [$lines[0]->style->stroke, $lines[0]->style->strokeWidth, $lines[0]->style->lineStyle]);
        $this->assertSame(['#999999', LineStyle::Solid], [$lines[1]->style->stroke, $lines[1]->style->lineStyle]);
        $this->assertSame(['#999999', LineStyle::Solid], [$lines[2]->style->stroke, $lines[2]->style->lineStyle]);

        $heads = array_values(array_filter($scene->nodes, static fn ($node): bool => $node instanceof PathNode && null !== $node->style->fill));
        $this->assertSame(['#e11d48', '#999999', '#999999'], array_map(static fn (PathNode $head): ?string => $head->style->fill, $heads));
        $this->assertSame('#2563eb', $this->text($scene, 'label')->style->fill);
    }

    public function testAColourFollowedByTheStatementEndIsRead(): void
    {
        $flowchart = (new MermaidParser())->parse("flowchart TD\n    A --> B;\n    classDef foo fill:#f96;\n    class A foo;\n    style B stroke:#333;\n");

        $this->assertInstanceOf(Flowchart::class, $flowchart);
        $this->assertSame(['fill' => '#f96'], $flowchart->styles->classDefs['foo']->properties);
        $this->assertSame(['stroke' => '#333'], $flowchart->styles->styles['B']->properties);
    }

    public function testTheClassGivenLastWinsAndIsWrittenLast(): void
    {
        $source = "flowchart TD\n    A:::foo --> B:::bar\n    B:::foo\n    classDef foo fill:#ff0000\n    classDef bar fill:#0000ff\n    class A bar\n    class A foo\n";
        $flowchart = (new FlowchartParser())->parse($source);

        $this->assertSame(['A' => ['bar', 'foo'], 'B' => ['bar', 'foo']], $flowchart->styles->classes);
        $this->assertSame('#ff0000', $flowchart->styles->forElement('A')?->fill());
        $mermaid = (new FlowchartSerializer())->serialize($flowchart);
        $this->assertStringContainsString("    class A,B bar\n    class A,B foo\n", $mermaid);
        $this->assertSame($flowchart->styles->classes, (new FlowchartParser())->parse($mermaid)->styles->classes);
    }

    public function testEachElementKeepsItsOwnClassOrderWhenWritten(): void
    {
        $flowchart = (new FlowchartBuilder())->edge('A', 'B')->addClass('x', 'A')->addClass('y', 'A', 'B')->addClass('x', 'B')->build();
        $mermaid = (new FlowchartSerializer())->serialize($flowchart);

        $this->assertStringContainsString("    class A x\n    class B y\n    class A y\n    class B x\n", $mermaid);
        $this->assertSame(['A' => ['x', 'y'], 'B' => ['y', 'x']], (new FlowchartParser())->parse($mermaid)->styles->classes);
    }

    public function testAStyleOrClassDefGivenTwiceKeepsBothSetsOfProperties(): void
    {
        $flowchart = (new FlowchartParser())->parse("flowchart TD\n    A --> B\n    style A fill:#ff0000\n    style A stroke:#0000ff\n    classDef c fill:#00ff00\n    classDef c color:#ffffff,fill:#000000\n");

        $this->assertSame('fill:#ff0000,stroke:#0000ff', $flowchart->styles->styles['A']->toMermaid());
        $this->assertSame('fill:#000000,color:#ffffff', $flowchart->styles->classDefs['c']->toMermaid());
    }

    public function testASubgraphTakesItsStyleAndClassAndIsNoNode(): void
    {
        $source = "flowchart TD\n    subgraph S [Stage]\n        style S stroke:#b45309\n        A --> B\n    end\n    style S fill:#fde68a,stroke-dasharray:4 2,color:#7c2d12\n    class S hot\n    classDef hot stroke-width:3px\n";
        $flowchart = (new FlowchartParser())->parse($source);

        $this->assertSame(['A', 'B'], array_map(static fn (FlowNode $node): string => $node->id, $flowchart->nodes));
        $mermaid = (new FlowchartSerializer())->serialize($flowchart);
        $this->assertStringContainsString("    class S hot\n    style S stroke:#b45309,fill:#fde68a,stroke-dasharray:4 2,color:#7c2d12\n", $mermaid);
        $this->assertSame($mermaid, (new FlowchartSerializer())->serialize((new FlowchartParser())->parse($mermaid)));

        $scene = (new FlowchartLayoutEngine())->layout($flowchart, Theme::default());
        $frame = array_values(array_filter($scene->nodes, static fn ($node): bool => $node instanceof RectNode && '#fde68a' === $node->style->fill))[0];
        $this->assertSame(['#b45309', 3.0, LineStyle::Dashed, null], [$frame->style->stroke, $frame->style->strokeWidth, $frame->style->lineStyle, $frame->style->opacity]);
        $this->assertSame('#7c2d12', $this->text($scene, 'Stage')->style->fill);

        $builder = (new FlowchartBuilder())->subgraph('G', 'Group', static fn (FlowchartBuilder $group) => $group->style('G', 'stroke:#333')->node('C'));
        $built = $builder->addClass('hot', 'G')->build();
        $this->assertSame(['C'], array_map(static fn (FlowNode $node): string => $node->id, $built->nodes));
        $this->assertSame(['G' => ['hot']], $built->styles->classes);
    }

    public function testAStyleOfASubgraphTheBuilderRejectsIsReportedAtItsLine(): void
    {
        $this->expectException(ParseException::class);
        $this->expectExceptionMessage('line 3');

        (new FlowchartParser())->parse("flowchart TD\n    subgraph S\n        style S fill:\n        A\n    end\n");
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function keywordIds(): iterable
    {
        yield 'node named style' => ["flowchart TD\n    style --> B\n"];
        yield 'node named end' => ["flowchart TD\n    end --> B\n"];
        yield 'class named class' => ["flowchart TD\n    A:::class\n"];
        yield 'classDef named style' => ["flowchart TD\n    A\n    classDef style fill:#f00\n"];
        yield 'class statement naming a keyword' => ["flowchart TD\n    A\n    class A subgraph\n"];
        yield 'style of a keyword' => ["flowchart TD\n    A\n    style graph fill:#f00\n"];
    }

    #[DataProvider('keywordIds')]
    public function testAMermaidKeywordIsNoIdNorClassName(string $source): void
    {
        $this->expectException(ParseException::class);

        (new FlowchartParser())->parse($source);
    }

    public function testAMermaidKeywordIsNeverWritten(): void
    {
        foreach ([
            'node id "style" is a Mermaid keyword' => (new FlowchartBuilder())->node('style'),
            'class "end" is a Mermaid keyword' => (new FlowchartBuilder())->node('A')->addClass('end', 'A'),
            'class "classDef" is a Mermaid keyword' => (new FlowchartBuilder())->node('A')->classDef('classDef', 'fill:#f00'),
        ] as $message => $builder) {
            try {
                (new FlowchartSerializer())->serialize($builder->build());
                $this->fail('Expected an InvalidArgumentException.');
            } catch (InvalidArgumentException $exception) {
                $this->assertStringContainsString($message, $exception->getMessage());
            }
        }
    }

    /**
     * @return iterable<string, array{string, list<int>}>
     */
    public static function lenientStyles(): iterable
    {
        yield 'link styled before it is drawn' => ["flowchart TD\n    linkStyle 0 stroke:#f00\n    A --> B\n", [2]];
        yield 'several classes at once' => ["flowchart TD\n    A --> B\n    class A,B foo bar\n", [3]];
        yield 'link list with spaces' => ["flowchart TD\n    A --> B\n    B --> C\n    linkStyle 0, 1 stroke:#f00\n    style A font-size:2px\n", [5]];
    }

    /**
     * @param list<int> $warnings
     */
    #[DataProvider('lenientStyles')]
    public function testLenientModeDropsEachStyleTheParserRejects(string $source, array $warnings): void
    {
        $result = (new MermaidParser())->tryParse($source, strict: false);

        $this->assertTrue($result->isSuccess(), (string) $result->getDiagnostic()?->message);
        $this->assertSame($warnings, array_map(static fn ($warning): int => $warning->lineNumber(), $result->getWarnings()));
        $this->assertFalse((new MermaidParser())->tryParse($source)->isSuccess());
    }

    public function testLenientModeStillFailsOnWhatIsNoStyle(): void
    {
        $this->assertTrue(Diagram::tryFromMermaid("flowchart TD\n    A --> B\n    A ==>\n", strict: false)->isFailure());
    }

    private function layout(string $source): Scene
    {
        return (new FlowchartLayoutEngine())->layout((new FlowchartParser())->parse($source), Theme::default());
    }

    private function text(Scene $scene, string $text): TextNode
    {
        foreach ($scene->nodes as $node) {
            if ($node instanceof TextNode && $node->text === $text) {
                return $node;
            }
        }
        $this->fail(\sprintf('No text "%s".', $text));
    }
}
