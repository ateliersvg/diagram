<?php

declare(strict_types=1);

namespace Atelier\Diagram\Tests\Er;

use Atelier\Diagram\Er\ErAttribute;
use Atelier\Diagram\Er\ErCardinality;
use Atelier\Diagram\Er\ErDiagram;
use Atelier\Diagram\Er\ErDiagramBuilder;
use Atelier\Diagram\Er\ErEntity;
use Atelier\Diagram\Er\ErRelationship;
use Atelier\Diagram\Exception\InvalidArgumentException;
use Atelier\Diagram\Exception\ParseException;
use Atelier\Diagram\Layout\Er\ErLayoutEngine;
use Atelier\Diagram\Model\LineStyle;
use Atelier\Diagram\Parser\ErDiagramParser;
use Atelier\Diagram\Renderer\Markdown\ErDiagramSerializer;
use Atelier\Diagram\Scene\LineNode;
use Atelier\Diagram\Scene\PathNode;
use Atelier\Diagram\Scene\TextNode;
use Atelier\Diagram\Theme\Theme;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(ErCardinality::class)]
#[CoversClass(ErAttribute::class)]
#[CoversClass(ErRelationship::class)]
#[CoversClass(ErDiagram::class)]
#[CoversClass(ErDiagramBuilder::class)]
#[CoversClass(ErDiagramParser::class)]
#[CoversClass(ErDiagramSerializer::class)]
#[CoversClass(ErLayoutEngine::class)]
final class ErFidelityTest extends TestCase
{
    #[DataProvider('cardinalities')]
    public function testEachEndHasItsOwnToken(ErCardinality $cardinality, string $left, string $right): void
    {
        $this->assertSame($left, $cardinality->left());
        $this->assertSame($right, $cardinality->right());
        $this->assertSame($cardinality, ErCardinality::fromToken($left));
        $this->assertSame($cardinality, ErCardinality::fromToken($right));
    }

    /**
     * @return iterable<string, array{ErCardinality, string, string}>
     */
    public static function cardinalities(): iterable
    {
        yield 'zero or one' => [ErCardinality::ZeroOrOne, '|o', 'o|'];
        yield 'exactly one' => [ErCardinality::ExactlyOne, '||', '||'];
        yield 'zero or more' => [ErCardinality::ZeroOrMore, '}o', 'o{'];
        yield 'one or more' => [ErCardinality::OneOrMore, '}|', '|{'];
    }

    public function testWritesMermaidTokensOnBothSides(): void
    {
        $relationship = new ErRelationship('A', ErCardinality::ZeroOrMore, 'B', ErCardinality::ZeroOrOne, identifying: false);

        $this->assertSame('}o..o|', $relationship->edgeToken());
    }

    public function testParsesMermaidAndLegacyCardinalitySpellings(): void
    {
        $parser = new ErDiagramParser();
        $mermaid = $parser->parse("erDiagram\n    A }o--o| B : has\n")->relationships[0];
        $legacy = $parser->parse("erDiagram\n    A o{--|o B : has\n")->relationships[0];

        $this->assertSame([ErCardinality::ZeroOrMore, ErCardinality::ZeroOrOne], [$mermaid->fromCardinality, $mermaid->toCardinality]);
        $this->assertEquals($mermaid, $legacy);
    }

    public function testParsesKeysCommentsDottedLinesAndHyphenatedNames(): void
    {
        $source = <<<'MERMAID'
            ---
            title: Orders schema
            ---
            erDiagram
                ORDER {
                    int id PK
                    int customer_id FK "the buyer"
                    string reference UK, FK
                }
                LINE-ITEM {
                }
                DELIVERY-ADDRESS {
                }
                ORDER ||--|{ LINE-ITEM : contains
                ORDER }|..|{ DELIVERY-ADDRESS : "ships to"

            MERMAID;
        $diagram = (new ErDiagramParser())->parse($source);

        $this->assertSame('Orders schema', $diagram->title?->text);
        $this->assertSame(
            [['id', ['PK'], null], ['customer_id', ['FK'], 'the buyer'], ['reference', ['UK', 'FK'], null]],
            array_map(static fn (ErAttribute $attribute): array => [$attribute->name, $attribute->keys, $attribute->comment], $diagram->entities[0]->attributes),
        );
        $this->assertTrue($diagram->relationships[0]->identifying);
        $this->assertFalse($diagram->relationships[1]->identifying);
        $this->assertSame('ships to', $diagram->relationships[1]->label?->text);
        $this->assertSame($source, (new ErDiagramSerializer())->serialize($diagram));
    }

    public function testABareEntityNameDeclaresAnEntity(): void
    {
        $diagram = (new ErDiagramParser())->parse("erDiagram\n    PRODUCT\n");

        $this->assertSame('PRODUCT', $diagram->entities[0]->id);
    }

    public function testAttributeValidation(): void
    {
        foreach ([
            static fn () => new ErAttribute('int', 'id', ['PRIMARY']),
            static fn () => new ErAttribute('int', 'id', [], '  '),
        ] as $invalid) {
            try {
                $invalid();
                $this->fail('Expected an InvalidArgumentException.');
            } catch (InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function testTheBuilderProducesTheParsedModel(): void
    {
        $built = (new ErDiagramBuilder())
            ->title('Shop')
            ->attribute('ORDER', 'int', 'id', ['PK'], 'surrogate key')
            ->relationship('CUSTOMER', ErCardinality::ExactlyOne, 'ORDER', ErCardinality::ZeroOrMore, 'places')
            ->relationship('ORDER', '}o', 'TAG', 'o{', 'tagged with', identifying: false)
            ->build();

        $this->assertEquals($built, (new ErDiagramParser())->parse((new ErDiagramSerializer())->serialize($built)));
    }

    public function testKeysTitleAndDashedLinesAreDrawn(): void
    {
        $scene = (new ErLayoutEngine())->layout(
            (new ErDiagramBuilder())
                ->title('Shop')
                ->attribute('ORDER', 'int', 'id', ['PK', 'FK'])
                ->relationship('ORDER', '||', 'TAG', 'o{', identifying: false)
                ->build(),
            Theme::default(),
        );

        $texts = array_map(static fn (TextNode $node): string => $node->text, array_values(array_filter($scene->nodes, static fn ($node): bool => $node instanceof TextNode)));
        $this->assertContains('Shop', $texts);
        $this->assertContains('PK,FK', $texts);
        $this->assertNotContains('o{', $texts, 'Cardinalities are drawn as crow\'s feet.');

        $dashed = array_filter($scene->nodes, static fn ($node): bool => ($node instanceof LineNode || $node instanceof PathNode) && LineStyle::Dashed === $node->style->lineStyle);
        $this->assertCount(1, $dashed);
    }

    public function testAnEmptySourceNamesTheHeaderItExpects(): void
    {
        try {
            (new ErDiagramParser())->parse('');
            $this->fail('Expected a ParseException.');
        } catch (ParseException $exception) {
            $this->assertSame('parser.missing_header', $exception->getDiagnostic()->code);
            $this->assertStringContainsString('"erDiagram"', $exception->getMessage());
        }
    }

    public function testTheSerializerRejectsAnIdMermaidCannotRead(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Cannot render ER diagram to Mermaid: entity id "Line item" is not a supported identifier.');

        (new ErDiagramSerializer())->serialize(new ErDiagram([new ErEntity('ORDER', []), new ErEntity('Line item', [])]));
    }

    public function testAnUnclosedFrontmatterIsReportedAsSuch(): void
    {
        try {
            (new ErDiagramParser())->parse("---\ntitle: Orders\n");
            $this->fail('Expected a ParseException.');
        } catch (ParseException $exception) {
            $this->assertSame('parser.unclosed_block', $exception->getDiagnostic()->code);
            $this->assertSame(1, $exception->getLineNumber());
        }
    }
}
