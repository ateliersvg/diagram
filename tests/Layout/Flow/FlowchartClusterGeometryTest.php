<?php

declare(strict_types=1);

namespace Atelier\Diagram\Tests\Layout\Flow;

use Atelier\Diagram\Flow\Flowchart;
use Atelier\Diagram\Layout\Flow\FlowchartArrangement;
use Atelier\Diagram\Layout\Flow\FlowchartLayoutEngine;
use Atelier\Diagram\Layout\Graph\GraphClusters;
use Atelier\Diagram\Layout\Graph\GraphLayout;
use Atelier\Diagram\Layout\Graph\RankPlacement;
use Atelier\Diagram\Parser\FlowchartParser;
use Atelier\Diagram\Scene\RectNode;
use Atelier\Diagram\Scene\TextNode;
use Atelier\Diagram\Tests\ExampleFixtures;
use Atelier\Diagram\Theme\Theme;
use Atelier\Layout\Connection\OrthogonalConnection;
use Atelier\Layout\Geometry\Rect;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Geometry of flowcharts with subgraphs: clusters laid out with the nodes,
 * not drawn around them afterwards.
 */
#[CoversClass(FlowchartLayoutEngine::class)]
#[CoversClass(GraphClusters::class)]
#[CoversClass(GraphLayout::class)]
#[CoversClass(RankPlacement::class)]
final class FlowchartClusterGeometryTest extends TestCase
{
    use ExampleFixtures;

    /**
     * @return iterable<string, array{string}>
     */
    public static function sources(): iterable
    {
        yield 'nested subgraphs and a decision' => ["flowchart TD\n    A[Start] --> B{Is it valid?}\n    B -->|Yes| C[Process the request]\n    B -->|No| D[Reject]\n    C --> E[(Database)]\n    D --> F([End])\n    E --> F\n    subgraph outer [Outer group]\n      C\n      subgraph inner [Inner group]\n        E\n      end\n    end\n"];
        yield 'a subgraph around a non-member' => ["flowchart TD\n    A --> B --> C\n    subgraph S [Group A and C]\n      A\n      C\n    end\n"];
        yield 'left to right with a long title' => ["flowchart LR\n    subgraph ingest [Ingestion layer with a fairly long cluster title]\n      A[Kafka] --> B[Parser]\n    end\n    subgraph store [Storage]\n      C[(Postgres)]\n      D[(S3)]\n    end\n    B -->|rows| C\n    B -->|blobs| D\n    C --> E[API]\n    D --> E\n    E -.->|retry| A\n"];
        yield 'every shape' => ["---\ntitle: \"Order: flow\"\n---\ngraph TD;\n    A([Start]) --> B{In stock?} -->|yes| C[[Charge]]\n    B -. no .-> D[(Backlog)] & E((Stop))\n    C ==> F{{Ship}}\n    F --x A\n    F -.-x D\n    A --- D\n    A === F\n    X[\"call(x) | pipe\"] -->|\"a [b]\"| A\n    subgraph pay [Payment]\n        C\n      subgraph inner [\"Inner (deep)\"]\n        F\n      end\n    end\n"];
        yield 'members spread over a rank' => ["flowchart TD\n    R --> A & X & B & Y\n    A & X & B & Y --> Z\n    subgraph S [Spread]\n      A\n      B\n    end\n    subgraph T [Twin]\n      X\n      Y\n    end\n"];
        yield 'a long title, left to right' => ["flowchart LR\n  subgraph s [A very very very long subgraph title for one node]\n    a\n  end\n  a --> b\n  b --> c\n"];
        yield 'a long title, right to left' => ["flowchart RL\n  subgraph s [A very very very long subgraph title for one node]\n    a\n  end\n  x --> a\n  a --> b\n  b --> c\n"];
        yield 'a long title, top down' => ["flowchart TD\n  subgraph s [A very very very long subgraph title for one node]\n    a\n  end\n  a --> b\n  b --> c\n"];
        yield 'a title pushed right by an edge' => ["flowchart TD\n  subgraph s [A very very very long subgraph title for one node]\n    a\n  end\n  b --> a\n  b --> x\n"];
        yield 'two titles pushed right by edges' => ["flowchart TD\n  subgraph s [A very very very long subgraph title for one node]\n    a\n  end\n  subgraph t [Another fairly long title for the second]\n    c\n  end\n  b --> a\n  b --> c\n"];
        yield 'a long title, bottom to top' => ["flowchart BT\n  subgraph s [A very very very long subgraph title for one node]\n    a\n  end\n  a --> b\n  x --> b\n"];
        yield 'nested long titles, bottom to top' => ["flowchart BT\n  s --> a\n  subgraph O [An outer title that is quite long indeed for sure]\n    subgraph I [Inner title also quite long]\n      a --> b\n    end\n    b --> c\n  end\n  c --> t\n  s --> t\n"];
        yield 'a node listed in two sibling subgraphs' => ["flowchart TD\n  subgraph a\n    x --> y\n  end\n  subgraph b\n    y --> z\n  end\n"];
        yield 'line breaks and wrapped labels, top down' => ["flowchart TD\n    A[First line<br>second line] -->|an edge label<br>on two lines| B{A decision whose question is long enough to wrap onto several lines?}\n    B -->|yes, and this label is long enough to wrap as well| C((A circle<br>on two lines))\n    B --> D[A rectangle label that is long enough to wrap at two hundred pixels wide]\n    A --> D\n    D --> E\n    C --> E\n    subgraph S [A subgraph<br>title on two lines]\n      C\n    end\n"];
        yield 'line breaks and wrapped labels, left to right' => ["flowchart LR\n    A[First line<br>second line] -->|an edge label<br>on two lines| B{A decision whose question is long enough to wrap onto several lines?}\n    B -->|yes, and this label is long enough to wrap as well| C((A circle<br>on two lines))\n    B --> D[A rectangle label that is long enough to wrap at two hundred pixels wide]\n    A --> D\n    D --> E\n    C --> E\n    subgraph S [A subgraph<br>title on two lines]\n      C\n    end\n"];
        yield 'the documentation figure' => ['doc'];
    }

    #[DataProvider('sources')]
    public function testEveryNodeSitsInsideItsClustersAndOutsideTheOthers(string $source): void
    {
        [$flowchart, $arrangement] = self::arranged($source);
        $su = Theme::default()->spacingUnit;

        foreach (FlowchartLayoutEngine::clusters($flowchart)->members as $cluster => $members) {
            $frame = $arrangement->clusters[$cluster];
            foreach ($arrangement->frames as $id => $node) {
                if (\in_array((string) $id, $members, true)) {
                    $this->assertTrue(self::contains($frame, $node, 1.5 * $su - 0.5), \sprintf('%s sits inside %s, clear of its border', $id, $cluster));
                } else {
                    $this->assertFalse(self::overlap($frame, $node), \sprintf('%s stays out of %s', $id, $cluster));
                }
            }
        }
    }

    #[DataProvider('sources')]
    public function testThePlacementSettles(string $source): void
    {
        [, $arrangement] = self::arranged($source);

        $this->assertLessThan(GraphLayout::MAX_PASSES, $arrangement->passes);
        $this->assertLessThan(1500.0, $arrangement->width);
    }

    #[DataProvider('sources')]
    public function testClustersNestOrStayApart(string $source): void
    {
        [$flowchart, $arrangement] = self::arranged($source);
        $su = Theme::default()->spacingUnit;

        $clusters = FlowchartLayoutEngine::clusters($flowchart);
        $this->assertNotEmpty($clusters->members);
        foreach ($clusters->children as $parent => $children) {
            foreach ($children as $child) {
                $cluster = $arrangement->clusters[$child];
                $title = $arrangement->clusterTitles[$child];
                $this->assertTrue(self::contains($cluster, $title, 0.0), \sprintf('the title of %s sits in its frame', $child));
                $this->assertGreaterThanOrEqual($cluster->x + $su - 0.5, $title->x, \sprintf('the title of %s keeps clear of the left border', $child));
                $this->assertLessThanOrEqual($cluster->x + $cluster->width - 1.5 * $su + 0.5, $title->x + $title->width, \sprintf('the title of %s keeps clear of the right border', $child));
                if ('' !== $parent) {
                    $this->assertTrue(self::contains($arrangement->clusters[$parent], $cluster, 1.5 * $su - 0.5), \sprintf('%s sits inside %s, inset', $child, $parent));
                }
                foreach ($children as $sibling) {
                    if ($sibling !== $child) {
                        $this->assertFalse(self::overlap($arrangement->clusters[$sibling], $cluster), \sprintf('%s and %s stay apart', $child, $sibling));
                    }
                }
            }
        }
    }

    #[DataProvider('sources')]
    public function testEdgesStayOutOfClustersTheyDoNotEnter(string $source): void
    {
        [$flowchart, $arrangement] = self::arranged($source);

        foreach (FlowchartLayoutEngine::clusters($flowchart)->members as $cluster => $members) {
            foreach ($flowchart->edges as $index => $edge) {
                if (\in_array($edge->from, $members, true) || \in_array($edge->to, $members, true)) {
                    continue;
                }
                foreach (self::segments($arrangement->connections[$index]) as $segment) {
                    $this->assertFalse(self::overlap($segment, $arrangement->clusters[$cluster]), \sprintf('edge %d keeps out of %s', $index, $cluster));
                }
            }
        }
        $this->addToAssertionCount(1);
    }

    #[DataProvider('sources')]
    public function testTitlesAndLabelsKeepClearOfEdgesAndBorders(string $source): void
    {
        [$flowchart, $arrangement] = self::arranged($source);

        foreach ($arrangement->clusterTitles as $id => $title) {
            foreach ($arrangement->connections as $index => $connection) {
                foreach (self::segments($connection) as $segment) {
                    $this->assertFalse(self::overlap($segment, $title), \sprintf('edge %d keeps off the title of %s', $index, $id));
                }
            }
        }
        foreach ($arrangement->labelFrames as $index => $label) {
            foreach ($arrangement->clusters as $id => $cluster) {
                $inside = self::contains($cluster, $label, 0.0);
                $outside = !self::overlap($cluster, $label);
                $this->assertTrue($inside || $outside, \sprintf('the label of edge %d keeps off the border of %s', $index, $id));
                $this->assertFalse(self::overlap($label, $arrangement->clusterTitles[$id]), \sprintf('the label of edge %d keeps off the title of %s', $index, $id));
            }
        }
        $this->assertSame(\count(FlowchartLayoutEngine::clusters($flowchart)->members), \count($arrangement->clusterTitles));
    }

    public function testATitleWiderThanItsContentsWidensTheCluster(): void
    {
        [, $arrangement] = self::arranged("flowchart LR\n    subgraph S [A title far wider than the two nodes in it]\n      A --> B\n    end\n");
        $su = Theme::default()->spacingUnit;

        $this->assertGreaterThanOrEqual($arrangement->clusterTitles['S']->width + 2.0 * $su, $arrangement->clusters['S']->width);
    }

    public function testAnEdgeToOrFromASubgraphMeetsItsFrame(): void
    {
        [, $arrangement] = self::arranged("flowchart TD\n    subgraph one [One]\n      a1 --> a2\n    end\n    subgraph two [Two]\n      b1\n    end\n    c1 --> one\n    one --> c2\n    a2 --> two\n");

        $ids = array_keys($arrangement->frames);
        sort($ids);
        $this->assertSame(['a1', 'a2', 'b1', 'c1', 'c2'], $ids, 'a subgraph id is no node');
        [, $into, $out, $intoTwo] = $arrangement->connections;
        $one = $arrangement->clusters['one'];
        $two = $arrangement->clusters['two'];

        // Into a frame: the tip on its top border, pointing down, nothing inside.
        foreach ([[$into, $one], [$intoTwo, $two]] as [$connection, $frame]) {
            $tip = $connection->endPoint();
            $this->assertEqualsWithDelta($frame->y, $tip->y, 0.01);
            $this->assertGreaterThan($frame->x, $tip->x);
            $this->assertLessThan($frame->right(), $tip->x);
            $this->assertEqualsWithDelta(1.0, $connection->tipTangent->y, 1e-9);
            foreach (\array_slice($connection->points, 0, -1) as $point) {
                $this->assertLessThan($frame->y, $point->y);
            }
        }
        // Out of a frame: the start on its border, then away from it.
        $start = $out->startPoint();
        $onBorder = abs($start->x - $one->right()) < 0.01 || abs($start->y - $one->bottom()) < 0.01;
        $this->assertTrue($onBorder, 'the edge leaves from the frame of one');
        foreach (\array_slice($out->points, 1) as $point) {
            $this->assertFalse($point->x < $one->right() - 0.01 && $point->y < $one->bottom() - 0.01, 'the edge runs outside one');
        }
    }

    public function testAnEdgeFromAMemberToItsSubgraphRunsToTheFirstMember(): void
    {
        [, $arrangement] = self::arranged("flowchart TD\n    subgraph one [One]\n      a1 --> a2\n    end\n    a2 --> one\n");

        $tip = $arrangement->connections[1]->endPoint();
        $a1 = $arrangement->frames['a1'];
        $this->assertTrue($tip->x >= $a1->x - 0.01 && $tip->x <= $a1->right() + 0.01 && $tip->y >= $a1->y - 0.01 && $tip->y <= $a1->bottom() + 0.01, 'the edge ends on a1');
    }

    public function testASubgraphLeftWithoutNodesIsABoxWithItsTitleInItsParent(): void
    {
        $source = "flowchart LR\n    subgraph outer [Outer]\n      subgraph inner [Inner]\n        X\n      end\n      subgraph gone [Gone]\n        X\n      end\n      Y\n    end\n    Z --> gone\n";
        [$flowchart, $arrangement] = self::arranged($source);

        $this->assertSame(['outer', 'inner'], array_keys($arrangement->clusters));
        $gone = $arrangement->frames['gone'];
        $this->assertTrue(self::contains($arrangement->clusters['outer'], $gone, 0.0), 'Gone sits in Outer');
        $this->assertFalse(self::overlap($gone, $arrangement->clusters['inner']));
        $tip = $arrangement->connections[0]->endPoint();
        $this->assertTrue(abs($tip->x - $gone->x) < 0.01 || abs($tip->y - $gone->y) < 0.01 || abs($tip->y - $gone->bottom()) < 0.01, 'Z --> gone ends on its box');

        $scene = (new FlowchartLayoutEngine())->layout($flowchart, Theme::default());
        $title = array_values(array_filter($scene->nodes, static fn ($node): bool => $node instanceof TextNode && 'Gone' === $node->text))[0];
        $this->assertGreaterThan($gone->x, $title->x);
        $this->assertLessThan($gone->right(), $title->x);
        $boxes = array_filter($scene->nodes, static fn ($node): bool => $node instanceof RectNode && abs($node->x - $gone->x) < 0.01 && abs($node->y - $gone->y) < 0.01);
        $this->assertCount(1, $boxes, 'Gone is drawn as a box');
    }

    /**
     * Mermaid's subgraph example: "one --> two" crossed "three" when the
     * clusters kept the order their nodes came in, and each chain of two
     * nodes in a subgraph bent towards the edges from outside it.
     */
    public function testClustersGoWhereTheirEdgesLeadAndChainsInsideThemRunStraight(): void
    {
        [$flowchart, $arrangement] = self::arranged("flowchart TB\n    c1-->a2\n    subgraph one\n    a1-->a2\n    end\n    subgraph two\n    b1-->b2\n    end\n    subgraph three\n    c1-->c2\n    end\n    one --> two\n    three --> two\n    two --> c2\n");

        $edges = [];
        foreach ($flowchart->edges as $index => $edge) {
            $edges[$edge->from.'-'.$edge->to] = $arrangement->connections[$index];
        }
        foreach (['a1-a2', 'b1-b2'] as $chain) {
            $this->assertCount(2, $edges[$chain]->points, $chain.' runs straight');
        }
        // c2 takes "two --> c2" on its top too, so the edge from c1 only lines up.
        $this->assertEqualsWithDelta($arrangement->frames['c1']->x, $arrangement->frames['c2']->x, 0.01);
        foreach (self::segments($edges['one-two']) as $segment) {
            $this->assertFalse(self::overlap($segment, $arrangement->clusters['three']), 'one --> two keeps out of three');
        }
        foreach ($arrangement->connections as $a => $one) {
            foreach ($arrangement->connections as $b => $other) {
                if ($a < $b) {
                    $this->assertFalse(self::cross($one, $other), \sprintf('edges %d and %d do not cross', $a, $b));
                }
            }
        }
    }

    public function testChainsInsideSubgraphsRunStraightBesideAnEdgeFromOutside(): void
    {
        [$flowchart, $arrangement] = self::arranged("flowchart TB\n    c1-->a2\n    subgraph ide1 [one]\n    a1-->a2\n    end\n");

        $this->assertSame('a1', $flowchart->edges[1]->from);
        $this->assertCount(2, $arrangement->connections[1]->points);
        $this->assertEqualsWithDelta($arrangement->frames['a1']->x, $arrangement->frames['a2']->x, 0.01);
    }

    /**
     * An edge to a subgraph pulls its other end, not the member it stands
     * on; in the second of two parts too, which lays out as it would alone.
     */
    public function testAnEdgeToASubgraphPullsItsOtherEndNotTheMemberItStandsOn(): void
    {
        $part = "    subgraph s\n      a --> c\n    end\n    b --> s\n    e --> b\n    e --> f\n";
        [, $alone] = self::arranged("flowchart LR\n".$part);
        [, $second] = self::arranged("flowchart LR\n    x --> y\n".$part);

        $this->assertGreaterThan(1.0, abs($alone->frames['a']->y - $alone->frames['b']->y), 'a is not pulled level with b');
        foreach (['b', 'c', 'e', 'f'] as $id) {
            $this->assertEqualsWithDelta($alone->frames[$id]->y - $alone->frames['a']->y, $second->frames[$id]->y - $second->frames['a']->y, 0.01, $id.' stands where it does alone');
        }
    }

    private static function cross(OrthogonalConnection $one, OrthogonalConnection $other): bool
    {
        foreach ($one->segments as $first) {
            foreach ($other->segments as $second) {
                $firstFlat = abs($first->start->y - $first->end->y) < 0.01;
                if ($firstFlat === (abs($second->start->y - $second->end->y) < 0.01)) {
                    continue;
                }
                [$flat, $upright] = $firstFlat ? [$first, $second] : [$second, $first];
                if ($upright->start->x > min($flat->start->x, $flat->end->x) + 0.5 && $upright->start->x < max($flat->start->x, $flat->end->x) - 0.5
                    && $flat->start->y > min($upright->start->y, $upright->end->y) + 0.5 && $flat->start->y < max($upright->start->y, $upright->end->y) - 0.5) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * @return array{0: Flowchart, 1: FlowchartArrangement}
     */
    private static function arranged(string $source): array
    {
        if ('doc' === $source) {
            self::loadExample('flowchart-workflow.php');
            $flowchart = buildFlowchartWorkflow();
        } else {
            $flowchart = (new FlowchartParser())->parse($source);
        }

        return [$flowchart, (new FlowchartLayoutEngine())->arrange($flowchart, Theme::default())];
    }

    /**
     * @return list<Rect>
     */
    private static function segments(OrthogonalConnection $connection): array
    {
        $rects = [];
        foreach ($connection->segments as $segment) {
            $rects[] = new Rect(min($segment->start->x, $segment->end->x), min($segment->start->y, $segment->end->y), abs($segment->end->x - $segment->start->x), abs($segment->end->y - $segment->start->y));
        }

        return $rects;
    }

    private static function contains(Rect $outer, Rect $inner, float $inset): bool
    {
        return $inner->x >= $outer->x + $inset && $inner->y >= $outer->y + $inset
            && $inner->x + $inner->width <= $outer->x + $outer->width - $inset
            && $inner->y + $inner->height <= $outer->y + $outer->height - $inset;
    }

    private static function overlap(Rect $a, Rect $b): bool
    {
        return $a->x <= $b->x + $b->width && $a->x + $a->width >= $b->x
            && $a->y <= $b->y + $b->height && $a->y + $a->height >= $b->y;
    }
}
