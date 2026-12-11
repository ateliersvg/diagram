<?php

declare(strict_types=1);

namespace Atelier\Diagram\Tests\ClassDiagram;

use Atelier\Diagram\ClassDiagram\ClassBox;
use Atelier\Diagram\ClassDiagram\ClassDiagram;
use Atelier\Diagram\ClassDiagram\ClassDiagramBuilder;
use Atelier\Diagram\Diagram;
use Atelier\Diagram\Exception\InvalidArgumentException;
use Atelier\Diagram\Exception\ParseException;
use Atelier\Diagram\Layout\ClassDiagram\ClassDiagramLayoutEngine;
use Atelier\Diagram\Layout\Support\ElementStyle;
use Atelier\Diagram\Model\LineStyle;
use Atelier\Diagram\Model\Style;
use Atelier\Diagram\Model\StyleSheet;
use Atelier\Diagram\Parser\ClassDiagramParser;
use Atelier\Diagram\Parser\Support\ClassStyleOrder;
use Atelier\Diagram\Parser\Support\Preamble;
use Atelier\Diagram\Renderer\Markdown\ClassDiagramSerializer;
use Atelier\Diagram\Scene\LineNode;
use Atelier\Diagram\Scene\RectNode;
use Atelier\Diagram\Scene\TextNode;
use Atelier\Diagram\Theme\Theme;
use Atelier\Layout\Text\FontWeight;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(ClassDiagram::class)]
#[CoversClass(ClassDiagramBuilder::class)]
#[CoversClass(ClassDiagramParser::class)]
#[CoversClass(ClassStyleOrder::class)]
#[CoversClass(ClassDiagramSerializer::class)]
#[CoversClass(ClassDiagramLayoutEngine::class)]
#[CoversClass(ElementStyle::class)]
#[CoversClass(StyleSheet::class)]
#[CoversClass(Preamble::class)]
#[CoversClass(Diagram::class)]
final class ClassStyleTest extends TestCase
{
    private const string STYLED = <<<'MERMAID'
        classDiagram
            class Order:::hot {
                +id int
            }
            class Item:::calm
            Order --> Item
            cssClass "Order,Item" quiet
            classDef calm, quiet fill:#dcfce7,stroke-width:2px
            classDef hot fill:#fee2e2,stroke:#b91c1c
            classDef default color:#334155
            style Item stroke:#000000,stroke-dasharray:4 2
        MERMAID;

    public function testEveryStyleStatementIsRead(): void
    {
        $styles = (new ClassDiagramParser())->parse(self::STYLED)->styles;

        $this->assertSame(['calm', 'quiet', 'hot', 'default'], array_keys($styles->classDefs));
        $this->assertSame(['Order' => ['hot', 'quiet'], 'Item' => ['calm', 'quiet']], $styles->classes);
        $this->assertSame('stroke:#000000,stroke-dasharray:4 2', $styles->styles['Item']->toMermaid());
    }

    public function testStylesAreWrittenInTheOrderMermaidAppliesThemAndReadBackTheSame(): void
    {
        $mermaid = Diagram::fromMermaid(self::STYLED)->toMermaid();

        $this->assertStringEndsWith(<<<'MERMAID'
                Order --> Item
                cssClass "Order" hot
                cssClass "Order,Item" quiet
                cssClass "Item" calm
                classDef calm fill:#dcfce7,stroke-width:2px
                classDef quiet fill:#dcfce7,stroke-width:2px
                classDef hot fill:#fee2e2,stroke:#b91c1c
                classDef default color:#334155
                style Item stroke:#000000,stroke-dasharray:4 2

            MERMAID, $mermaid);
        $this->assertSame($mermaid, Diagram::fromMermaid($mermaid)->toMermaid());
    }

    public function testTheClassDefinedLastWins(): void
    {
        $styles = (new ClassDiagramParser())->parse(self::STYLED)->styles;

        $this->assertSame('#fee2e2', $styles->forElementInDefinitionOrder('Order')?->fill());
        $this->assertSame('#dcfce7', $styles->forElementInDefinitionOrder('Item')?->fill());
        $this->assertSame('#334155', $styles->forElementInDefinitionOrder('Item')?->color());
        $this->assertTrue($styles->forElementInDefinitionOrder('Item')?->dashed());
        $this->assertNull((new StyleSheet())->forElementInDefinitionOrder('Item'));
    }

    public function testAStyleIsWrittenWithAPropertyMermaidReadsFirst(): void
    {
        $diagram = (new ClassDiagramBuilder())->class('A')->classDef('hot', 'stroke-width:2px,fill:#f00')->addClass('hot', 'A')->style('A', 'stroke-dasharray:4 2,color:#fff')->build();
        $mermaid = (new ClassDiagramSerializer())->serialize($diagram);

        $this->assertStringContainsString("    classDef hot fill:#f00,stroke-width:2px\n    style A color:#fff,stroke-dasharray:4 2\n", $mermaid);
        $this->assertEquals($diagram->styles, (new ClassDiagramParser())->parse($mermaid)->styles);
    }

    /**
     * @return iterable<string, array{string, int, string}>
     */
    public static function rejected(): iterable
    {
        yield 'class given below its classDef' => ["classDiagram\n    class A\n    classDef hot fill:#f00\n    cssClass \"A\" hot\n", 4, 'Style class "hot" is given below its classDef'];
        yield 'class holding a classDef name' => ["classDiagram\n    class A\n    classDef hot fill:#f00\n    class B:::hotter\n", 4, 'Style class "hotter" holds the name of classDef "hot" above'];
        yield 'classDef within a given class' => ["classDiagram\n    class A\n    cssClass \"A\" hotter\n    classDef hot fill:#f00\n", 4, 'classDef "hot" would style class "hotter" too'];
        yield 'classDef within default' => ["classDiagram\n    class A\n    classDef fault fill:#f00\n", 3, 'classDef "fault" would style every class'];
        yield 'class declared below default' => ["classDiagram\n    class A\n    classDef default fill:#f00\n    class B\n", 3, 'Class "B" is declared below classDef default'];
        yield 'classDef below a style it overrides' => ["classDiagram\n    class A\n    style A fill:#00f\n    classDef default fill:#f00\n", 4, 'classDef "default" comes below the style of class "A"'];
        yield 'classDef defined again below another' => ["classDiagram\n    class A\n    classDef x fill:#f00\n    classDef y fill:#0f0\n    classDef x stroke:#00f\n", 5, 'classDef "x" is defined again below another classDef'];
        yield 'style starting with a hyphenated property' => ["classDiagram\n    class A\n    style A stroke-width:2px\n", 3, 'reads no hyphen in the first property'];
        yield 'style of an unknown class' => ["classDiagram\n    style A fill:#f00\n    class A\n", 2, '"A" names no class declared above'];
        yield 'css class of an unknown class' => ["classDiagram\n    class A\n    cssClass \"A,B\" hot\n", 3, '"B" names no class declared above'];
    }

    #[DataProvider('rejected')]
    public function testAStyleMermaidWouldDrawOtherwiseIsRejectedAtItsLine(string $source, int $lineNumber, string $message): void
    {
        try {
            (new ClassDiagramParser())->parse($source);
            $this->fail('Expected a ParseException.');
        } catch (ParseException $exception) {
            $this->assertSame($lineNumber, $exception->getLineNumber());
            $this->assertStringContainsString($message, $exception->getMessage());
        }
    }

    public function testAClassDefAppliesToTheClassesDeclaredByRelationsMembersAndStereotypesAbove(): void
    {
        $diagram = (new ClassDiagramParser())->parse("classDiagram\n    A --> B\n    C : +run()\n    <<interface>> D\n    class A\n    cssClass \"A,B,C,D\" hot\n    classDef hot fill:#f00\n    classDef hot stroke:#00f\n    classDef default color:#fff\n    style A color:#000\n");

        $this->assertSame(['A' => ['hot'], 'B' => ['hot'], 'C' => ['hot'], 'D' => ['hot']], $diagram->styles->classes);
        $this->assertSame('fill:#f00,stroke:#00f', $diagram->styles->classDefs['hot']->toMermaid());
        $this->assertSame('#000', $diagram->styles->forElementInDefinitionOrder('A')?->color());
    }

    public function testLenientModeKeepsTheMemberAfterAnInlineClass(): void
    {
        $this->assertFalse(Diagram::tryFromMermaid("classDiagram\n    A:::hot : +int x\n")->isSuccess());

        $result = Diagram::tryFromMermaid("classDiagram\n    A:::hot : +int x\n", strict: false);

        $this->assertStringContainsString('A : +int x', $result->getModel()?->toMermaid() ?? '');
    }

    public function testLenientModeDrawsTheStylesItCanAndDropsTheRest(): void
    {
        $result = Diagram::tryFromMermaid("classDiagram\n    class A\n    classDef hot fill:#f00\n    cssClass \"A\" hot\n    class B:::cold\n    classDef cold fill:#00f\n", strict: false);

        $this->assertTrue($result->isSuccess(), (string) $result->getDiagnostic()?->message);
        $this->assertSame([4], array_map(static fn ($warning): int => $warning->lineNumber(), $result->getWarnings()));
        $this->assertStringEndsWith("    cssClass \"B\" cold\n    classDef hot fill:#f00\n    classDef cold fill:#00f\n", $result->getModel()?->toMermaid() ?? '');
    }

    public function testTheBuilderTakesTheSameStatements(): void
    {
        $diagram = (new ClassDiagramBuilder())
            ->class('Order')
            ->classDef('hot', 'fill:#fee2e2')
            ->classDef('hot', new Style(['stroke' => '#b91c1c']))
            ->addClass('hot', 'Order', 'Item')
            ->addClass('calm', 'Order')
            ->addClass('hot', 'Order')
            ->style('Item', 'color:#14532d')
            ->style('Item', 'font-weight:bold')
            ->build();

        $this->assertSame(['Order', 'Item'], array_map(static fn (ClassBox $class): string => $class->id, $diagram->classes));
        $this->assertSame('fill:#fee2e2,stroke:#b91c1c', $diagram->styles->classDefs['hot']->toMermaid());
        $this->assertSame(['Order' => ['calm', 'hot'], 'Item' => ['hot']], $diagram->styles->classes);
        $this->assertSame('color:#14532d,font-weight:bold', $diagram->styles->styles['Item']->toMermaid());
    }

    public function testTheModelStylesOnlyTheClassesItHasWithStylesMermaidReads(): void
    {
        $classes = [new ClassBox('A')];
        $fill = new Style(['fill' => 'red']);
        foreach ([
            'Class style references unknown class "B".' => new StyleSheet(styles: ['B' => $fill]),
            'Class style name "my-class" is not a word: Mermaid reads no hyphen in it.' => new StyleSheet(classes: ['A' => ['my-class']]),
            'Class style name "my-def" is not a word: Mermaid reads no hyphen in it.' => new StyleSheet(['my-def' => $fill]),
            'classDef "hot" would style class "hotter" too: Mermaid matches a class name within another.' => new StyleSheet(['hot' => $fill], ['A' => ['hotter']]),
            'classDef "de" would style class "default" too: Mermaid matches a class name within another.' => new StyleSheet(['de' => $fill]),
            'Class style "stroke-width:2px" needs a fill, stroke or color: Mermaid reads no hyphen in the first property of a class diagram style.' => new StyleSheet(styles: ['A' => new Style(['stroke-width' => '2px'])]),
            'Class style "font-weight:bold" needs a fill, stroke or color: Mermaid reads no hyphen in the first property of a class diagram style.' => new StyleSheet(['bold' => new Style(['font-weight' => 'bold'])]),
        ] as $message => $styles) {
            try {
                new ClassDiagram($classes, styles: $styles);
                $this->fail('Expected an InvalidArgumentException for: '.$message);
            } catch (InvalidArgumentException $exception) {
                $this->assertSame($message, $exception->getMessage());
            }
        }
    }

    public function testAClassIsDrawnWithTheThemeUnderItsStyle(): void
    {
        $scene = (new ClassDiagramLayoutEngine())->layout((new ClassDiagramParser())->parse("classDiagram\n    class Plain {\n        +id int\n    }\n    class Styled {\n        +id int\n    }\n    style Styled fill:#fde68a,stroke:#b45309,stroke-width:3px,stroke-dasharray:4 2,color:#7c2d12,font-weight:normal\n"), Theme::default());
        $theme = Theme::default();

        $rects = array_values(array_filter($scene->nodes, static fn ($node): bool => $node instanceof RectNode));
        $styled = array_values(array_filter($rects, static fn (RectNode $rect): bool => '#fde68a' === $rect->style->fill))[0];
        $plain = array_values(array_filter($rects, static fn (RectNode $rect): bool => $theme->nodeFillColor === $rect->style->fill))[0];
        $this->assertSame(['#b45309', 3.0, LineStyle::Dashed], [$styled->style->stroke, $styled->style->strokeWidth, $styled->style->lineStyle]);
        $this->assertSame([$theme->nodeStrokeColor, LineStyle::Solid], [$plain->style->stroke, $plain->style->lineStyle]);
        $this->assertNotSame([], array_filter($scene->nodes, static fn ($node): bool => $node instanceof LineNode && '#b45309' === $node->style->stroke));

        $texts = array_values(array_filter($scene->nodes, static fn ($node): bool => $node instanceof TextNode));
        $titles = array_values(array_filter($texts, static fn (TextNode $text): bool => 'Styled' === $text->text));
        $this->assertSame(['#7c2d12', FontWeight::Normal], [$titles[0]->style->fill, $titles[0]->style->fontWeight]);
        $plainTitle = array_values(array_filter($texts, static fn (TextNode $text): bool => 'Plain' === $text->text))[0];
        $this->assertSame([$theme->textColor, FontWeight::Bold], [$plainTitle->style->fill, $plainTitle->style->fontWeight]);
        $members = array_values(array_filter($texts, static fn (TextNode $text): bool => '+id int' === $text->text));
        $this->assertSame([$theme->textColor, '#7c2d12'], [$members[0]->style->fill, $members[1]->style->fill]);
    }
}
