<?php

declare(strict_types=1);

namespace Atelier\Diagram\Tests\Parser;

use Atelier\Diagram\Architecture\ArchitectureDiagram;
use Atelier\Diagram\Architecture\ArchitectureDiagramBuilder;
use Atelier\Diagram\Architecture\ArchitectureGroup;
use Atelier\Diagram\Architecture\ArchitectureNode;
use Atelier\Diagram\Architecture\ArchitectureNodeKind;
use Atelier\Diagram\Architecture\ArchitectureRelationship;
use Atelier\Diagram\Architecture\ArchitectureSide;
use Atelier\Diagram\Exception\InvalidArgumentException;
use Atelier\Diagram\Exception\ParseException;
use Atelier\Diagram\Parser\ArchitectureDiagramParser;
use Atelier\Diagram\Parser\Support\HeaderParser;
use Atelier\Diagram\Renderer\Markdown\ArchitectureDiagramSerializer;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ArchitectureDiagramParser::class)]
#[CoversClass(ArchitectureDiagramSerializer::class)]
#[CoversClass(ArchitectureDiagramBuilder::class)]
#[CoversClass(ArchitectureDiagram::class)]
#[CoversClass(ArchitectureGroup::class)]
#[CoversClass(ArchitectureNode::class)]
#[CoversClass(ArchitectureRelationship::class)]
#[CoversClass(ArchitectureNodeKind::class)]
#[CoversClass(ArchitectureSide::class)]
final class ArchitectureDiagramParserTest extends TestCase
{
    public function testParsesArchitectureSubset(): void
    {
        $diagram = (new ArchitectureDiagramParser())->parse(<<<'MERMAID'
            architecture
                title Checkout platform
                group Web [Web tier]
                    component App [Frontend app]
                    component Api [Checkout API]
                group Data [Data tier]
                    database Orders [Orders DB]
                App -> Api : calls
                Api -> Orders : writes
            MERMAID);

        $this->assertSame('Checkout platform', $diagram->title?->text);
        $this->assertSame('Web tier', $diagram->groups[0]->label->text);
        $this->assertSame('App', $diagram->nodes[0]->id);
        $this->assertSame('Web', $diagram->nodes[1]->groupId);
        $this->assertSame(ArchitectureNodeKind::Database, $diagram->nodes[2]->kind);
        $this->assertSame('writes', $diagram->relationships[1]->label?->text);
    }

    public function testParsesWithPreMatchedHeader(): void
    {
        $source = <<<'MERMAID'
            architecture
                group Web [Web tier]
                    component App [Frontend app]
                App -> App : self
            MERMAID;
        $header = HeaderParser::firstSignificantLine($source);

        $diagram = (new ArchitectureDiagramParser())->parse($source, null, $header);

        $this->assertSame('Web tier', $diagram->groups[0]->label->text);
        $this->assertSame('App', $diagram->nodes[0]->id);
        $this->assertSame('Web', $diagram->nodes[0]->groupId);
        $this->assertSame('self', $diagram->relationships[0]->label?->text);
    }

    public function testRoundTripsCanonicalMermaid(): void
    {
        $source = <<<'MERMAID'
            architecture
                title Checkout platform
                group Web [Web tier]
                    component App [Frontend app]
                    component Api [Checkout API]
                App -> Api : calls
            MERMAID;

        $parser = new ArchitectureDiagramParser();
        $serializer = new ArchitectureDiagramSerializer();

        $mermaid = $serializer->serialize($parser->parse($source));

        $this->assertSame($mermaid, $serializer->serialize($parser->parse($mermaid)));
    }

    public function testRejectsUnsupportedSyntaxWithLineContext(): void
    {
        try {
            (new ArchitectureDiagramParser())->parse("architecture\nservice Api [Checkout API]\n");
            $this->fail('Expected a ParseException.');
        } catch (ParseException $exception) {
            $this->assertSame('Unsupported architecture diagram syntax at line 2: "service Api [Checkout API]"', $exception->getMessage());
            $this->assertSame('parser.unsupported_syntax', $exception->getDiagnostic()->code);
            $this->assertSame('service Api [Checkout API]', $exception->getDiagnostic()->source?->content);
            $this->assertSame(2, $exception->getDiagnostic()->span->startLine);
            $this->assertSame(2, $exception->getDiagnostic()->span->endLine);
        }
    }

    public function testRejectsUnexpectedHeaderWithLineContext(): void
    {
        try {
            (new ArchitectureDiagramParser())->parse("block\n");
            $this->fail('Expected a ParseException.');
        } catch (ParseException $exception) {
            $this->assertSame('Expected "architecture" or "architecture-beta" header at line 1: "block"', $exception->getMessage());
            $this->assertSame('parser.expected_header', $exception->getDiagnostic()->code);
            $this->assertSame('block', $exception->getDiagnostic()->source?->content);
            $this->assertSame(1, $exception->getDiagnostic()->span->startLine);
            $this->assertSame(1, $exception->getDiagnostic()->span->endLine);
        }
    }

    public function testRejectsMissingHeaderWithLineContext(): void
    {
        try {
            (new ArchitectureDiagramParser())->parse("%% comment\n\n");
            $this->fail('Expected a ParseException.');
        } catch (ParseException $exception) {
            $this->assertSame('Missing "architecture" header at line 1: ""', $exception->getMessage());
            $this->assertSame('parser.missing_header', $exception->getDiagnostic()->code);
            $this->assertSame('', $exception->getDiagnostic()->source?->content);
            $this->assertSame(1, $exception->getDiagnostic()->span->startLine);
            $this->assertSame(1, $exception->getDiagnostic()->span->endLine);
        }
    }

    public function testRejectsRelationshipBeforeNodeWithLineContext(): void
    {
        try {
            (new ArchitectureDiagramParser())->parse("architecture\nApp -> Api : calls\n");
            $this->fail('Expected a ParseException.');
        } catch (ParseException $exception) {
            $this->assertSame('Architecture relationship references unknown node "App" at line 2: "App -> Api : calls"', $exception->getMessage());
            $this->assertSame('parser.semantic_error', $exception->getDiagnostic()->code);
            $this->assertSame('App -> Api : calls', $exception->getDiagnostic()->source?->content);
            $this->assertSame(2, $exception->getDiagnostic()->span->startLine);
            $this->assertSame(2, $exception->getDiagnostic()->span->endLine);
        }
    }

    public function testRejectsDuplicateNodeWithStableDiagnostic(): void
    {
        try {
            (new ArchitectureDiagramParser())->parse("architecture\ncomponent App\ncomponent App\n");
            $this->fail('Expected a ParseException.');
        } catch (ParseException $exception) {
            $this->assertSame('Duplicate architecture node id "App" at line 3: "component App"', $exception->getMessage());
            $this->assertSame('parser.semantic_error', $exception->getDiagnostic()->code);
            $this->assertSame('component App', $exception->getDiagnostic()->source?->content);
            $this->assertSame(3, $exception->getDiagnostic()->span->startLine);
            $this->assertSame(3, $exception->getDiagnostic()->span->endLine);
        }
    }

    public function testRejectsDuplicateGroupWithStableDiagnostic(): void
    {
        try {
            (new ArchitectureDiagramParser())->parse("architecture\ngroup Web [Web tier]\ngroup Web [Web tier]\n");
            $this->fail('Expected a ParseException.');
        } catch (ParseException $exception) {
            $this->assertSame('Duplicate architecture group id "Web" at line 3: "group Web [Web tier]"', $exception->getMessage());
            $this->assertSame('parser.semantic_error', $exception->getDiagnostic()->code);
            $this->assertSame('group Web [Web tier]', $exception->getDiagnostic()->source?->content);
            $this->assertSame(3, $exception->getDiagnostic()->span->startLine);
            $this->assertSame(3, $exception->getDiagnostic()->span->endLine);
        }
    }

    public function testRejectsUnknownRelationshipNodeWithStableDiagnostic(): void
    {
        try {
            (new ArchitectureDiagramParser())->parse("architecture\ncomponent App\nApp -> Api : calls\n");
            $this->fail('Expected a ParseException.');
        } catch (ParseException $exception) {
            $this->assertSame('Architecture relationship references unknown node "Api" at line 3: "App -> Api : calls"', $exception->getMessage());
            $this->assertSame('parser.semantic_error', $exception->getDiagnostic()->code);
            $this->assertSame('App -> Api : calls', $exception->getDiagnostic()->source?->content);
            $this->assertSame(3, $exception->getDiagnostic()->span->startLine);
            $this->assertSame(3, $exception->getDiagnostic()->span->endLine);
        }
    }

    public function testRejectsEmptyNodeLabel(): void
    {
        try {
            (new ArchitectureDiagramParser())->parse("architecture\ncomponent App []\n");
            $this->fail('Expected a ParseException.');
        } catch (ParseException $exception) {
            $this->assertSame('Architecture node label must not be empty at line 2: "component App []"', $exception->getMessage());
            $this->assertSame('parser.empty_label', $exception->getDiagnostic()->code);
            $this->assertSame(2, $exception->getDiagnostic()->span->startLine);
            $this->assertSame(2, $exception->getDiagnostic()->span->endLine);
        }
    }

    public function testRejectsEmptyGroupLabel(): void
    {
        try {
            (new ArchitectureDiagramParser())->parse("architecture\ngroup Web []\n");
            $this->fail('Expected a ParseException.');
        } catch (ParseException $exception) {
            $this->assertSame('Architecture group label must not be empty at line 2: "group Web []"', $exception->getMessage());
            $this->assertSame('parser.empty_label', $exception->getDiagnostic()->code);
            $this->assertSame('group Web []', $exception->getDiagnostic()->source?->content);
            $this->assertSame(2, $exception->getDiagnostic()->span->startLine);
            $this->assertSame(2, $exception->getDiagnostic()->span->endLine);
        }
    }

    public function testRejectsRelationshipBeforeNodeWithStableDiagnostic(): void
    {
        try {
            (new ArchitectureDiagramParser())->parse("architecture\nApp -> Api : calls\n");
            $this->fail('Expected a ParseException.');
        } catch (ParseException $exception) {
            $this->assertSame('Architecture relationship references unknown node "App" at line 2: "App -> Api : calls"', $exception->getMessage());
            $this->assertSame('parser.semantic_error', $exception->getDiagnostic()->code);
            $this->assertSame('App -> Api : calls', $exception->getDiagnostic()->source?->content);
            $this->assertSame(2, $exception->getDiagnostic()->span->startLine);
            $this->assertSame(2, $exception->getDiagnostic()->span->endLine);
        }
    }

    public function testRejectsEmptyRelationshipLabel(): void
    {
        try {
            (new ArchitectureDiagramParser())->parse("architecture\ncomponent App\ncomponent Api\nApp -> Api : \n");
            $this->fail('Expected a ParseException.');
        } catch (ParseException $exception) {
            $this->assertSame('Architecture relationship label must not be empty at line 4: "App -> Api :"', $exception->getMessage());
            $this->assertSame('parser.empty_label', $exception->getDiagnostic()->code);
            $this->assertSame('App -> Api :', $exception->getDiagnostic()->source?->content);
            $this->assertSame(4, $exception->getDiagnostic()->span->startLine);
            $this->assertSame(4, $exception->getDiagnostic()->span->endLine);
        }
    }

    public function testWritesTheMermaidArchitectureGrammar(): void
    {
        $diagram = (new ArchitectureDiagramBuilder())
            ->title('Checkout: v2')
            ->person('buyer', 'Buyer')
            ->group('api', 'API tier')
            ->container('app', 'App', 'api')
            ->database('db', 'Orders DB (pg)', 'api')
            ->queue('jobs', 'Jobs')
            ->external('stripe', 'Stripe')
            ->system('erp', 'ERP')
            ->component('cart', 'Cart')
            ->relationship('buyer', 'app')
            ->relationship('app', 'db', 'reads, writes')
            ->build();

        $mermaid = (new ArchitectureDiagramSerializer())->serialize($diagram);

        $this->assertSame(<<<'MERMAID'
            architecture-beta
                title Checkout: v2
                service buyer(user)[Buyer]
                service jobs(queue)[Jobs]
                service stripe(internet)[Stripe]
                service erp(cloud)[ERP]
                service cart[Cart]
                group api[API tier]
                service app(server)[App] in api
                service db(database)["Orders DB (pg)"] in api
                buyer:R --> L:app
                app:R -["reads, writes"]-> L:db

            MERMAID, $mermaid);

        // Every kind survives the trip through its icon.
        $kinds = static fn (ArchitectureDiagram $diagram): array => array_map(static fn (ArchitectureNode $node): array => [$node->id, $node->kind, $node->label->text, $node->groupId], $diagram->nodes);
        $parsed = (new ArchitectureDiagramParser())->parse($mermaid);
        $this->assertEqualsCanonicalizing($kinds($diagram), $kinds($parsed));
        $this->assertSame($mermaid, (new ArchitectureDiagramSerializer())->serialize($parsed));
    }

    public function testTheAtelierDialectIsStillRead(): void
    {
        $diagram = (new ArchitectureDiagramParser())->parse("architecture\n    group Web [Web tier]\n        component App [Frontend app]\n        database Orders [Orders DB]\n    App -> Orders : writes\n");

        $this->assertSame(
            "architecture-beta\n    group Web[Web tier]\n    service App[Frontend app] in Web\n    service Orders(database)[Orders DB] in Web\n    App:R -[writes]-> L:Orders\n",
            (new ArchitectureDiagramSerializer())->serialize($diagram),
        );
    }

    public function testIdsMermaidCannotReadAreEscaped(): void
    {
        $diagram = (new ArchitectureDiagramBuilder())
            ->group('Back', 'Back office')
            ->person('Buyer', 'Buyer')
            ->component('title_bar', 'Title bar', 'Back')
            ->component('in', 'Inbox', 'Back')
            ->relationship('Buyer', 'in')
            ->build();

        $mermaid = (new ArchitectureDiagramSerializer())->serialize($diagram);

        $this->assertSame("architecture-beta\n    service _Buyer(user)[Buyer]\n    group _Back[Back office]\n    service _title_bar[Title bar] in _Back\n    service _in[Inbox] in _Back\n    _Buyer:R --> L:_in\n", $mermaid);
        $this->assertSame($mermaid, (new ArchitectureDiagramSerializer())->serialize((new ArchitectureDiagramParser())->parse($mermaid)));
    }

    public function testRejectsIdsThatMeetOnceEscaped(): void
    {
        $diagram = (new ArchitectureDiagramBuilder())->component('Buyer')->component('_Buyer')->build();

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('ids "Buyer" and "_Buyer" are both written "_Buyer"');

        (new ArchitectureDiagramSerializer())->serialize($diagram);
    }

    public function testTheAtelierDialectRejectsAStatementItDoesNotKnow(): void
    {
        try {
            (new ArchitectureDiagramParser())->parse("architecture\n    component App [App]\n    port App\n");
            $this->fail('Expected a ParseException.');
        } catch (ParseException $exception) {
            $this->assertSame(3, $exception->getLineNumber());
            $this->assertSame('parser.unsupported_syntax', $exception->getDiagnostic()->code);
        }
    }

    public function testIdsMermaidReadsAsKeywordsKeepTheirNameThroughARoundTrip(): void
    {
        $diagram = (new ArchitectureDiagramBuilder())
            ->group('row', 'Row')
            ->node(ArchitectureNodeKind::Container, 'column', 'Column', 'row')
            ->node(ArchitectureNodeKind::Container, 'Backend', 'Backend')
            ->relationship('column', 'Backend')
            ->build();

        $mermaid = (new ArchitectureDiagramSerializer())->serialize($diagram);
        $this->assertStringContainsString('service _column(server)[Column] in _row', $mermaid);
        $this->assertStringContainsString('_column:R --> L:_Backend', $mermaid);

        $back = (new ArchitectureDiagramParser())->parse($mermaid);
        $this->assertSame(['row'], array_map(static fn (ArchitectureGroup $group): string => $group->id, $back->groups));
        $this->assertSame([['Backend', null], ['column', 'row']], array_map(static fn (ArchitectureNode $node): array => [$node->id, $node->groupId], $back->nodes));
        $this->assertSame(['column', 'Backend'], [$back->relationships[0]->from, $back->relationships[0]->to]);
        $this->assertSame('_plain', (new ArchitectureDiagramParser())->parse("architecture-beta\n    service _plain(server)[P]\n")->nodes[0]->id);
    }

    public function testAQuotedLabelKeepsItsQuotesAndBrackets(): void
    {
        $diagram = (new ArchitectureDiagramBuilder())
            ->node(ArchitectureNodeKind::Container, 'pipe', '6" pipe [main]')
            ->node(ArchitectureNodeKind::Container, 'b', 'B')
            ->relationship('pipe', 'b', 'say "hi"')
            ->build();

        $mermaid = (new ArchitectureDiagramSerializer())->serialize($diagram);
        $this->assertStringContainsString('service pipe(server)["6\" pipe [main]"]', $mermaid);
        $back = (new ArchitectureDiagramParser())->parse($mermaid);
        $this->assertSame('6" pipe [main]', $back->nodes[0]->label->text);
        $this->assertSame('say "hi"', $back->relationships[0]->label?->text);
    }

    public function testOnlyMatchingQuotesAreTakenOffALabel(): void
    {
        $diagram = (new ArchitectureDiagramParser())->parse("architecture-beta\n    service a(server)['Tis the season]\n    service b(server)['it\\'s']\n");

        $this->assertSame(["'Tis the season", "it's"], array_map(static fn (ArchitectureNode $node): string => $node->label->text, $diagram->nodes));
    }

    public function testKeepsTheSidesAndArrowheadsOfAnEdge(): void
    {
        $source = <<<'MERMAID'
            architecture-beta
                service a(server)[A]
                service b(server)[B]
                service c(server)[C]
                a:B -- T:b
                b:R <-- L:c
                c:T <-[syncs]-> R:a

            MERMAID;
        $diagram = (new ArchitectureDiagramParser())->parse($source);

        $this->assertSame(
            [['a', 'b', ArchitectureSide::Bottom, ArchitectureSide::Top, false, false], ['b', 'c', ArchitectureSide::Right, ArchitectureSide::Left, true, false], ['c', 'a', ArchitectureSide::Top, ArchitectureSide::Right, true, true]],
            array_map(static fn (ArchitectureRelationship $edge): array => [$edge->from, $edge->to, $edge->fromSide, $edge->toSide, $edge->arrowAtFrom, $edge->arrowAtTo], $diagram->relationships),
        );
        $mermaid = (new ArchitectureDiagramSerializer())->serialize($diagram);
        $this->assertStringContainsString("    a:B -- T:b\n    b:R <-- L:c\n    c:T <-[syncs]-> R:a\n", $mermaid);
        $this->assertEquals($diagram, (new ArchitectureDiagramParser())->parse($mermaid));
        $this->assertTrue(ArchitectureSide::Left->isHorizontal());
        $this->assertFalse(ArchitectureSide::Top->isHorizontal());
        $this->assertSame([[-1, 0], [1, 0], [0, -1], [0, 1]], array_map(static fn (ArchitectureSide $side): array => $side->direction(), ArchitectureSide::cases()));
    }
}
