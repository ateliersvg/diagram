<?php

declare(strict_types=1);

namespace Atelier\Diagram\Tests\Flow;

use Atelier\Diagram\Exception\InvalidArgumentException;
use Atelier\Diagram\Flow\Flowchart;
use Atelier\Diagram\Flow\FlowchartBuilder;
use Atelier\Diagram\Flow\FlowEdge;
use Atelier\Diagram\Flow\FlowNode;
use Atelier\Diagram\Flow\FlowSubgraph;
use Atelier\Diagram\Model\Direction;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Flowchart::class)]
#[CoversClass(FlowchartBuilder::class)]
#[CoversClass(FlowSubgraph::class)]
final class FlowchartBuilderTest extends TestCase
{
    public function testBuildsNodesAndEdges(): void
    {
        $flowchart = (new FlowchartBuilder())
            ->direction(Direction::LeftToRight)
            ->title('My Flow')
            ->node('A', 'Start')
            ->edge('A', 'B', 'go')
            ->node('B', 'Done')
            ->subgraph('inner', 'Inner', ['B'], 'checkout', 1)
            ->subgraph('checkout', 'Checkout', ['A', 'B'])
            ->build();

        $this->assertSame('My Flow', $flowchart->title?->text);
        $this->assertSame(Direction::LeftToRight, $flowchart->direction);
        $this->assertSame(['A', 'B'], array_map(static fn ($node): string => $node->id, $flowchart->nodes));
        $this->assertSame('Done', $flowchart->nodes[1]->label);
        $this->assertSame('go', $flowchart->edges[0]->label?->text);
        $this->assertSame('Inner', $flowchart->subgraphs[0]->label);
        $this->assertSame('checkout', $flowchart->subgraphs[0]->parentId);
        $this->assertSame('Checkout', $flowchart->subgraphs[1]->label);
        $this->assertSame(['A', 'B'], $flowchart->subgraphs[1]->nodeIds);
    }

    public function testSubgraphAcceptsTheOriginalNamedArgument(): void
    {
        $flowchart = (new FlowchartBuilder())
            ->node('A')
            ->node('B')
            ->subgraph('inner', 'Inner', nodeIds: ['B'], parentId: 'outer', depth: 1)
            ->subgraph('outer', 'Outer', nodes: ['A', 'B'])
            ->build();

        $this->assertSame(['B'], $flowchart->subgraphs[0]->nodeIds);
        $this->assertSame('outer', $flowchart->subgraphs[0]->parentId);
        $this->assertSame(1, $flowchart->subgraphs[0]->depth);
        $this->assertSame(['A', 'B'], $flowchart->subgraphs[1]->nodeIds);
    }

    public function testSubgraphRejectsBothArgumentNames(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('either nodes or nodeIds');

        (new FlowchartBuilder())->subgraph('group', 'Group', nodes: ['A'], nodeIds: ['B']);
    }

    public function testSubgraphRequiresNodes(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Pass nodes or nodeIds');

        (new FlowchartBuilder())->subgraph('group', 'Group');
    }

    public function testBuilderRejectsEmptyFlowchart(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('at least one node');

        (new FlowchartBuilder())->build();
    }

    public function testRejectsEmptyNodes(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('at least one node');

        new Flowchart(Direction::TopToBottom, [], []);
    }

    public function testRejectsDuplicateNodeId(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Duplicate flow node id "A"');

        new Flowchart(Direction::TopToBottom, [new FlowNode('A', 'A'), new FlowNode('A', 'B')], []);
    }

    public function testRejectsEdgeWithUnknownFrom(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Flow edge references unknown node "B"');

        new Flowchart(Direction::TopToBottom, [new FlowNode('A', 'A')], [new FlowEdge('B', 'A')]);
    }

    public function testRejectsEdgeWithUnknownTo(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Flow edge references unknown node "B"');

        new Flowchart(Direction::TopToBottom, [new FlowNode('A', 'A')], [new FlowEdge('A', 'B')]);
    }

    public function testRejectsDuplicateSubgraphId(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Duplicate flow subgraph id "g"');

        new Flowchart(
            Direction::TopToBottom,
            [new FlowNode('A', 'A')],
            [],
            null,
            [new FlowSubgraph('g', 'G1', ['A']), new FlowSubgraph('g', 'G2', ['A'])],
        );
    }

    public function testRejectsSubgraphWithUnknownNode(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('references unknown node "Z"');

        new Flowchart(
            Direction::TopToBottom,
            [new FlowNode('A', 'A')],
            [],
            null,
            [new FlowSubgraph('g', 'G', ['Z'])],
        );
    }

    public function testRejectsSubgraphWithUnknownParent(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('references unknown parent subgraph "nope"');

        new Flowchart(
            Direction::TopToBottom,
            [new FlowNode('A', 'A')],
            [],
            null,
            [new FlowSubgraph('g', 'G', ['A'], 'nope')],
        );
    }

    public function testSubgraphRejectsEmptyId(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('subgraph id must be non-empty');

        new FlowSubgraph('   ', 'G', ['A']);
    }

    public function testSubgraphRejectsEmptyLabel(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('subgraph label must be non-empty');

        new FlowSubgraph('g', '   ', ['A']);
    }

    public function testSubgraphRejectsEmptyNodeIds(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('at least one node');

        new FlowSubgraph('g', 'G', []);
    }

    public function testSubgraphRejectsNegativeDepth(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('depth must not be negative');

        new FlowSubgraph('g', 'G', ['A'], null, -1);
    }

    public function testAnEdgeMayEndAtASubgraph(): void
    {
        $flowchart = new Flowchart(Direction::TopToBottom, [new FlowNode('A', 'A'), new FlowNode('B', 'B')], [new FlowEdge('A', 'S'), new FlowEdge('S', 'B')], subgraphs: [new FlowSubgraph('S', 'Group', ['B'])]);

        $this->assertSame(['S', 'B'], [$flowchart->edges[0]->to, $flowchart->edges[1]->to]);
    }

    public function testAnIdNamedBeforeItsSubgraphIsDeclaredIsNoNode(): void
    {
        $flowchart = (new FlowchartBuilder())
            ->edge('c', 'one')
            ->subgraph('outer', 'Outer', static function (FlowchartBuilder $builder): void {
                $builder->edge('x', 'one');
                $builder->subgraph('one', 'One', static fn (FlowchartBuilder $builder) => $builder->node('a'));
            })
            ->node('kept')
            ->subgraph('kept', 'Kept', ['kept'])
            ->build();

        $this->assertSame(['c', 'x', 'a', 'kept'], array_map(static fn (FlowNode $node): string => $node->id, $flowchart->nodes));
        $this->assertSame(['c', 'one'], [$flowchart->edges[0]->from, $flowchart->edges[0]->to]);
        $outer = array_values(array_filter($flowchart->subgraphs, static fn (FlowSubgraph $subgraph): bool => 'outer' === $subgraph->id))[0];
        $this->assertSame(['x', 'a'], $outer->nodeIds);
    }

    public function testASubgraphListingALaterSubgraphHoldsIt(): void
    {
        $flowchart = (new FlowchartBuilder())
            ->subgraph('outer', 'Outer', static fn (FlowchartBuilder $builder) => $builder->style('one', 'fill:#fff'))
            ->subgraph('one', 'One', static fn (FlowchartBuilder $builder) => $builder->node('a'))
            ->build();

        $this->assertSame([['outer', null, 0, ['a']], ['one', 'outer', 1, ['a']]], array_map(static fn (FlowSubgraph $subgraph): array => [$subgraph->id, $subgraph->parentId, $subgraph->depth, $subgraph->nodeIds], $flowchart->subgraphs));
    }

    public function testSubgraphsThatOnlyListEachOtherAreBoxes(): void
    {
        $flowchart = (new FlowchartBuilder())
            ->node('a')
            ->subgraph('one', 'One', ['two'])
            ->subgraph('two', 'Two', ['one'])
            ->build();

        $this->assertSame([['a', 'a'], ['one', 'One'], ['two', 'Two']], array_map(static fn (FlowNode $node): array => [$node->id, $node->label], $flowchart->nodes));
        $this->assertSame([], $flowchart->subgraphs);
    }
}
