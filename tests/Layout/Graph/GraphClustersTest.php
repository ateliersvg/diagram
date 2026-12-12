<?php

declare(strict_types=1);

namespace Atelier\Diagram\Tests\Layout\Graph;

use Atelier\Diagram\Diagram;
use Atelier\Diagram\Flow\FlowchartBuilder;
use Atelier\Diagram\Layout\Flow\FlowchartLayoutEngine;
use Atelier\Diagram\Layout\Graph\GraphClusters;
use Atelier\Diagram\Parser\FlowchartParser;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(GraphClusters::class)]
final class GraphClustersTest extends TestCase
{
    public function testNestingComesFromTheParentIdsWhateverTheDepthSays(): void
    {
        $clusters = FlowchartLayoutEngine::clusters(self::xyz()->subgraph('a', 'A', ['x', 'y', 'z'])->subgraph('b', 'B', ['y', 'z'], parentId: 'a')->build());

        $this->assertSame(['a' => 0, 'b' => 1], $clusters->depths);
        $this->assertSame(['x' => ['a'], 'y' => ['a', 'b'], 'z' => ['a', 'b']], $clusters->paths);
        $this->assertSame(['' => ['a'], 'a' => ['b'], 'b' => []], $clusters->children);
        $this->assertSame(['b', 'a'], $clusters->deepestFirst());
    }

    public function testAChildListedBeforeItsParentStillNestsInIt(): void
    {
        $clusters = FlowchartLayoutEngine::clusters(self::xyz()->subgraph('b', 'B', ['y'], parentId: 'a')->subgraph('a', 'A', ['x', 'y', 'z'])->build());

        $this->assertSame(['x' => ['a'], 'y' => ['a', 'b'], 'z' => ['a']], $clusters->paths);
        $this->assertSame(['x', 'y', 'z'], $clusters->members['a']);
    }

    public function testAParentHoldsWhatItsChildrenHoldEvenWhenItDoesNotListIt(): void
    {
        $clusters = FlowchartLayoutEngine::clusters(self::xyz()->subgraph('a', 'A', ['x'])->subgraph('b', 'B', ['z'], parentId: 'a', depth: 1)->build());

        $this->assertSame(['x', 'z'], $clusters->members['a']);
        $this->assertSame(['a', 'b'], $clusters->paths['z']);
    }

    public function testANodeListedInTwoSubgraphsGoesToTheFirstToCloseAsInMermaid(): void
    {
        $clusters = FlowchartLayoutEngine::clusters((new FlowchartParser())->parse("flowchart TD\n  subgraph a\n    x --> y\n  end\n  subgraph b\n    y --> z\n  end\n"));

        $this->assertSame(['x', 'y'], $clusters->members['a']);
        $this->assertSame(['z'], $clusters->members['b']);
        $this->assertSame(['a'], $clusters->paths['y']);
    }

    public function testASubgraphLeftWithNoNodeIsDropped(): void
    {
        $clusters = FlowchartLayoutEngine::clusters(self::xyz()->subgraph('a', 'A', ['x', 'y'])->subgraph('c', 'C', ['y'])->build());

        $this->assertSame(['a'], array_keys($clusters->members));
        $this->assertSame(['a' => 'A'], $clusters->labels);
        $this->assertSame(['' => ['a'], 'a' => []], $clusters->children);
    }

    public function testAParentIdClosingALoopLeavesTheSubgraphAtTheTop(): void
    {
        $clusters = FlowchartLayoutEngine::clusters(self::xyz()
            ->subgraph('a', 'A', ['x'], parentId: 'a')
            ->subgraph('b', 'B', ['y'], parentId: 'c')
            ->subgraph('c', 'C', ['z'], parentId: 'b')
            ->build());

        $this->assertSame(['a' => 0, 'b' => 0, 'c' => 1], $clusters->depths);
        $this->assertSame(['' => ['a', 'b'], 'a' => [], 'b' => ['c'], 'c' => []], $clusters->children);
    }

    public function testASubgraphWhoseParentsLeadIntoALoopKeepsItsParent(): void
    {
        $clusters = FlowchartLayoutEngine::clusters(self::xyz()
            ->subgraph('d', 'D', ['x'], parentId: 'b')
            ->subgraph('b', 'B', ['y'], parentId: 'c')
            ->subgraph('c', 'C', ['z'], parentId: 'b')
            ->build());

        $this->assertSame(['b', 'd'], $clusters->paths['x']);
        $this->assertSame(['' => ['b'], 'd' => [], 'b' => ['d', 'c'], 'c' => []], $clusters->children);
    }

    public function testNumericSubgraphIdsStayStrings(): void
    {
        $clusters = FlowchartLayoutEngine::clusters(self::xyz()->subgraph('1', 'One', ['x', 'y'])->subgraph('2', 'Two', ['y'], parentId: '1')->build());

        $this->assertSame(['2', '1'], $clusters->deepestFirst());
        $this->assertSame(['1', '2'], $clusters->paths['y']);
        $this->assertStringContainsString('>Two</text>', self::xyz()->subgraph('1', 'One', ['x', 'y'])->subgraph('2', 'Two', ['y'], parentId: '1')->diagram()->toSvg());
    }

    public function testBuilderSubgraphsRenderWithoutWarnings(): void
    {
        $svg = self::xyz()->subgraph('a', 'A', ['x', 'y', 'z'])->subgraph('b', 'B', ['y', 'z'], parentId: 'a')->diagram()->toSvg();

        $this->assertStringContainsString('>A</text>', $svg);
        $this->assertStringContainsString('>B</text>', $svg);
    }

    public function testSeparationSettlesEachContainerOnce(): void
    {
        // Two clusters drawn on top of each other move apart in one pass.
        $clusters = FlowchartLayoutEngine::clusters(self::xyz()->subgraph('a', 'A', ['x'])->subgraph('b', 'B', ['y'])->build());
        $centres = $clusters->separated([['x', 'y', 'z']], ['x' => 0.0, 'y' => 0.0, 'z' => 0.0], ['x' => 10.0, 'y' => 10.0, 'z' => 10.0], ['a' => [1.0, 1.0], 'b' => [1.0, 1.0]], 2.0);

        $this->assertSame(['x' => 0.0, 'y' => 14.0, 'z' => 27.0], $centres);
    }

    public function testOrderingMovesClustersWhereTheirEdgesLeadAndKeepsTheRest(): void
    {
        $clusters = GraphClusters::of(['x', 'y', 'p', 'q', 'r'], [
            ['id' => 'P', 'label' => 'P', 'parent' => null, 'nodes' => ['p']],
            ['id' => 'Q', 'label' => 'Q', 'parent' => null, 'nodes' => ['q']],
            ['id' => 'R', 'label' => 'R', 'parent' => null, 'nodes' => ['r']],
        ]);

        // x --> q and y --> p cross; R, with no edge out, stays where it is.
        $this->assertSame([['x', 'y'], ['q', 'p', 'r']], $clusters->ordered([['x', 'y'], ['p', 'q', 'r']], [['x', 'q'], ['y', 'p']]));
        $this->assertSame([['x', 'y'], ['p', 'q', 'r']], $clusters->ordered([['x', 'y'], ['p', 'q', 'r']], [['x', 'p'], ['y', 'q']]));
    }

    public function testOrderingLeavesRanksWithoutClustersAlone(): void
    {
        $clusters = GraphClusters::of(['x', 'y', 'p', 'q'], []);

        $this->assertSame([['x', 'y'], ['p', 'q']], $clusters->ordered([['x', 'y'], ['p', 'q']], [['x', 'q'], ['y', 'p']]));
    }

    private static function xyz(): FlowchartBuilder
    {
        return Diagram::flowchart()->node('x', 'X')->node('y', 'Y')->node('z', 'Z')->edge('x', 'y')->edge('y', 'z');
    }
}
