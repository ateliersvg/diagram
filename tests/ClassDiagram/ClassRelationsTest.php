<?php

declare(strict_types=1);

namespace Atelier\Diagram\Tests\ClassDiagram;

use Atelier\Diagram\ClassDiagram\ClassBox;
use Atelier\Diagram\ClassDiagram\ClassDiagram;
use Atelier\Diagram\ClassDiagram\ClassDiagramBuilder;
use Atelier\Diagram\ClassDiagram\ClassRelation;
use Atelier\Diagram\ClassDiagram\ClassRelationKind;
use Atelier\Diagram\Exception\InvalidArgumentException;
use Atelier\Diagram\Exception\ParseException;
use Atelier\Diagram\Layout\ClassDiagram\ClassDiagramLayoutEngine;
use Atelier\Diagram\Model\LineStyle;
use Atelier\Diagram\Parser\ClassDiagramParser;
use Atelier\Diagram\Renderer\Markdown\ClassDiagramSerializer;
use Atelier\Diagram\Scene\RectNode;
use Atelier\Diagram\Scene\TextNode;
use Atelier\Diagram\Theme\Theme;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(ClassRelationKind::class)]
#[CoversClass(ClassRelation::class)]
#[CoversClass(ClassBox::class)]
#[CoversClass(ClassDiagram::class)]
#[CoversClass(ClassDiagramBuilder::class)]
#[CoversClass(ClassDiagramParser::class)]
#[CoversClass(ClassDiagramSerializer::class)]
#[CoversClass(ClassDiagramLayoutEngine::class)]
final class ClassRelationsTest extends TestCase
{
    #[DataProvider('relations')]
    public function testReadsEachRelationTokenWithItsMarkerOnTheTarget(string $statement, string $from, string $to, ClassRelationKind $kind, string $canonical): void
    {
        $diagram = (new ClassDiagramParser())->parse("classDiagram\n    ".$statement."\n");
        $relation = $diagram->relations[0];

        $this->assertSame([$from, $to, $kind], [$relation->from, $relation->to, $relation->kind]);
        // Classes keep the order they were written in, whichever side the marker is on.
        $this->assertSame(['A', 'B'], array_map(static fn (ClassBox $class): string => $class->id, $diagram->classes));
        $this->assertStringEndsWith('    '.$canonical."\n", (new ClassDiagramSerializer())->serialize($diagram));
    }

    /**
     * @return iterable<string, array{string, string, string, ClassRelationKind, string}>
     */
    public static function relations(): iterable
    {
        yield 'association' => ['A --> B', 'A', 'B', ClassRelationKind::Association, 'A --> B'];
        yield 'association, mirrored' => ['A <-- B', 'B', 'A', ClassRelationKind::Association, 'B --> A'];
        yield 'inheritance' => ['A --|> B', 'A', 'B', ClassRelationKind::Inheritance, 'A --|> B'];
        yield 'inheritance, mirrored' => ['A <|-- B', 'B', 'A', ClassRelationKind::Inheritance, 'B --|> A'];
        yield 'realization' => ['A ..|> B', 'A', 'B', ClassRelationKind::Realization, 'A ..|> B'];
        yield 'realization, mirrored' => ['A <|.. B', 'B', 'A', ClassRelationKind::Realization, 'B ..|> A'];
        yield 'composition' => ['A --* B', 'A', 'B', ClassRelationKind::Composition, 'A --* B'];
        yield 'composition, mirrored' => ['A *-- B', 'B', 'A', ClassRelationKind::Composition, 'B --* A'];
        yield 'aggregation' => ['A --o B', 'A', 'B', ClassRelationKind::Aggregation, 'A --o B'];
        yield 'aggregation, mirrored' => ['A o-- B', 'B', 'A', ClassRelationKind::Aggregation, 'B --o A'];
        yield 'dependency' => ['A ..> B', 'A', 'B', ClassRelationKind::Dependency, 'A ..> B'];
        yield 'dependency, mirrored' => ['A <.. B', 'B', 'A', ClassRelationKind::Dependency, 'B ..> A'];
        yield 'link' => ['A -- B', 'A', 'B', ClassRelationKind::Link, 'A -- B'];
        yield 'dashed link' => ['A .. B', 'A', 'B', ClassRelationKind::DashedLink, 'A .. B'];
        yield 'no spaces' => ['A<|--B', 'B', 'A', ClassRelationKind::Inheritance, 'B --|> A'];
    }

    public function testRelationKindTraits(): void
    {
        $this->assertTrue(ClassRelationKind::Realization->isDashed());
        $this->assertFalse(ClassRelationKind::Inheritance->isDashed());
        $this->assertTrue(ClassRelationKind::Composition->isHierarchical());
        $this->assertFalse(ClassRelationKind::Dependency->isHierarchical());
        $this->assertNull(ClassRelationKind::fromToken('==>'));
    }

    public function testCardinalitiesFollowTheirClassWhenTheMarkerIsMirrored(): void
    {
        $relation = (new ClassDiagramParser())->parse("classDiagram\n    Order \"1\" *-- \"1..*\" OrderLine : contains\n")->relations[0];

        $this->assertSame(['OrderLine', '1..*', 'Order', '1', 'contains'], [$relation->from, $relation->fromCardinality, $relation->to, $relation->toCardinality, $relation->label?->text]);
    }

    public function testParsesClassBlocksAndStereotypes(): void
    {
        $diagram = (new ClassDiagramParser())->parse(<<<'MERMAID'
            classDiagram
                class Shape {
                    <<interface>>
                    +area() float
                    +perimeter() float
                }
                class Empty {}
                <<abstract>> Empty
                class Circle
                Circle : -float radius
            MERMAID);

        $this->assertSame(
            [['Shape', 'interface', ['+area() float', '+perimeter() float']], ['Empty', 'abstract', []], ['Circle', null, ['-float radius']]],
            array_map(static fn (ClassBox $class): array => [$class->id, $class->stereotype, array_map(static fn ($member): string => $member->text, $class->members)], $diagram->classes),
        );
    }

    public function testAnUnclosedClassBlockPointsAtItsOpeningLine(): void
    {
        try {
            (new ClassDiagramParser())->parse("classDiagram\n    class Shape {\n        +area() float\n");
            $this->fail('Expected a ParseException.');
        } catch (ParseException $exception) {
            $this->assertSame('parser.unclosed_block', $exception->getDiagnostic()->code);
            $this->assertSame(2, $exception->getDiagnostic()->span->startLine);
        }
    }

    public function testTitleStereotypeAndCardinalitiesRoundTrip(): void
    {
        $built = (new ClassDiagramBuilder())
            ->title('Shapes')
            ->class('Shape', 'interface')
            ->member('Shape', '+area() float')
            ->implements('Circle', 'Shape')
            ->extends('Circle', 'Ellipse')
            ->relation('Canvas', 'Shape', 'draws', ClassRelationKind::Aggregation, '0..*', '1')
            ->build();
        $serializer = new ClassDiagramSerializer();
        $mermaid = $serializer->serialize($built);

        $this->assertSame(<<<'MERMAID'
            ---
            title: Shapes
            ---
            classDiagram
                class Shape
                <<interface>> Shape
                Shape : +area() float
                class Circle
                class Ellipse
                class Canvas
                Circle ..|> Shape
                Circle --|> Ellipse
                Canvas "0..*" --o "1" Shape : draws

            MERMAID, $mermaid);
        $this->assertEquals($built, (new ClassDiagramParser())->parse($mermaid));
    }

    public function testAnEmptyStereotypeIsRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);

        (new ClassDiagramBuilder())->class('Shape', '  ');
    }

    public function testAParentSitsAboveItsChildren(): void
    {
        $scene = (new ClassDiagramLayoutEngine())->layout(
            (new ClassDiagramBuilder())->extends('Dog', 'Animal')->extends('Cat', 'Animal')->build(),
            Theme::default(),
        );

        $y = [];
        foreach ($scene->nodes as $node) {
            if ($node instanceof TextNode) {
                $y[$node->text] = $node->y;
            }
        }
        $this->assertLessThan($y['Dog'], $y['Animal']);
        $this->assertSame($y['Dog'], $y['Cat']);
    }

    public function testAnAssociationRanksItsSourceAboveItsTargetAsMermaidDoes(): void
    {
        $scene = (new ClassDiagramLayoutEngine())->layout((new ClassDiagramBuilder())->relation('User', 'Order')->build(), Theme::default());

        $boxes = array_values(array_filter($scene->nodes, static fn ($node): bool => $node instanceof RectNode));
        $this->assertGreaterThan($boxes[0]->y + $boxes[0]->height, $boxes[1]->y);
    }

    public function testEachKindDrawsItsMarkerAndLine(): void
    {
        $theme = Theme::default();
        $engine = new ClassDiagramLayoutEngine();
        // Relations are painted first, under the class boxes.
        $relation = static function (ClassRelationKind $kind) use ($engine, $theme): array {
            $nodes = [];
            foreach ($engine->layout((new ClassDiagramBuilder())->relation('A', 'B', kind: $kind)->build(), $theme)->nodes as $node) {
                if ($node instanceof RectNode) {
                    break;
                }
                $nodes[] = $node;
            }

            return $nodes;
        };

        [$line, $triangle] = $relation(ClassRelationKind::Realization);
        $this->assertSame(LineStyle::Dashed, $line->style->lineStyle);
        // Hollow triangle: filled with the canvas colour.
        $this->assertSame($theme->backgroundColor, $triangle->style->fill);

        [$line, $diamond] = $relation(ClassRelationKind::Composition);
        $this->assertSame(LineStyle::Solid, $line->style->lineStyle);
        $this->assertSame($theme->nodeStrokeColor, $diamond->style->fill);
        $this->assertSame(3, substr_count($diamond->data, ' L '));

        $this->assertSame($theme->backgroundColor, $relation(ClassRelationKind::Aggregation)[1]->style->fill);
        $this->assertNull($relation(ClassRelationKind::Dependency)[1]->style->fill);
        $this->assertCount(1, $relation(ClassRelationKind::Link));
    }

    public function testStereotypeTitleAndCardinalitiesAreDrawn(): void
    {
        $scene = (new ClassDiagramLayoutEngine())->layout(
            (new ClassDiagramBuilder())->title('Shapes')->class('Shape', 'interface')->relation('Canvas', 'Shape', null, ClassRelationKind::Association, '1', '0..*')->build(),
            Theme::default(),
        );

        $texts = array_map(static fn (TextNode $node): string => $node->text, array_values(array_filter($scene->nodes, static fn ($node): bool => $node instanceof TextNode)));
        foreach (['Shapes', '«interface»', 'Shape', '1', '0..*'] as $expected) {
            $this->assertContains($expected, $texts);
        }
        $this->assertSame('Shapes', $scene->title);
    }

    public function testAnEmptySourceNamesTheHeaderItExpects(): void
    {
        try {
            (new ClassDiagramParser())->parse('');
            $this->fail('Expected a ParseException.');
        } catch (ParseException $exception) {
            $this->assertSame('parser.missing_header', $exception->getDiagnostic()->code);
            $this->assertStringContainsString('"classDiagram"', $exception->getMessage());
        }
    }

    public function testAnUnclosedFrontmatterIsReportedAsSuch(): void
    {
        try {
            (new ClassDiagramParser())->parse("---\ntitle: Orders\n");
            $this->fail('Expected a ParseException.');
        } catch (ParseException $exception) {
            $this->assertSame('parser.unclosed_block', $exception->getDiagnostic()->code);
            $this->assertSame(1, $exception->getLineNumber());
        }
    }
}
