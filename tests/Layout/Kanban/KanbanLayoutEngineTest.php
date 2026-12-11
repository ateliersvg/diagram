<?php

declare(strict_types=1);

namespace Atelier\Diagram\Tests\Layout\Kanban;

use Atelier\Diagram\Kanban\KanbanColumn;
use Atelier\Diagram\Kanban\KanbanDiagram;
use Atelier\Diagram\Kanban\KanbanDiagramBuilder;
use Atelier\Diagram\Layout\Kanban\KanbanLayoutEngine;
use Atelier\Diagram\Scene\RectNode;
use Atelier\Diagram\Scene\TextNode;
use Atelier\Diagram\Theme\Theme;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(KanbanLayoutEngine::class)]
final class KanbanLayoutEngineTest extends TestCase
{
    public function testLaysOutColumnsAndCards(): void
    {
        $diagram = (new KanbanDiagramBuilder())
            ->title('Delivery board')
            ->column('todo', 'Todo')
            ->card('todo', 'REQ-1', 'Write parser')
            ->column('done', 'Done')
            ->card('done', 'CORE-1', 'Scene renderer')
            ->build();

        $scene = (new KanbanLayoutEngine())->layout($diagram, Theme::default());

        $this->assertGreaterThan(0.0, $scene->width);
        $this->assertGreaterThan(0.0, $scene->height);
        $this->assertGreaterThanOrEqual(6, \count(array_filter($scene->nodes, static fn ($node): bool => $node instanceof RectNode)));
        $this->assertNotEmpty(array_filter($scene->nodes, static fn ($node): bool => $node instanceof TextNode && 'Delivery board' === $node->text));
        $this->assertNotEmpty(array_filter($scene->nodes, static fn ($node): bool => $node instanceof TextNode && 'REQ-1' === $node->text));
    }

    public function testColumnsSharingAnIdEachGetTheirOwnLane(): void
    {
        $diagram = new KanbanDiagram([
            new KanbanColumn('lane', 'Todo'),
            new KanbanColumn('lane', 'Done'),
        ]);

        $scene = (new KanbanLayoutEngine())->layout($diagram, Theme::default());

        $headers = [];
        foreach ($scene->nodes as $node) {
            if ($node instanceof TextNode && \in_array($node->text, ['Todo', 'Done'], true)) {
                $headers[$node->text] = $node->x;
            }
        }
        $this->assertCount(2, $headers);
        $this->assertGreaterThan($headers['Todo'], $headers['Done']);
    }

    public function testCardsHaveNoEdgeStrip(): void
    {
        $diagram = (new KanbanDiagramBuilder())
            ->column('todo', 'Todo')
            ->card('todo', 'REQ-1', 'Write parser')
            ->build();

        $scene = (new KanbanLayoutEngine())->layout($diagram, Theme::default());

        $strips = array_filter($scene->nodes, static fn ($node): bool => $node instanceof RectNode && 4.0 === $node->width);
        $this->assertEmpty($strips);
    }

    public function testWrapsLongCardLabels(): void
    {
        $diagram = (new KanbanDiagramBuilder())
            ->column('todo', 'Todo')
            ->card('todo', 'REQ-1', 'Write parser documentation and review generated SVG output carefully')
            ->build();

        $scene = (new KanbanLayoutEngine())->layout($diagram, Theme::default());
        $labelLines = array_filter(
            $scene->nodes,
            static fn ($node): bool => $node instanceof TextNode && str_contains($node->text, 'parser') || $node instanceof TextNode && str_contains($node->text, 'generated'),
        );

        $this->assertGreaterThanOrEqual(2, \count($labelLines));
    }

    public function testColumnsKeyedOtherwiseThanByPositionKeepTheirLanes(): void
    {
        $diagram = new KanbanDiagram([1 => new KanbanColumn('todo', 'Todo'), 2 => new KanbanColumn('done', 'Done')]);

        $headers = [];
        foreach ((new KanbanLayoutEngine())->layout($diagram, Theme::default())->nodes as $node) {
            if ($node instanceof TextNode && \in_array($node->text, ['Todo', 'Done'], true)) {
                $headers[$node->text] = $node->x;
            }
        }
        $this->assertCount(2, $headers);
        $this->assertGreaterThan($headers['Todo'], $headers['Done']);
    }
}
