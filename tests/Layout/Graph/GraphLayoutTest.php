<?php

declare(strict_types=1);

namespace Atelier\Diagram\Tests\Layout\Graph;

use Atelier\Diagram\Layout\Graph\Graph;
use Atelier\Diagram\Layout\Graph\GraphArrangement;
use Atelier\Diagram\Layout\Graph\GraphClusters;
use Atelier\Diagram\Layout\Graph\GraphLayout;
use Atelier\Diagram\Layout\Graph\GraphRouter;
use Atelier\Diagram\Model\Direction;
use Atelier\Layout\Geometry\Size;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(GraphLayout::class)]
#[CoversClass(GraphArrangement::class)]
#[CoversClass(GraphClusters::class)]
#[CoversClass(GraphRouter::class)]
final class GraphLayoutTest extends TestCase
{
    public function testPartsNoEdgeJoinsFillRowsOfAboutFourNodesInSourceOrder(): void
    {
        $sizes = [];
        foreach (['a', 'b', 'c', 'd', 'e', 'f', 'x', 'y'] as $id) {
            $sizes[$id] = new Size(100.0, 40.0);
        }
        // x -> y is one part, labelled; every other node is a part of its
        // own, f with a loop.
        $placed = (new GraphLayout())->arrange(new Graph($sizes, [['f', 'f'], ['x', 'y']], labels: [1 => new Size(30.0, 12.0)], nodeGap: 24.0, rankGap: 56.0), 8.0, 32.0, 32.0);
        $f = $placed->frames;

        foreach (['b', 'c', 'd'] as $id) {
            $this->assertSame($f['a']->y, $f[$id]->y, "{$id} shares the first row");
        }
        $this->assertLessThan($f['b']->x, $f['a']->x);
        $this->assertLessThan($f['c']->x, $f['b']->x);
        $this->assertLessThan($f['d']->x, $f['c']->x);
        $this->assertGreaterThan($f['a']->bottom(), $f['e']->y, 'e starts a second row');
        $this->assertSame($f['e']->y, $f['x']->y, 'a part is laid out whole, its top on the row');
        $this->assertGreaterThan($f['x']->bottom() + 12.0, $f['y']->y, 'the label keeps its room');
        $this->assertGreaterThan($f['f']->right(), $placed->connections[0]->points[1]->x, 'the loop of f stays with f');
        $this->assertLessThan(4.0 * 100.0 + 3.0 * 24.0 + 2.0 * 32.0 + 1.0, $placed->width);
        $this->assertSame([[$f['x']->x + 50.0, $f['x']->bottom()], [$f['y']->x + 50.0, $f['y']->y]], [[$placed->connections[1]->startPoint()->x, $placed->connections[1]->startPoint()->y], [$placed->connections[1]->endPoint()->x, $placed->connections[1]->endPoint()->y]]);
    }

    public function testAClusterKeepsItsNodesInOnePart(): void
    {
        $sizes = ['a' => new Size(100.0, 40.0), 'b' => new Size(100.0, 40.0), 'c' => new Size(100.0, 40.0)];
        $clusters = GraphClusters::of(['a', 'b', 'c'], [['id' => 'g', 'label' => 'G', 'parent' => null, 'nodes' => ['a', 'c']]]);
        $placed = (new GraphLayout())->arrange(new Graph($sizes, [], clusters: $clusters, titles: ['g' => new Size(20.0, 10.0)]), 8.0, 32.0, 32.0);

        $g = $placed->clusters['g'];
        foreach (['a', 'c'] as $id) {
            $this->assertTrue($g->containsRect($placed->frames[$id]));
        }
        $this->assertFalse($g->containsRect($placed->frames['b']));
        $this->assertArrayHasKey('g', $placed->clusterTitles);
    }

    public function testANodeAttachedToOneOfAnotherRankKeepsLevelWithItWithoutPullingIt(): void
    {
        // Left to right, n is a note ranked before s, beside s's parent p.
        $sizes = ['p' => new Size(60.0, 40.0), 'n' => new Size(60.0, 40.0), 's' => new Size(60.0, 40.0)];
        $placed = (new GraphLayout())->arrange(new Graph($sizes, [['p', 's'], ['n', 's']], Direction::LeftToRight, layers: [['p', 'n'], ['s']], attached: [['n', 's']]), 8.0, 32.0, 32.0);
        $f = $placed->frames;

        $this->assertEqualsWithDelta($f['p']->y, $f['s']->y, 1.0, 's stays level with its parent');
        $this->assertGreaterThanOrEqual($f['p']->bottom(), $f['n']->y, 'the note makes way');
        $this->assertLessThan($f['s']->x, $f['n']->right());
    }

    public function testANodeAttachedInTheNextRankStaysCloseWhileEdgesGoRoundIt(): void
    {
        // Left to right, n is a note in a rank of its own after a, which
        // the labelled edge from a to b goes round.
        $sizes = ['a' => new Size(60.0, 40.0), 'n' => new Size(80.0, 30.0), 'b' => new Size(60.0, 120.0)];
        $placed = (new GraphLayout())->arrange(new Graph($sizes, [['a', 'b'], ['a', 'n']], Direction::LeftToRight, [0 => new Size(120.0, 20.0)], layers: [['a'], ['n'], ['b']], nodeGap: 32.0, rankGap: 48.0, attached: [['n', 'a']]), 8.0, 32.0, 32.0);
        $f = $placed->frames;

        $this->assertEqualsWithDelta($f['a']->y + 20.0, $f['n']->y + 15.0, 1.0, 'n stays level with a');
        $this->assertLessThan(48.0, $f['n']->x - $f['a']->right(), 'n is closer to a than ranks usually are, the label of the edge going round it elsewhere');
        $this->assertLessThan($f['b']->x - $f['n']->right(), $f['n']->x - $f['a']->right(), 'n is nearer a than b');
    }
}
