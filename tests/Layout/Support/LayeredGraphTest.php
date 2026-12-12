<?php

declare(strict_types=1);

namespace Atelier\Diagram\Tests\Layout\Support;

use Atelier\Diagram\Layout\Support\LayeredGraph;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(LayeredGraph::class)]
final class LayeredGraphTest extends TestCase
{
    public function testRanksAChainByLongestPath(): void
    {
        // 0 -> 1 -> 2, plus the shortcut 0 -> 2: vertex 2 stays below vertex 1.
        $graph = LayeredGraph::of(3, [[0, 1], [1, 2], [0, 2]]);

        $this->assertSame([0, 1, 2], $graph->rank);
        $this->assertSame([[0], [1], [2]], $graph->layers);
        $this->assertSame([], $graph->backEdges);
    }

    public function testMarksTheEdgeThatClosesACycle(): void
    {
        $graph = LayeredGraph::of(3, [[0, 1], [1, 2], [2, 0]]);

        $this->assertSame([2 => true], $graph->backEdges);
        $this->assertSame([0, 1, 2], $graph->rank);
    }

    public function testVerticesWithoutEdgesShareTheFirstRankInDeclarationOrder(): void
    {
        $graph = LayeredGraph::of(3, []);

        $this->assertSame([[0, 1, 2]], $graph->layers);
    }

    public function testOrdersALayerToUntangleItsEdges(): void
    {
        // Parents 0 and 1; children declared in the crossing order: 2 under 1, 3 under 0.
        $graph = LayeredGraph::of(4, [[1, 2], [0, 3]]);

        $this->assertSame([[0, 1], [3, 2]], $graph->layers);
    }

    public function testReversedFlipsTheRankOrderAndKeepsEachLayer(): void
    {
        $graph = LayeredGraph::of(4, [[0, 1], [0, 2], [1, 3]])->reversed();

        $this->assertSame([[3], [1, 2], [0]], $graph->layers);
        $this->assertSame([2, 1, 1, 0], $graph->rank);
    }

    public function testEmptyGraph(): void
    {
        $graph = LayeredGraph::of(0, []);

        $this->assertSame([], $graph->layers);
        $this->assertSame([], $graph->reversed()->layers);
    }

    public function testIgnoresExtraEdgePayload(): void
    {
        $graph = LayeredGraph::of(2, [[0, 1, 'label']]);

        $this->assertSame([0, 1], $graph->rank);
    }

    public function testASourceSitsJustAboveItsNearestSuccessor(): void
    {
        // 0 -> 1 -> 2 -> 3 and 4 -> 3, 4 -> 2: 4 joins at rank 1, not 0.
        $graph = LayeredGraph::of(5, [[0, 1], [1, 2], [2, 3], [4, 3], [4, 2]]);

        $this->assertSame([0, 1, 2, 3, 1], $graph->rank);
    }
}
