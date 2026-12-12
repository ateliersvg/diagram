<?php

declare(strict_types=1);

namespace Atelier\Diagram\Tests\Parser;

use Atelier\Diagram\C4\C4Attributes;
use Atelier\Diagram\C4\C4Boundary;
use Atelier\Diagram\C4\C4Diagram;
use Atelier\Diagram\C4\C4DiagramBuilder;
use Atelier\Diagram\C4\C4Element;
use Atelier\Diagram\C4\C4ElementKind;
use Atelier\Diagram\C4\C4Relationship;
use Atelier\Diagram\C4\C4View;
use Atelier\Diagram\Diagram;
use Atelier\Diagram\Exception\InvalidArgumentException;
use Atelier\Diagram\Exception\ParseException;
use Atelier\Diagram\Parser\C4DiagramParser;
use Atelier\Diagram\Parser\Support\HeaderParser;
use Atelier\Diagram\Parser\Support\Preamble;
use Atelier\Diagram\Renderer\Markdown\C4DiagramSerializer;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(C4DiagramParser::class)]
#[CoversClass(C4DiagramSerializer::class)]
#[CoversClass(C4DiagramBuilder::class)]
#[CoversClass(C4Diagram::class)]
#[CoversClass(C4Boundary::class)]
#[CoversClass(C4Element::class)]
#[CoversClass(C4Relationship::class)]
#[CoversClass(C4ElementKind::class)]
#[CoversClass(C4View::class)]
#[CoversClass(C4Attributes::class)]
#[CoversClass(Preamble::class)]
final class C4DiagramParserTest extends TestCase
{
    public function testParsesC4ContainerSubset(): void
    {
        $diagram = (new C4DiagramParser())->parse(<<<'MERMAID'
            C4Container
                title Shop platform
                Person(buyer, "Buyer", "Places orders")
                System_Ext(stripe, "Stripe", "Payment provider")
                System_Boundary(shop, "Shop Platform") {
                    Container(web, "Web App", "Symfony", "Checkout UI")
                    ContainerDb(db, "Orders DB", "PostgreSQL", "Order state")
                }
                Rel(buyer, web, "uses")
                Rel(web, db, "writes", "SQL")
            MERMAID);

        $this->assertSame(C4View::Container, $diagram->view);
        $this->assertSame('Shop platform', $diagram->title?->text);
        $this->assertSame('shop', $diagram->boundaries[0]->id);
        $this->assertSame('buyer', $diagram->elements[0]->id);
        $this->assertSame(C4ElementKind::SystemExternal, $diagram->elements[1]->kind);
        $this->assertSame('shop', $diagram->elements[2]->boundaryId);
        $this->assertSame('SQL', $diagram->relationships[1]->technology?->text);
    }

    public function testParsesWithPreMatchedHeader(): void
    {
        $source = <<<'MERMAID'
            C4Context
                Person(user, "User")
                System(app, "Application")
                Rel(user, app, "uses")
            MERMAID;
        $header = HeaderParser::firstSignificantLine($source);

        $diagram = (new C4DiagramParser())->parse($source, null, $header);

        $this->assertSame(C4View::Context, $diagram->view);
        $this->assertSame('User', $diagram->elements[0]->label->text);
        $this->assertSame('uses', $diagram->relationships[0]->label->text);
    }

    public function testRoundTripsCanonicalMermaid(): void
    {
        $source = <<<'MERMAID'
            C4Component
                title Checkout API
                System_Boundary(api, "Checkout API") {
                    Component(orders, "Orders", "PHP")
                    ComponentDb(db, "Orders DB", "PostgreSQL")
                }
                Rel(orders, db, "writes")
            MERMAID;

        $parser = new C4DiagramParser();
        $serializer = new C4DiagramSerializer();

        $mermaid = $serializer->serialize($parser->parse($source));

        $this->assertSame($mermaid, $serializer->serialize($parser->parse($mermaid)));
    }

    public function testRejectsUnsupportedSyntaxWithLineContext(): void
    {
        try {
            (new C4DiagramParser())->parse("C4Context\nDeployment_Node(node, \"Node\")\n");
            $this->fail('Expected a ParseException.');
        } catch (ParseException $exception) {
            $this->assertSame('Unsupported C4 diagram syntax at line 2: "Deployment_Node(node, "Node")"', $exception->getMessage());
            $this->assertSame('parser.unsupported_syntax', $exception->getDiagnostic()->code);
        }
    }

    public function testRejectsNestedBoundary(): void
    {
        try {
            (new C4DiagramParser())->parse("C4Container\nSystem_Boundary(a, \"A\") {\nSystem_Boundary(b, \"B\") {\n}\n}\n");
            $this->fail('Expected a ParseException.');
        } catch (ParseException $exception) {
            $this->assertSame('Nested C4 boundaries are not supported at line 3: "System_Boundary(b, "B") {"', $exception->getMessage());
            $this->assertSame('parser.syntax_error', $exception->getDiagnostic()->code);
        }
    }

    public function testRejectsUnexpectedBoundaryEnd(): void
    {
        try {
            (new C4DiagramParser())->parse("C4Context\n}\n");
            $this->fail('Expected a ParseException.');
        } catch (ParseException $exception) {
            $this->assertSame('Unexpected C4 boundary block end at line 2: "}"', $exception->getMessage());
            $this->assertSame('parser.unexpected_block_end', $exception->getDiagnostic()->code);
        }
    }

    public function testRejectsUnsupportedPlainLine(): void
    {
        try {
            (new C4DiagramParser())->parse("C4Context\nthis is not a call\n");
            $this->fail('Expected a ParseException.');
        } catch (ParseException $exception) {
            $this->assertSame('Unsupported C4 diagram syntax at line 2: "this is not a call"', $exception->getMessage());
            $this->assertSame('parser.unsupported_syntax', $exception->getDiagnostic()->code);
        }
    }

    public function testRejectsUnclosedQuotedArgument(): void
    {
        try {
            (new C4DiagramParser())->parse("C4Context\nPerson(user, \"User)\n");
            $this->fail('Expected a ParseException.');
        } catch (ParseException $exception) {
            $this->assertSame('Invalid C4 element argument list at line 2: "Person(user, "User)"', $exception->getMessage());
            $this->assertSame('parser.syntax_error', $exception->getDiagnostic()->code);
        }
    }

    public function testRejectsArgumentListWithoutComma(): void
    {
        try {
            (new C4DiagramParser())->parse("C4Context\nPerson(\"user\" \"User\")\n");
            $this->fail('Expected a ParseException.');
        } catch (ParseException $exception) {
            $this->assertSame('Expected a comma after a C4 element argument; Mermaid ends a quoted text at its next double quote and has no escape for one at line 2: "Person("user" "User")"', $exception->getMessage());
            $this->assertSame('parser.syntax_error', $exception->getDiagnostic()->code);
        }
    }

    public function testRejectsWrongArgumentCount(): void
    {
        try {
            (new C4DiagramParser())->parse("C4Context\nRel(user, app)\n");
            $this->fail('Expected a ParseException.');
        } catch (ParseException $exception) {
            $this->assertSame('Invalid C4 relationship argument count at line 2: "Rel(user, app)"', $exception->getMessage());
            $this->assertSame('parser.syntax_error', $exception->getDiagnostic()->code);
        }
    }

    public function testRejectsAnArgumentListOfOnlyBlanks(): void
    {
        try {
            (new C4DiagramParser())->parse("C4Context\nPerson( )\n");
            $this->fail('Expected a ParseException.');
        } catch (ParseException $exception) {
            $this->assertSame('Invalid C4 element argument count at line 2: "Person( )"', $exception->getMessage());
            $this->assertSame('parser.syntax_error', $exception->getDiagnostic()->code);
        }
    }

    public function testRejectsUnclosedBoundary(): void
    {
        try {
            (new C4DiagramParser())->parse("C4Container\nSystem_Boundary(shop, \"Shop\") {\nContainer(api, \"API\")\n");
            $this->fail('Expected a ParseException.');
        } catch (ParseException $exception) {
            $this->assertSame('Unclosed C4 boundary at line 2: "System_Boundary(shop, "Shop") {"', $exception->getMessage());
            $this->assertSame('parser.unclosed_block', $exception->getDiagnostic()->code);
        }
    }

    /**
     * Mermaid reads `$name="value"` as an attribute: kept and written back,
     * not drawn as text.
     */
    public function testReadsSpriteTagsAndLinkAndWritesThemBack(): void
    {
        $source = "C4Context\n    System_Boundary(c, \"C\", \$tags=\"bt\", \$link=\"https://example.com/c\") {\n        System(d, \"D\")\n    }\n    Person(a, \"A\", \"d\", \$sprite=\"user\", \$tags = \"x,y\", \$link=\"https://example.com\")\n    System(b, \"B\", \$tags=\"v1\")\n    Rel(a, b, \"uses\", \$tags=\"t\", \$link=\"l\")\n";
        $diagram = (new C4DiagramParser())->parse($source);

        $this->assertEquals(new C4Attributes('user', 'x,y', 'https://example.com'), $diagram->elements[1]->attributes);
        $this->assertSame('d', $diagram->elements[1]->description?->text);
        $this->assertEquals(new C4Attributes(tags: 'v1'), $diagram->elements[2]->attributes);
        $this->assertNull($diagram->elements[2]->description);
        $this->assertEquals(new C4Attributes(tags: 't', link: 'l'), $diagram->relationships[0]->attributes);
        $this->assertEquals(new C4Attributes(tags: 'bt', link: 'https://example.com/c'), $diagram->boundaries[0]->attributes);
        $this->assertSame(
            "C4Context\n    System_Boundary(c, \"C\", \$tags=\"bt\", \$link=\"https://example.com/c\") {\n        System(d, \"D\")\n    }\n    Person(a, \"A\", \"d\", \$sprite=\"user\", \$tags=\"x,y\", \$link=\"https://example.com\")\n    System(b, \"B\", \$tags=\"v1\")\n    Rel(a, b, \"uses\", \$tags=\"t\", \$link=\"l\")\n",
            (new C4DiagramSerializer())->serialize($diagram),
        );
        $svg = Diagram::of($diagram)->toSvg();
        $this->assertStringNotContainsString('v1', $svg);
        $this->assertStringNotContainsString('example.com', $svg);
    }

    /**
     * Mermaid fills one slot per argument, a named one too, wherever it
     * stands past the required ones: the text after `$tags` in the
     * technology slot is the description. The last of two `$tags` counts,
     * and an empty technology, as toMermaid() writes before a description,
     * is none.
     */
    public function testReadsANamedArgumentInAnySlotAsMermaidDoes(): void
    {
        $diagram = (new C4DiagramParser())->parse("C4Container\n    Container(a, \"A\", \$tags=\"x\", \"Checkout UI\")\n    Container(b, \"B\", \"\", \"Stock\", \$tags=\"x\", \$tags=\"y\")\n    Rel(a, b, \"reads\", \$link=\"l\")\n");

        $this->assertNull($diagram->elements[0]->technology);
        $this->assertSame('Checkout UI', $diagram->elements[0]->description?->text);
        $this->assertEquals(new C4Attributes(tags: 'x'), $diagram->elements[0]->attributes);
        $this->assertNull($diagram->elements[1]->technology);
        $this->assertEquals(new C4Attributes(tags: 'y'), $diagram->elements[1]->attributes);
        $mermaid = (new C4DiagramSerializer())->serialize($diagram);
        $this->assertStringContainsString("    Container(a, \"A\", \"\", \"Checkout UI\", \$tags=\"x\")\n", $mermaid);
        $this->assertEquals($diagram, (new C4DiagramParser())->parse($mermaid));
    }

    public function testRejectsAttributesItCannotRead(): void
    {
        foreach ([
            'Person(a, "A", $descr="d")' => 'Unsupported C4 attribute "$descr"; this package reads $sprite, $tags and $link',
            'Person(a, $tags="x", "A")' => 'A C4 element needs its first 2 arguments before "$tags"',
            'Rel(a, b, $link="l")' => 'A C4 relationship needs its first 3 arguments before "$link"',
            'Person(a, "A", $tags="x", "d")' => 'Invalid C4 element argument count',
            'Person(a, "A", $tags="")' => 'C4 $tags must be non-empty and contain no double quote or line break',
            'Person(a, "A", $tags="x" y)' => 'Invalid C4 element argument list',
            'Person(a, "say "hi" now")' => 'Expected a comma after a C4 element argument; Mermaid ends a quoted text at its next double quote and has no escape for one',
            'Person(a, A "x")' => 'Expected a comma after a C4 element argument; Mermaid ends a quoted text at its next double quote and has no escape for one',
        ] as $statement => $message) {
            try {
                (new C4DiagramParser())->parse("C4Context\n".$statement."\n");
                $this->fail($statement);
            } catch (ParseException $exception) {
                $this->assertSame($message.' at line 2: "'.$statement.'"', $exception->getMessage());
            }
        }
    }

    public function testAttributesHoldOneLineWithoutDoubleQuote(): void
    {
        foreach (['sprite' => [' ', null, null], 'tags' => [null, 'a"b', null], 'link' => [null, null, "a\nb"]] as $name => $values) {
            try {
                new C4Attributes(...$values);
                $this->fail($name);
            } catch (InvalidArgumentException $exception) {
                $this->assertSame(\sprintf('C4 $%s must be non-empty and contain no double quote or line break.', $name), $exception->getMessage());
            }
        }
        $this->assertSame(['tags' => 't'], (new C4Attributes(tags: 't'))->toArray());
    }

    /**
     * Mermaid draws an element whose $sprite or $tags names a shape in that
     * shape; this package does not, and says so.
     */
    public function testWarnsWhenASpriteOrTagAsksForAShapeItDoesNotDraw(): void
    {
        $result = Diagram::tryFromMermaid("C4Context\n  Container(q, \"Queue\", \"Rabbit\", \$tags=\"v1, queue\")\n  ContainerDb(d, \"DB\", \$sprite=\"db\")\n  Person(p, \"P\", \$tags=\"x\")\n  System(s, \"S\", \$sprite=\"Person\")\n  Rel(p, s, \"r\", \$tags=\"db\")\n");

        $this->assertTrue($result->isSuccess());
        $this->assertSame(
            [
                [2, 'Ignored shape of $sprite or $tags: Mermaid draws this Container as a horizontal cylinder, this package by its macro'],
                [5, 'Ignored shape of $sprite or $tags: Mermaid draws this System as a person, this package by its macro'],
            ],
            array_map(static fn ($warning): array => [$warning->span->startLine, $warning->message], $result->getWarnings()),
        );
        $this->assertSame('framed rectangle', C4Attributes::mermaidShape(null, 'component'));
        $this->assertNull(C4Attributes::mermaidShape('logo', 'v1'));
    }
}
