<?php

declare(strict_types=1);

namespace Atelier\Diagram\Tests\Parser;

use Atelier\Diagram\Diagram;
use Atelier\Diagram\Exception\ParseException;
use Atelier\Diagram\Mindmap\MindmapDiagram;
use Atelier\Diagram\Mindmap\MindmapDiagramBuilder;
use Atelier\Diagram\Mindmap\MindmapNode;
use Atelier\Diagram\Mindmap\MindmapShape;
use Atelier\Diagram\Parser\MindmapDiagramParser;
use Atelier\Diagram\Renderer\Markdown\MindmapDiagramSerializer;
use Atelier\Diagram\Theme\Theme;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(MindmapDiagramParser::class)]
#[CoversClass(MindmapDiagramSerializer::class)]
#[CoversClass(MindmapDiagram::class)]
#[CoversClass(MindmapDiagramBuilder::class)]
#[CoversClass(MindmapShape::class)]
final class MindmapDiagramParserTest extends TestCase
{
    public function testParsesMindmapSubset(): void
    {
        $diagram = (new MindmapDiagramParser())->parse(<<<'MERMAID'
            mindmap
              root((Atelier))
                Layout
                  Grid
                  Stack
                Diagram
                  Timeline
                  ER
            MERMAID);

        $this->assertSame('Atelier', $diagram->root->label);
        $this->assertSame('Layout', $diagram->root->children[0]->label);
        $this->assertSame('Grid', $diagram->root->children[0]->children[0]->label);
        $this->assertSame('ER', $diagram->root->children[1]->children[1]->label);
    }

    public function testRoundTripsCanonicalMermaid(): void
    {
        $source = <<<'MERMAID'
            mindmap
              root((Atelier))
                Layout
                  Grid
                Diagram
                  Sequence
            MERMAID;

        $parser = new MindmapDiagramParser();
        $serializer = new MindmapDiagramSerializer();

        $this->assertSame($serializer->serialize($parser->parse($source)), $serializer->serialize($parser->parse($serializer->serialize($parser->parse($source)))));
    }

    public function testRejectsUnexpectedHeaderWithStableDiagnostic(): void
    {
        try {
            (new MindmapDiagramParser())->parse("flowchart TD\n  root((Atelier))\n");
            $this->fail('Expected a ParseException.');
        } catch (ParseException $exception) {
            $this->assertSame('Expected "mindmap" header at line 1: "flowchart TD"', $exception->getMessage());
            $this->assertSame('parser.expected_header', $exception->getDiagnostic()->code);
            $this->assertSame('flowchart TD', $exception->getDiagnostic()->source?->content);
            $this->assertSame(1, $exception->getDiagnostic()->span->startLine);
            $this->assertSame(1, $exception->getDiagnostic()->span->endLine);
        }
    }

    public function testRootMayStartAtTheLeftMargin(): void
    {
        $diagram = (new MindmapDiagramParser())->parse("mindmap\nroot((Atelier))\n  Layout\n");

        $this->assertSame('Atelier', $diagram->root->label);
        $this->assertSame('Layout', $diagram->root->children[0]->label);
    }

    public function testIndentationIsRelative(): void
    {
        $diagram = (new MindmapDiagramParser())->parse("mindmap\n   Atelier\n       Layout\n            Grid\n       Svg\n");

        $this->assertSame(['Layout', 'Svg'], array_map(static fn (MindmapNode $node): string => $node->label, $diagram->root->children));
        $this->assertSame('Grid', $diagram->root->children[0]->children[0]->label);
    }

    public function testTabsThrowAtSourceLine(): void
    {
        try {
            (new MindmapDiagramParser())->parse("mindmap\n\troot((Atelier))\n");
            $this->fail('Expected a ParseException.');
        } catch (ParseException $exception) {
            $this->assertSame("Mindmap indentation must use spaces only at line 2: \"\troot((Atelier))\"", $exception->getMessage());
            $this->assertSame('parser.indentation_tabs', $exception->getDiagnostic()->code);
            $this->assertSame("\troot((Atelier))", $exception->getSourceLine());
            $this->assertSame(2, $exception->getDiagnostic()->span->startLine);
            $this->assertSame(2, $exception->getDiagnostic()->span->endLine);
        }
    }

    public function testEmptyDiagramThrowsAtHeaderLine(): void
    {
        try {
            (new MindmapDiagramParser())->parse("mindmap\n");
            $this->fail('Expected a ParseException.');
        } catch (ParseException $exception) {
            $this->assertSame('Mindmap diagram must contain exactly one root at line 1: "mindmap"', $exception->getMessage());
            $this->assertSame('parser.semantic_error', $exception->getDiagnostic()->code);
            $this->assertSame('mindmap', $exception->getDiagnostic()->source?->content);
            $this->assertSame(1, $exception->getDiagnostic()->span->startLine);
            $this->assertSame(1, $exception->getDiagnostic()->span->endLine);
        }
    }

    public function testRejectsMultipleRoots(): void
    {
        try {
            (new MindmapDiagramParser())->parse("mindmap\n  root((Atelier))\n  Other\n");
            $this->fail('Expected a ParseException.');
        } catch (ParseException $exception) {
            $this->assertSame('Mindmap diagram must contain exactly one root at line 3: "  Other"', $exception->getMessage());
            $this->assertSame('parser.semantic_error', $exception->getDiagnostic()->code);
            $this->assertSame('  Other', $exception->getDiagnostic()->source?->content);
            $this->assertSame(3, $exception->getDiagnostic()->span->startLine);
            $this->assertSame(3, $exception->getDiagnostic()->span->endLine);
        }
    }

    public function testRejectsDuplicateRootWithStableDiagnostic(): void
    {
        try {
            (new MindmapDiagramParser())->parse("mindmap\n  root((Atelier))\n  root((Other))\n");
            $this->fail('Expected a ParseException.');
        } catch (ParseException $exception) {
            $this->assertSame('Mindmap diagram must contain exactly one root at line 3: "  root((Other))"', $exception->getMessage());
            $this->assertSame('parser.semantic_error', $exception->getDiagnostic()->code);
            $this->assertSame('  root((Other))', $exception->getDiagnostic()->source?->content);
            $this->assertSame(3, $exception->getDiagnostic()->span->startLine);
            $this->assertSame(3, $exception->getDiagnostic()->span->endLine);
        }
    }

    public function testReadsNodeShapes(): void
    {
        $diagram = (new MindmapDiagramParser())->parse(<<<'MERMAID'
            mindmap
              root((Atelier))
                svg[SVG toolkit]
                parse(Parser)
                opt{{Optimiser}}
                mer["Mermaid (in, out)"]
                Plain label
            MERMAID);

        $this->assertSame(MindmapShape::Circle, $diagram->root->shape);
        $this->assertSame('root', $diagram->root->id);
        $this->assertSame(
            [MindmapShape::Square, MindmapShape::Rounded, MindmapShape::Hexagon, MindmapShape::Square, MindmapShape::Default],
            array_map(static fn (MindmapNode $node): MindmapShape => $node->shape, $diagram->root->children),
        );
        $this->assertSame('Mermaid (in, out)', $diagram->root->children[3]->label);
    }

    public function testShapedNodesRoundTrip(): void
    {
        $source = "mindmap\n  root((Atelier))\n    svg[SVG toolkit]\n      opt{{Optimiser}}\n    mer[\"Mermaid (in, out)\"]\n    Plain label\n";
        $serializer = new MindmapDiagramSerializer();

        $this->assertSame($source, $serializer->serialize((new MindmapDiagramParser())->parse($source)));
    }

    public function testARepeatedIdFallsBackToAGeneratedOne(): void
    {
        $diagram = (new MindmapDiagramParser())->parse("mindmap\n  root((Atelier))\n    a[One]\n    a[Two]\n");

        $this->assertSame(['a', 'mindmap_node_3'], array_map(static fn (MindmapNode $node): string => $node->id, $diagram->root->children));
    }

    public function testReadsBangAndCloudShapesAsMermaidDoes(): void
    {
        $diagram = (new MindmapDiagramParser())->parse("mindmap\n  root((Atelier))\n    a))Bang((\n    b)Cloud(\n    c(Also a cloud((\n    d[Square)\n");

        $this->assertSame(
            [MindmapShape::Bang, MindmapShape::Cloud, MindmapShape::Cloud, MindmapShape::Square],
            array_map(static fn (MindmapNode $node): MindmapShape => $node->shape, $diagram->root->children),
        );
        $this->assertSame(
            "mindmap\n  root((Atelier))\n    a))Bang((\n    b)Cloud(\n    c)Also a cloud(\n    d[Square]\n",
            (new MindmapDiagramSerializer())->serialize($diagram),
        );
    }

    public function testKeepsIconsAndClassesOnTheNodeAbove(): void
    {
        $source = "mindmap\n  root((Atelier))\n    Layout\n  ::icon(fa fa-book)\n      :::urgent  large\n    Diagram\n";

        $diagram = (new MindmapDiagramParser())->parse($source);

        $layout = $diagram->root->children[0];
        $this->assertSame(['fa fa-book', ['urgent', 'large']], [$layout->icon, $layout->classes]);
        $this->assertSame(['Layout', 'Diagram'], array_map(static fn (MindmapNode $node): string => $node->label, $diagram->root->children));
        $this->assertNull($diagram->root->icon);
        $this->assertSame(
            "mindmap\n  root((Atelier))\n    Layout\n      ::icon(fa fa-book)\n      :::urgent large\n    Diagram\n",
            (new MindmapDiagramSerializer())->serialize($diagram),
        );
    }

    public function testRejectsADecorationBeforeAnyNodeOrMisspelt(): void
    {
        foreach (["mindmap\n  ::icon(fa fa-book)\n  root\n" => [2, 'A mindmap icon or class line follows the node it decorates'], "mindmap\n  root\n  ::icon()\n" => [3, 'A mindmap decoration is "::icon(name)" or ":::class other-class"']] as $source => [$line, $message]) {
            try {
                (new MindmapDiagramParser())->parse($source);
                $this->fail('Expected a ParseException.');
            } catch (ParseException $exception) {
                $this->assertSame([$line, $message], [$exception->getLineNumber(), $exception->getDiagnostic()->message]);
            }
        }
    }

    public function testReadsAndWritesMermaidsColourByDepth(): void
    {
        $source = "---\nconfig:\n  mindmap:\n    colorBy: depth\n---\nmindmap\n  Root\n    A\n";
        $diagram = Diagram::fromMermaid($source);
        $model = $diagram->getModel();
        $this->assertInstanceOf(MindmapDiagram::class, $model);

        $this->assertTrue($model->colorByDepth);
        $this->assertSame($source, $diagram->toMermaid());
        $this->assertFalse((new MindmapDiagramParser())->parse("%%{init: {\"mindmap\": {\"colorBy\": \"branch\"}}}%%\nmindmap\n  Root\n")->colorByDepth);
        // One config map holds the theme and the setting.
        $this->assertSame("---\nconfig:\n  theme: dark\n  mindmap:\n    colorBy: depth\n---\nmindmap\n  Root\n    A\n", $diagram->withTheme(Theme::dark())->toMermaid());
        $warnings = Diagram::tryFromMermaid("%%{init: {\"mindmap\": {\"colorBy\": \"level\"}}}%%\nmindmap\n  Root\n")->getWarnings();
        $this->assertSame(['Ignored setting mindmap.colorBy'], array_map(static fn ($warning): string => $warning->message, $warnings));
    }

    public function testReadsAMarkdownStringOnOneLineAsItsText(): void
    {
        $diagram = (new MindmapDiagramParser())->parse("mindmap\n  \"`The **root**`\"\n    id1[\"`**Bold** and *slanted* (text)`\"]\n    id2((\"`snake_case * 2`\"))\n");

        $this->assertSame('The root', $diagram->root->label);
        $this->assertSame(['Bold and slanted (text)', 'snake_case * 2'], array_map(static fn ($node): string => $node->label, $diagram->root->children));
        $this->assertSame([MindmapShape::Square, MindmapShape::Circle], array_map(static fn ($node): MindmapShape => $node->shape, $diagram->root->children));
        $this->assertSame("mindmap\n  The root\n    id1[\"Bold and slanted (text)\"]\n    id2((snake_case * 2))\n", (new MindmapDiagramSerializer())->serialize($diagram));
    }

    public function testRejectsMarkdownStringsOverSeveralLinesWithAPreciseMessage(): void
    {
        $this->expectExceptionMessage('Mindmap Markdown strings ("`...`") are read on one line only');

        (new MindmapDiagramParser())->parse("mindmap\n    id1[\"`**Root** with\na second line`\"]\n");
    }

    public function testAGeneratedIdKeepsClearOfAWrittenOne(): void
    {
        $diagram = (new MindmapDiagramParser())->parse("mindmap\n  mindmap_node_2[Root]\n    Child\n");

        $this->assertSame('mindmap_node_2', $diagram->root->id);
        $this->assertSame('mindmap_node_3', $diagram->root->children[0]->id);
    }
}
