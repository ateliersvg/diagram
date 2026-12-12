<?php

declare(strict_types=1);

namespace Atelier\Diagram\Tests\Parser;

use Atelier\Diagram\Architecture\ArchitectureDiagram;
use Atelier\Diagram\Architecture\ArchitectureNode;
use Atelier\Diagram\Architecture\ArchitectureNodeKind;
use Atelier\Diagram\Exception\InvalidArgumentException;
use Atelier\Diagram\Exception\ParseException;
use Atelier\Diagram\Kanban\KanbanCard;
use Atelier\Diagram\Kanban\KanbanDiagramBuilder;
use Atelier\Diagram\Layout\Kanban\KanbanLayoutEngine;
use Atelier\Diagram\Layout\Mindmap\MindmapLayoutEngine;
use Atelier\Diagram\Layout\Timeline\TimelineLayoutEngine;
use Atelier\Diagram\Parser\ArchitectureDiagramParser;
use Atelier\Diagram\Parser\KanbanDiagramParser;
use Atelier\Diagram\Parser\MermaidParser;
use Atelier\Diagram\Parser\MindmapDiagramParser;
use Atelier\Diagram\Parser\TimelineDiagramParser;
use Atelier\Diagram\Renderer\Markdown\ArchitectureDiagramSerializer;
use Atelier\Diagram\Renderer\Markdown\KanbanDiagramSerializer;
use Atelier\Diagram\Renderer\Markdown\TimelineDiagramSerializer;
use Atelier\Diagram\Scene\CircleNode;
use Atelier\Diagram\Scene\PathNode;
use Atelier\Diagram\Scene\RectNode;
use Atelier\Diagram\Scene\TextNode;
use Atelier\Diagram\Theme\Theme;
use Atelier\Diagram\Timeline\TimelineDiagram;
use Atelier\Diagram\Timeline\TimelineDiagramBuilder;
use Atelier\Diagram\Timeline\TimelineEvent;
use Atelier\Diagram\Timeline\TimelineSection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Sources taken from the Mermaid documentation must parse, and what the
 * serializers write for these types must be Mermaid's own spelling.
 */
#[CoversClass(TimelineDiagramParser::class)]
#[CoversClass(TimelineDiagramSerializer::class)]
#[CoversClass(TimelineDiagramBuilder::class)]
#[CoversClass(TimelineSection::class)]
#[CoversClass(TimelineLayoutEngine::class)]
#[CoversClass(KanbanDiagramParser::class)]
#[CoversClass(KanbanDiagramSerializer::class)]
#[CoversClass(KanbanDiagramBuilder::class)]
#[CoversClass(KanbanCard::class)]
#[CoversClass(KanbanLayoutEngine::class)]
#[CoversClass(ArchitectureDiagramParser::class)]
#[CoversClass(ArchitectureDiagramSerializer::class)]
#[CoversClass(MindmapLayoutEngine::class)]
final class MermaidFidelityTest extends TestCase
{
    public function testTimelineReadsTheTimePeriodFirst(): void
    {
        $diagram = (new TimelineDiagramParser())->parse(<<<'MERMAID'
            timeline
                title History of Social Media Platform
                2002 : LinkedIn
                2004 : Facebook
                     : Google
                2005 : YouTube
            MERMAID);

        $this->assertSame(
            [['LinkedIn', '2002'], ['Facebook', '2004'], ['Google', '2004'], ['YouTube', '2005']],
            array_map(static fn (TimelineEvent $event): array => [$event->label, $event->date], $diagram->sections[0]->events),
        );
        $this->assertSame(
            "timeline\n    title History of Social Media Platform\n    2002 : LinkedIn\n    2004 : Facebook : Google\n    2005 : YouTube\n",
            (new TimelineDiagramSerializer())->serialize($diagram),
        );
    }

    public function testTimelineSectionsKeepTheirEventsAndResetTheTimePeriod(): void
    {
        $source = "timeline\n    section Stone Age\n        7600 BC : Jericho\n    section Bronze Age\n        3300 BC : Writing : Wheel\n";
        $diagram = (new TimelineDiagramParser())->parse($source);

        $this->assertSame(['Stone Age', 'Bronze Age'], array_map(static fn (TimelineSection $section): string => $section->title, $diagram->sections));
        $this->assertSame($source, (new TimelineDiagramSerializer())->serialize($diagram));

        $this->expectException(ParseException::class);
        (new TimelineDiagramParser())->parse("timeline\n    2002 : LinkedIn\n    section Later\n        : Orphan\n");
    }

    public function testTimelineSerializerRejectsWhatMermaidCannotRead(): void
    {
        $serializer = new TimelineDiagramSerializer();

        foreach ([
            new TimelineDiagram([new TimelineSection('A', [new TimelineEvent('Launch: v2', '2026')])]),
            new TimelineDiagram([new TimelineSection('A', [new TimelineEvent('x', '2026')]), new TimelineSection('', [new TimelineEvent('y', '2027')])]),
            new TimelineDiagram([new TimelineSection('A', [new TimelineEvent('Standup', '10:30')])]),
            new TimelineDiagram([new TimelineSection('A', [new TimelineEvent('Standup', 'Sprint #4')])]),
        ] as $diagram) {
            try {
                $serializer->serialize($diagram);
                $this->fail('Expected an InvalidArgumentException.');
            } catch (InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function testATimelineEventHoldsAColonNoSpaceFollows(): void
    {
        $mermaid = "timeline\n    Morning : Standup at 10:30 : Review\n";
        $diagram = (new TimelineDiagramParser())->parse($mermaid);

        $this->assertSame(['Standup at 10:30', 'Review'], array_map(static fn (TimelineEvent $event): string => $event->label, $diagram->sections[0]->events));
        $this->assertSame($mermaid, (new TimelineDiagramSerializer())->serialize($diagram));
    }

    public function testATimePeriodHoldingAColonIsRejectedAsMermaidRejectsIt(): void
    {
        $this->expectException(ParseException::class);

        (new TimelineDiagramParser())->parse("timeline\n    10:30 : Standup\n");
    }

    public function testAnUnnamedTimelineHasNoGutterLabel(): void
    {
        $scene = (new TimelineLayoutEngine())->layout((new TimelineDiagramBuilder())->event('LinkedIn', '2002')->build(), Theme::default());

        $texts = array_map(static fn (TextNode $node): string => $node->text, array_values(array_filter($scene->nodes, static fn ($node): bool => $node instanceof TextNode)));
        $this->assertSame(['2002', 'LinkedIn'], $texts);
    }

    public function testKanbanReadsTheMermaidDocumentationExample(): void
    {
        $diagram = (new MermaidParser())->parse(<<<'MERMAID'
            ---
            title: Delivery board
            ---
            kanban
              Todo
                [Create Documentation]
                docs[Create Blog about the new diagram]
              id7[In progress]
                id6[Create renderer so that it works in all cases]
              id11[Done]
                id5[define getData]
                id3[Update Database Function]@{ ticket: MC-2037, assigned: 'knsv', priority: 'High' }
            MERMAID);

        $this->assertSame('Delivery board', $diagram->title?->text);
        $this->assertSame(['Todo', 'id7', 'id11'], array_map(static fn ($column): string => $column->id, $diagram->columns));
        $this->assertSame(['card1', 'docs'], array_map(static fn (KanbanCard $card): string => $card->id, $diagram->columns[0]->cards));

        $this->assertSame(<<<'MERMAID'
            ---
            title: Delivery board
            ---
            kanban
                Todo[Todo]
                    card1[Create Documentation]
                    docs[Create Blog about the new diagram]
                id7[In progress]
                    id6[Create renderer so that it works in all cases]
                id11[Done]
                    id5[define getData]
                    id3[Update Database Function]@{ ticket: 'MC-2037', assigned: 'knsv', priority: 'High' }

            MERMAID, (new KanbanDiagramSerializer())->serialize($diagram));
    }

    public function testKanbanStillReadsItsFormerSpelling(): void
    {
        $diagram = (new KanbanDiagramParser())->parse("kanban\n    title Delivery\n    todo [Todo]\n        REQ-1 [Write parser]\n");

        $this->assertSame('Delivery', $diagram->title?->text);
        $this->assertSame('REQ-1', $diagram->columns[0]->cards[0]->id);
    }

    public function testKanbanCardMetadataValidation(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Kanban card ticket must be non-empty when provided.');

        new KanbanCard('id', 'Label', ' ');
    }

    public function testAKanbanCardShowsItsTicketAndDetails(): void
    {
        $scene = (new KanbanLayoutEngine())->layout(
            (new KanbanDiagramBuilder())->column('todo', 'Todo')->card('todo', 'id3', 'Update', 'MC-2037', 'knsv', 'High')->card('todo', 'id4', 'Plain')->build(),
            Theme::default(),
        );

        $texts = array_map(static fn (TextNode $node): string => $node->text, array_values(array_filter($scene->nodes, static fn ($node): bool => $node instanceof TextNode)));
        $this->assertContains('MC-2037', $texts);
        $this->assertContains('knsv · High', $texts);
        $this->assertNotContains('id3', $texts);
        $this->assertNotContains('id4', $texts);
    }

    public function testKanbanDetailsTooLongToSitBesideTheTicketTakeARowOfTheirOwn(): void
    {
        $scene = (new KanbanLayoutEngine())->layout(
            (new KanbanDiagramBuilder())->column('todo', 'Todo')->card('todo', 'id3', 'Update', 'MC-2037-backend', 'alexandra.martin', 'Very High')->build(),
            Theme::default(),
        );

        $texts = [];
        foreach ($scene->nodes as $node) {
            if ($node instanceof TextNode) {
                $texts[$node->text] = $node;
            }
        }
        $this->assertGreaterThan($texts['MC-2037-backend']->y, $texts['alexandra.martin · Very High']->y);
        $this->assertGreaterThan($texts['alexandra.martin · Very High']->y, $texts['Update']->y);
    }

    public function testArchitectureBetaReadsTheMermaidDocumentationExample(): void
    {
        $diagram = (new MermaidParser())->parse(<<<'MERMAID'
            architecture-beta
                group api(cloud)[API]

                service db(database)[Database] in api
                service disk1(disk)[Storage] in api
                service disk2(disk)[Storage] in api
                service server(server)[Server] in api
                service gateway(internet)[Gateway]

                db:L -- R:server
                disk1:T -[reads]-> B:server
                disk2:T <-- B:db
                gateway{group}:R --> L:server
            MERMAID);

        $this->assertInstanceOf(ArchitectureDiagram::class, $diagram);
        $this->assertSame(
            [['db', ArchitectureNodeKind::Database, 'api'], ['disk1', ArchitectureNodeKind::Database, 'api'], ['disk2', ArchitectureNodeKind::Database, 'api'], ['server', ArchitectureNodeKind::Container, 'api'], ['gateway', ArchitectureNodeKind::External, null]],
            array_map(static fn (ArchitectureNode $node): array => [$node->id, $node->kind, $node->groupId], $diagram->nodes),
        );
        $this->assertSame(
            [
                ['db', 'server', null, 'L', 'R', false, false],
                ['disk1', 'server', 'reads', 'T', 'B', false, true],
                ['disk2', 'db', null, 'T', 'B', true, false],
                ['gateway', 'server', null, 'R', 'L', false, true],
            ],
            array_map(static fn ($relationship): array => [$relationship->from, $relationship->to, $relationship->label?->text, $relationship->fromSide?->value, $relationship->toSide?->value, $relationship->arrowAtFrom, $relationship->arrowAtTo], $diagram->relationships),
        );
    }

    public function testTheBareArchitectureHeaderReadsMermaidSyntaxOnceAServiceAppears(): void
    {
        $diagram = (new ArchitectureDiagramParser())->parse("architecture\n    service db(database)[Database]\n    service api(server)[API]\n    api:R --> L:db\n");

        $this->assertSame(['db', 'api'], array_map(static fn (ArchitectureNode $node): string => $node->id, $diagram->nodes));
        $this->assertSame(['api', 'db'], [$diagram->relationships[0]->from, $diagram->relationships[0]->to]);
    }

    public function testArchitectureBetaRejectsNestedGroupsAndJunctions(): void
    {
        foreach ([
            "architecture-beta\n    group a(cloud)[A]\n    group b(cloud)[B] in a\n" => 'parser.nested_block',
            "architecture-beta\n    service a(server)[A]\n    junction j\n" => 'parser.unsupported_syntax',
        ] as $source => $code) {
            try {
                (new ArchitectureDiagramParser())->parse($source);
                $this->fail('Expected a ParseException.');
            } catch (ParseException $exception) {
                $this->assertSame($code, $exception->getDiagnostic()->code);
                $this->assertSame(3, $exception->getLineNumber());
            }
        }
    }

    public function testUngroupedArchitectureNodesAreWrittenBeforeTheGroups(): void
    {
        $serializer = new ArchitectureDiagramSerializer();
        $parser = new ArchitectureDiagramParser();
        $diagram = $parser->parse("architecture-beta\n    group api(cloud)[API]\n    service db(database)[Database] in api\n    service gateway(internet)[Gateway]\n    gateway:R --> L:db\n");
        $mermaid = $serializer->serialize($diagram);

        $this->assertSame("architecture-beta\n    service gateway(internet)[Gateway]\n    group api[API]\n    service db(database)[Database] in api\n    gateway:R --> L:db\n", $mermaid);
        $this->assertNull($parser->parse($mermaid)->nodes[0]->groupId);
        $this->assertSame($mermaid, $serializer->serialize($parser->parse($mermaid)));
    }

    #[DataProvider('unreadableKanbanMetadata')]
    public function testKanbanMetadataItCannotReadIsRejected(string $source, string $message): void
    {
        try {
            (new KanbanDiagramParser())->parse($source);
            $this->fail('Expected a ParseException.');
        } catch (ParseException $exception) {
            $this->assertSame('parser.unsupported_syntax', $exception->getDiagnostic()->code);
            $this->assertStringStartsWith($message, $exception->getMessage());
        }
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function unreadableKanbanMetadata(): iterable
    {
        yield 'metadata on a column' => ["kanban\n  todo[Todo]@{ ticket: X }\n", 'Kanban column takes no metadata'];
        yield 'unterminated quote' => ["kanban\n  todo[Todo]\n    c1[Card]@{ ticket: 'A, priority }\n", 'Unsupported kanban card metadata'];
        yield 'key without a value' => ["kanban\n  todo[Todo]\n    c1[Card]@{ ticket }\n", 'Unsupported kanban card metadata'];
    }

    public function testMindmapCirclesAndHexagonsAreSizedForTheirOutline(): void
    {
        $theme = Theme::default();
        $width = static function (string $node) use ($theme): float {
            $scene = (new MindmapLayoutEngine())->layout((new MindmapDiagramParser())->parse("mindmap\n  Root\n    ".$node."\n"), $theme);
            $shapes = array_values(array_filter($scene->nodes, static fn ($candidate): bool => $candidate instanceof RectNode || $candidate instanceof CircleNode || $candidate instanceof PathNode));

            $last = end($shapes);
            if ($last instanceof CircleNode) {
                return 2.0 * $last->r;
            }
            if ($last instanceof RectNode) {
                return $last->width;
            }
            preg_match_all('/-?\d+(?:\.\d+)?/', $last instanceof PathNode ? $last->data : '', $numbers);
            $xs = array_map('floatval', array_values(array_filter($numbers[0], static fn (int $index): bool => 0 === $index % 2, \ARRAY_FILTER_USE_KEY)));

            return max($xs) - min($xs);
        };

        $label = 'An idea with a long label';
        $this->assertGreaterThan($width('s['.$label.']'), $width('h{{'.$label.'}}'));
        // A circle grows with its label, where a short one keeps the node height.
        $this->assertGreaterThan($width('c((x))'), $width('c(('.$label.'))'));
    }
}
