<?php

declare(strict_types=1);

namespace Atelier\Diagram\Tests\Er;

use Atelier\Diagram\Diagram;
use Atelier\Diagram\Er\ErDiagram;
use Atelier\Diagram\Er\ErDiagramBuilder;
use Atelier\Diagram\Er\ErEntity;
use Atelier\Diagram\Exception\InvalidArgumentException;
use Atelier\Diagram\Exception\ParseException;
use Atelier\Diagram\Layout\Er\ErLayoutEngine;
use Atelier\Diagram\Layout\Support\ElementStyle;
use Atelier\Diagram\Model\LineStyle;
use Atelier\Diagram\Model\Style;
use Atelier\Diagram\Model\StyleSheet;
use Atelier\Diagram\Parser\ErDiagramParser;
use Atelier\Diagram\Parser\Support\Preamble;
use Atelier\Diagram\Renderer\Markdown\ErDiagramSerializer;
use Atelier\Diagram\Renderer\Markdown\MermaidStyleStatements;
use Atelier\Diagram\Scene\LineNode;
use Atelier\Diagram\Scene\RectNode;
use Atelier\Diagram\Scene\Scene;
use Atelier\Diagram\Scene\TextNode;
use Atelier\Diagram\Theme\Theme;
use Atelier\Layout\Text\FontWeight;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(ErDiagram::class)]
#[CoversClass(ErDiagramBuilder::class)]
#[CoversClass(ErDiagramParser::class)]
#[CoversClass(ErDiagramSerializer::class)]
#[CoversClass(MermaidStyleStatements::class)]
#[CoversClass(ErLayoutEngine::class)]
#[CoversClass(ElementStyle::class)]
#[CoversClass(Preamble::class)]
#[CoversClass(Diagram::class)]
final class ErStyleTest extends TestCase
{
    private const string STYLED = <<<'MERMAID'
        erDiagram
            CUSTOMER:::calm {
                string name
            }
            CUSTOMER:::hot ||--o{ ORDER:::calm, hot : places
            LINE-ITEM
            classDef calm, quiet fill:#dcfce7
            classDef hot fill:#fee2e2,stroke:#b91c1c
            classDef default stroke-width:2px
            class LINE-ITEM, ORDER quiet
            style CUSTOMER color:#14532d,font-weight:bold
        MERMAID;

    public function testEveryStyleStatementIsRead(): void
    {
        $styles = (new ErDiagramParser())->parse(self::STYLED)->styles;

        $this->assertSame(['calm', 'quiet', 'hot', 'default'], array_keys($styles->classDefs));
        $this->assertSame(['CUSTOMER' => ['calm', 'hot'], 'ORDER' => ['calm', 'hot', 'quiet'], 'LINE-ITEM' => ['quiet']], $styles->classes);
        $this->assertSame('color:#14532d,font-weight:bold', $styles->styles['CUSTOMER']->toMermaid());
    }

    public function testStylesAreWrittenAfterTheStructureAndReadBackTheSame(): void
    {
        $mermaid = Diagram::fromMermaid(self::STYLED)->toMermaid();

        $this->assertStringEndsWith(<<<'MERMAID'
                CUSTOMER ||--o{ ORDER : places
                classDef calm fill:#dcfce7
                classDef quiet fill:#dcfce7
                classDef hot fill:#fee2e2,stroke:#b91c1c
                classDef default stroke-width:2px
                class CUSTOMER,ORDER calm
                class LINE-ITEM quiet
                class CUSTOMER,ORDER hot
                class ORDER quiet
                style CUSTOMER color:#14532d,font-weight:bold

            MERMAID, $mermaid);
        $this->assertSame($mermaid, Diagram::fromMermaid($mermaid)->toMermaid());
    }

    /**
     * @return iterable<string, array{string, int, string}>
     */
    public static function rejected(): iterable
    {
        yield 'class before its entity' => ["erDiagram\n    class A hot\n    A\n", 2, '"A" names no entity declared above'];
        yield 'style before its entity' => ["erDiagram\n    style A fill:#f00\n    A\n", 2, '"A" names no entity declared above'];
        yield 'style with a dot' => ["erDiagram\n    A\n    style A stroke-width:1.5px\n", 3, 'reads no dot in a style'];
        yield 'class with a dot' => ["erDiagram\n    A\n    classDef hot stroke-width:0.5px\n", 3, 'reads no dot in a style'];
        yield 'unknown property' => ["erDiagram\n    A\n    style A font-size:20px\n", 3, 'Unsupported style property "font-size"'];
    }

    #[DataProvider('rejected')]
    public function testAStyleMermaidWouldDrawOtherwiseIsRejectedAtItsLine(string $source, int $lineNumber, string $message): void
    {
        try {
            (new ErDiagramParser())->parse($source);
            $this->fail('Expected a ParseException.');
        } catch (ParseException $exception) {
            $this->assertSame($lineNumber, $exception->getLineNumber());
            $this->assertStringContainsString($message, $exception->getMessage());
        }
    }

    public function testAClassNameMermaidReadsAsAKeywordIsRejected(): void
    {
        foreach (['one', 'MANY', 'to', 'end', 'style', 'u-x'] as $name) {
            try {
                (new ErDiagramBuilder())->entity('A')->classDef($name, 'fill:#f00')->addClass($name, 'A')->build();
                $this->fail($name);
            } catch (InvalidArgumentException $exception) {
                $this->assertStringContainsString('reads as a keyword', $exception->getMessage());
            }
        }
    }

    /**
     * The parser says so at the line that names the class, not at the header.
     */
    public function testAKeywordClassIsRejectedAtItsLine(): void
    {
        foreach (["erDiagram\n    A ||--o{ B : has\n    classDef one fill:#fee\n" => 3, "erDiagram\n    A\n    B\n    class A,B end\n" => 4, "erDiagram\n    A:::to\n" => 2] as $source => $line) {
            try {
                (new ErDiagramParser())->parse($source);
                $this->fail($source);
            } catch (ParseException $exception) {
                $this->assertSame($line, $exception->getLineNumber());
                $this->assertStringContainsString('reads as a keyword', $exception->getMessage());
            }
        }
    }

    public function testLenientModeDrawsTheStylesItCanAndDropsTheRest(): void
    {
        $result = Diagram::tryFromMermaid("erDiagram\n    A:::hot\n    style B fill:#00f\n    B\n    classDef hot fill:#f00\n", strict: false);

        $this->assertTrue($result->isSuccess(), (string) $result->getDiagnostic()?->message);
        $this->assertSame([3], array_map(static fn ($warning): int => $warning->lineNumber(), $result->getWarnings()));
        $this->assertStringEndsWith("    classDef hot fill:#f00\n    class A hot\n", $result->getModel()?->toMermaid() ?? '');
    }

    public function testTheBuilderTakesTheSameStatements(): void
    {
        $diagram = (new ErDiagramBuilder())
            ->entity('CUSTOMER')
            ->classDef('hot', 'fill:#fee2e2')
            ->classDef('hot', new Style(['stroke' => '#b91c1c']))
            ->addClass('hot', 'CUSTOMER', 'ORDER')
            ->addClass('calm', 'CUSTOMER')
            ->addClass('hot', 'CUSTOMER')
            ->style('ORDER', 'color:#14532d')
            ->style('ORDER', 'font-weight:bold')
            ->build();

        $this->assertSame(['CUSTOMER', 'ORDER'], array_map(static fn (ErEntity $entity): string => $entity->id, $diagram->entities));
        $this->assertSame('fill:#fee2e2,stroke:#b91c1c', $diagram->styles->classDefs['hot']->toMermaid());
        $this->assertSame(['CUSTOMER' => ['calm', 'hot'], 'ORDER' => ['hot']], $diagram->styles->classes);
        $this->assertSame('color:#14532d,font-weight:bold', $diagram->styles->styles['ORDER']->toMermaid());
    }

    public function testTheModelStylesOnlyEntitiesItHasWithStylesMermaidReads(): void
    {
        $entities = [new ErEntity('A')];
        foreach ([
            'ER style references unknown entity "B".' => new StyleSheet(classes: ['B' => ['hot']]),
            'ER style "stroke-width:1.5px" holds a dot, which Mermaid\'s ER grammar cannot read.' => new StyleSheet(styles: ['A' => new Style(['stroke-width' => '1.5px'])]),
        ] as $message => $styles) {
            try {
                new ErDiagram($entities, styles: $styles);
                $this->fail('Expected an InvalidArgumentException.');
            } catch (InvalidArgumentException $exception) {
                $this->assertSame($message, $exception->getMessage());
            }
        }
    }

    public function testAnEntityIsDrawnWithTheThemeUnderItsStyle(): void
    {
        $scene = $this->scene("erDiagram\n    PLAIN {\n        string name\n    }\n    STYLED {\n        string name PK\n    }\n    style STYLED fill:#fde68a,stroke:#b45309,stroke-width:3px,stroke-dasharray:4 2,color:#7c2d12,font-weight:bold\n");
        $theme = Theme::default();

        $rects = array_values(array_filter($scene->nodes, static fn ($node): bool => $node instanceof RectNode));
        // Body, header, then the outline over them.
        [$plainBody, $plainHeader, $plain, $styledBody, $styledHeader, $styled] = $rects;
        $this->assertSame([$theme->nodeStrokeColor, LineStyle::Solid], [$plain->style->stroke, $plain->style->lineStyle]);
        $this->assertSame($theme->backgroundColor, $plainBody->style->fill);
        $this->assertNotSame('#fde68a', $plainHeader->style->fill);
        $this->assertSame('#fde68a', $styledBody->style->fill);
        $this->assertSame([null, '#b45309', 3.0, LineStyle::Dashed], [$styled->style->fill, $styled->style->stroke, $styled->style->strokeWidth, $styled->style->lineStyle]);
        $this->assertSame('#fde68a', $styledHeader->style->fill);
        $this->assertGreaterThan($plain->width, $styled->width, 'A bold title gets the room it needs.');
        $separators = array_values(array_filter($scene->nodes, static fn ($node): bool => $node instanceof LineNode && '#b45309' === $node->style->stroke));
        $this->assertNotSame([], $separators);

        $titles = array_values(array_filter($scene->nodes, static fn ($node): bool => $node instanceof TextNode && 'STYLED' === $node->text));
        $this->assertSame(['#7c2d12', FontWeight::Bold], [$titles[0]->style->fill, $titles[0]->style->fontWeight]);
        $names = array_values(array_filter($scene->nodes, static fn ($node): bool => $node instanceof TextNode && 'name' === $node->text));
        $this->assertSame([FontWeight::Normal, FontWeight::Bold], [$names[0]->style->fontWeight, $names[1]->style->fontWeight]);
        $this->assertSame('#7c2d12', $names[1]->style->fill);
        $types = array_values(array_filter($scene->nodes, static fn ($node): bool => $node instanceof TextNode && 'string' === $node->text));
        $this->assertSame(['#7c2d12', FontWeight::Bold], [$types[1]->style->fill, $types[1]->style->fontWeight], 'Every column takes the text style, as in Mermaid.');
        $keys = array_values(array_filter($scene->nodes, static fn ($node): bool => $node instanceof TextNode && 'PK' === $node->text));
        $this->assertSame('#7c2d12', $keys[0]->style->fill);
    }

    public function testAFilledHeaderTakesTheTextColourOfTheTheme(): void
    {
        $scene = $this->scene("erDiagram\n    A\n    style A fill:#fde68a\n");
        $title = array_values(array_filter($scene->nodes, static fn ($node): bool => $node instanceof TextNode && 'A' === $node->text))[0];

        $this->assertSame(Theme::default()->textColor, $title->style->fill);
    }

    private function scene(string $source): Scene
    {
        return (new ErLayoutEngine())->layout((new ErDiagramParser())->parse($source), Theme::default());
    }
}
