<?php

declare(strict_types=1);

namespace Atelier\Diagram\Tests\Layout\Flow;

use Atelier\Diagram\Flow\Flowchart;
use Atelier\Diagram\Flow\FlowShape;
use Atelier\Diagram\Layout\Flow\FlowchartArrangement;
use Atelier\Diagram\Layout\Flow\FlowchartLayoutEngine;
use Atelier\Diagram\Layout\Graph\Graph;
use Atelier\Diagram\Layout\Graph\GraphArrangement;
use Atelier\Diagram\Layout\Graph\GraphLayout;
use Atelier\Diagram\Layout\Graph\GraphRouter;
use Atelier\Diagram\Layout\Graph\RankPlacement;
use Atelier\Diagram\Parser\FlowchartParser;
use Atelier\Diagram\Tests\ExampleFixtures;
use Atelier\Diagram\Theme\Theme;
use Atelier\Layout\Connection\PortSide;
use Atelier\Layout\Geometry\Point;
use Atelier\Layout\Geometry\Rect;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Geometry of whole flowcharts: the cases a visual review found broken.
 */
#[CoversClass(FlowchartLayoutEngine::class)]
#[CoversClass(FlowchartArrangement::class)]
#[CoversClass(GraphRouter::class)]
#[CoversClass(GraphLayout::class)]
#[CoversClass(Graph::class)]
#[CoversClass(GraphArrangement::class)]
#[CoversClass(RankPlacement::class)]
final class FlowchartGeometryTest extends TestCase
{
    use ExampleFixtures;

    private const float TOLERANCE = 0.75;

    /**
     * @return iterable<string, array{string}>
     */
    public static function sources(): iterable
    {
        yield 'nested subgraphs and a decision' => ["flowchart TD\n    A[Start] --> B{Is it valid?}\n    B -->|Yes| C[Process the request]\n    B -->|No| D[Reject]\n    C --> E[(Database)]\n    D --> F([End])\n    E --> F\n    subgraph outer [Outer group]\n      C\n      subgraph inner [Inner group]\n        E\n      end\n    end\n"];
        yield 'a subgraph around a non-member' => ["flowchart TD\n    A --> B --> C\n    subgraph S [Group A and C]\n      A\n      C\n    end\n"];
        yield 'left to right with a retry back' => ["flowchart LR\n    subgraph ingest [Ingestion layer with a fairly long cluster title]\n      A[Kafka] --> B[Parser]\n    end\n    subgraph store [Storage]\n      C[(Postgres)]\n      D[(S3)]\n    end\n    B -->|rows| C\n    B -->|blobs| D\n    C --> E[API]\n    D --> E\n    E -.->|retry| A\n"];
        yield 'a wide fan out and in' => ["flowchart TD\n    R[Root] --> A1 & A2 & A3 & A4 & A5 & A6 & A7 & A8\n    A1 & A2 & A3 & A4 --> M[Merge]\n    A5 & A6 & A7 & A8 --> N[Other]\n    M --> Z((End))\n    N --> Z\n    A1 --> A8\n"];
        yield 'bottom to top with a loop back' => ["flowchart BT\n    A[Base] --> B[Middle]\n    B --> C[Top]\n    A --> C\n    C -.->|loop| A\n"];
        yield 'long labels and a skipped rank' => ["flowchart TD\n    A[Collect telemetry from every edge device] --> B[Normalise units and timestamps]\n    B --> C[Store in the time series database]\n    A -->|skip normalisation when the payload is already canonical| C\n    C --> D((Done with a long circle label))\n    C --> E{Is the anomaly score above the configured threshold?}\n"];
        yield 'every shape' => ["---\ntitle: \"Order: flow\"\n---\ngraph TD;\n    A([Start]) --> B{In stock?} -->|yes| C[[Charge]]\n    B -. no .-> D[(Backlog)] & E((Stop))\n    C ==> F{{Ship}}\n    F --x A\n    F -.-x D\n    A --- D\n    A === F\n    X[\"call(x) | pipe\"] -->|\"a [b]\"| A\n    subgraph pay [Payment]\n        C\n      subgraph inner [\"Inner (deep)\"]\n        F\n      end\n    end\n"];
        yield 'line breaks and wrapped labels, top down' => ["flowchart TD\n    A[First line<br>second line] -->|an edge label<br>on two lines| B{A decision whose question is long enough to wrap onto several lines?}\n    B -->|yes, and this label is long enough to wrap as well| C((A circle<br>on two lines))\n    B --> D[A rectangle label that is long enough to wrap at two hundred pixels wide]\n    A --> D\n    D --> E\n    C --> E\n    subgraph S [A subgraph<br>title on two lines]\n      C\n    end\n"];
        yield 'line breaks and wrapped labels, left to right' => ["flowchart LR\n    A[First line<br>second line] -->|an edge label<br>on two lines| B{A decision whose question is long enough to wrap onto several lines?}\n    B -->|yes, and this label is long enough to wrap as well| C((A circle<br>on two lines))\n    B --> D[A rectangle label that is long enough to wrap at two hundred pixels wide]\n    A --> D\n    D --> E\n    C --> E\n    subgraph S [A subgraph<br>title on two lines]\n      C\n    end\n"];
        yield 'right to left' => ["flowchart RL\n    A --> B & C\n    B --> D\n    C --> D\n    A --> D\n"];
    }

    public function testSelfLoopsAreVisibleLoopsBesideTheirNodeWithTheirLabel(): void
    {
        // Before, A --> A drew nothing visible.
        foreach (['TD', 'LR'] as $direction) {
            $flowchart = (new FlowchartParser())->parse("flowchart {$direction}\n    A -->|again| A\n    A --> B\n    B --> B\n    B --> B\n    B --> C\n");
            $arrangement = (new FlowchartLayoutEngine())->arrange($flowchart, Theme::default());
            $su = Theme::default()->spacingUnit;

            foreach ([0, 2, 3] as $index) {
                $loop = $arrangement->connections[$index];
                $node = $arrangement->frames[$flowchart->edges[$index]->from];
                $this->assertSame($loop->start->side, $loop->end->side);
                $this->assertSame('TD' === $direction ? PortSide::Right : PortSide::Bottom, $loop->start->side);
                $reach = 'TD' === $direction
                    ? max(array_map(static fn (Point $point): float => $point->x, $loop->points)) - $node->right()
                    : max(array_map(static fn (Point $point): float => $point->y, $loop->points)) - $node->bottom();
                $this->assertGreaterThanOrEqual(2.0 * $su, $reach);
                foreach ($arrangement->frames as $frame) {
                    foreach ($loop->segments as $segment) {
                        $this->assertFalse(self::crossesInside($segment->start, $segment->end, $frame), "{$direction}: a loop runs through a node");
                    }
                }
            }
            // B's two loops nest apart.
            $this->assertNotEquals($arrangement->connections[2]->points, $arrangement->connections[3]->points);
            foreach ($arrangement->frames as $frame) {
                $label = $arrangement->labelFrames[0];
                $this->assertFalse($label->x < $frame->right() && $frame->x < $label->right() && $label->y < $frame->bottom() && $frame->y < $label->bottom(), "{$direction}: the loop label covers a node");
            }
        }
    }

    private static function crossesInside(Point $start, Point $end, Rect $frame): bool
    {
        return min($start->x, $end->x) < $frame->right() - 0.5 && max($start->x, $end->x) > $frame->x + 0.5
            && min($start->y, $end->y) < $frame->bottom() - 0.5 && max($start->y, $end->y) > $frame->y + 0.5;
    }

    #[DataProvider('sources')]
    public function testEdgesMissTheNodesTheyDoNotJoin(string $source): void
    {
        $flowchart = (new FlowchartParser())->parse($source);
        $arrangement = (new FlowchartLayoutEngine())->arrange($flowchart, Theme::default());

        foreach ($flowchart->edges as $index => $edge) {
            foreach ($arrangement->connections[$index]->segments as $segment) {
                foreach ($arrangement->frames as $id => $frame) {
                    if ((string) $id === $edge->from || (string) $id === $edge->to) {
                        continue;
                    }
                    $this->assertFalse(
                        min($segment->start->x, $segment->end->x) < $frame->x + $frame->width - 0.5
                        && max($segment->start->x, $segment->end->x) > $frame->x + 0.5
                        && min($segment->start->y, $segment->end->y) < $frame->y + $frame->height - 0.5
                        && max($segment->start->y, $segment->end->y) > $frame->y + 0.5,
                        \sprintf('%s -> %s runs through %s', $edge->from, $edge->to, $id),
                    );
                }
            }
        }
    }

    #[DataProvider('sources')]
    public function testArrowTipsEndOnTheTargetOutlineOnTheSideFacingTheSource(string $source): void
    {
        $flowchart = (new FlowchartParser())->parse($source);
        $arrangement = (new FlowchartLayoutEngine())->arrange($flowchart, Theme::default());
        $shapes = self::shapes($flowchart);
        $horizontal = $flowchart->direction->isHorizontal();

        foreach ($flowchart->edges as $index => $edge) {
            $connection = $arrangement->connections[$index];
            $from = $arrangement->frames[$edge->from];
            $to = $arrangement->frames[$edge->to];
            $tip = $connection->endPoint();
            $name = \sprintf('%s -> %s', $edge->from, $edge->to);

            $this->assertLessThan(self::TOLERANCE, self::outlineDistance($shapes[$edge->to], $to, $tip), $name.' ends off the outline');
            $this->assertLessThan(self::TOLERANCE, self::outlineDistance($shapes[$edge->from], $from, $connection->startPoint()), $name.' starts off the outline');

            $along = $horizontal ? [$from->x + $from->width / 2.0, $to->x + $to->width / 2.0] : [$from->y + $from->height / 2.0, $to->y + $to->height / 2.0];
            if (abs($along[0] - $along[1]) < 1.0) {
                continue;
            }
            $facing = match (true) {
                $horizontal && $along[1] > $along[0] => PortSide::Left,
                $horizontal => PortSide::Right,
                $along[1] > $along[0] => PortSide::Top,
                default => PortSide::Bottom,
            };
            $this->assertSame($facing, $connection->end->side, $name);
            // The last leg runs straight into that side.
            $tangent = $connection->tipTangent;
            $into = match ($facing) {
                PortSide::Left => $tangent->x > 0.0 && 0.0 === $tangent->y,
                PortSide::Right => $tangent->x < 0.0 && 0.0 === $tangent->y,
                PortSide::Top => $tangent->y > 0.0 && 0.0 === $tangent->x,
                PortSide::Bottom => $tangent->y < 0.0 && 0.0 === $tangent->x,
            };
            $this->assertTrue($into, $name.' enters sideways');
        }
    }

    #[DataProvider('sources')]
    public function testNoArrowTipsShareAPoint(string $source): void
    {
        $flowchart = (new FlowchartParser())->parse($source);
        $arrangement = (new FlowchartLayoutEngine())->arrange($flowchart, Theme::default());

        $tips = [];
        foreach ($arrangement->connections as $index => $connection) {
            $tip = $connection->endPoint();
            $key = \sprintf('%.1f,%.1f', $tip->x, $tip->y);
            $this->assertArrayNotHasKey($key, $tips, \sprintf('edges %d and %s end on the same point', $index, $tips[$key] ?? ''));
            $tips[$key] = $index;
        }
    }

    #[DataProvider('sources')]
    public function testNodesKeepTheirSizeAndDoNotOverlap(string $source): void
    {
        $flowchart = (new FlowchartParser())->parse($source);
        $theme = Theme::default();
        $arrangement = (new FlowchartLayoutEngine())->arrange($flowchart, $theme);

        foreach ($flowchart->nodes as $node) {
            $frame = $arrangement->frames[$node->id];
            $label = $arrangement->nodeLabels[$node->id];
            $this->assertGreaterThanOrEqual($label->width + 2.0 * $theme->spacingUnit, $frame->width, $node->id.' is too narrow for its label');
            $this->assertGreaterThanOrEqual($label->height + 2.0 * $theme->spacingUnit, $frame->height, $node->id.' is too low for its label');
            foreach ($arrangement->frames as $id => $other) {
                if ((string) $id !== $node->id) {
                    $this->assertFalse(self::overlap($frame, $other), \sprintf('%s overlaps %s', $node->id, $id));
                }
            }
        }
    }

    #[DataProvider('sources')]
    public function testThePlacementSettlesBeforeItsLastPass(string $source): void
    {
        $arrangement = (new FlowchartLayoutEngine())->arrange((new FlowchartParser())->parse($source), Theme::default());

        $this->assertLessThan(GraphLayout::MAX_PASSES, $arrangement->passes);
    }

    #[DataProvider('sources')]
    public function testEdgeLabelsKeepClearOfNodesAndOfEachOther(string $source): void
    {
        $flowchart = (new FlowchartParser())->parse($source);
        $arrangement = (new FlowchartLayoutEngine())->arrange($flowchart, Theme::default());

        $this->assertCount(\count(array_filter($flowchart->edges, static fn ($edge): bool => null !== $edge->label)), $arrangement->labelFrames);
        foreach ($arrangement->labelFrames as $index => $label) {
            foreach ($arrangement->frames as $id => $frame) {
                $this->assertFalse(self::overlap($label, $frame), \sprintf('the label of edge %d covers %s', $index, $id));
            }
            foreach ($arrangement->labelFrames as $other => $frame) {
                if ($other !== $index) {
                    $this->assertFalse(self::overlap($label, $frame), \sprintf('the labels of edges %d and %d overlap', $index, $other));
                }
            }
        }
    }

    #[DataProvider('sources')]
    public function testEdgeLabelsKeepClearOfTheOtherEdges(string $source): void
    {
        $flowchart = (new FlowchartParser())->parse($source);
        $arrangement = (new FlowchartLayoutEngine())->arrange($flowchart, Theme::default());

        $this->assertCount(\count(array_filter($flowchart->edges, static fn ($edge): bool => null !== $edge->label)), $arrangement->labelFrames);
        foreach ($arrangement->labelFrames as $index => $label) {
            foreach ($arrangement->connections as $other => $connection) {
                if ($other === $index) {
                    continue;
                }
                $points = $connection->points;
                for ($i = 1, $n = \count($points); $i < $n; ++$i) {
                    $this->assertFalse(self::crossesInside($points[$i - 1], $points[$i], $label), \sprintf('the label of edge %d covers edge %d', $index, $other));
                }
            }
        }
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function fans(): iterable
    {
        $fan = static fn (string $header, int $count, string $edge): string => $header."\n".implode('', array_map(static fn (int $n): string => \sprintf("  h %s n%d\n", str_replace('#', (string) $n, $edge), $n), range(0, $count - 1)));

        yield 'forty children with labels and a sink' => ["flowchart TD\n".implode('', array_map(static fn (int $n): string => \sprintf("  root -->|label number %d| k%d\n  k%d --> sink\n", $n, $n, $n), range(0, 39)))];
        yield 'twelve labelled children, left to right' => [$fan('flowchart LR', 12, '-->|lab #|')];
        yield 'twenty labelled children, top down' => [$fan('flowchart TD', 20, '-->|L#|')];
        yield 'ten styled children, left to right' => [$fan('flowchart LR', 10, '-->')."  linkStyle 0 stroke:#000000,stroke-width:3px\n"];
        yield 'twelve children, four of them back' => [$fan('flowchart LR', 12, '-->')."  n0 --> h\n  n3 --> h\n  n6 --> h\n  n9 --> h\n"];
    }

    #[DataProvider('fans')]
    public function testAFanOutRunsWithoutCrossingsAndBundlesEndsOfOneKind(string $source): void
    {
        $flowchart = (new FlowchartParser())->parse($source);
        $arrangement = (new FlowchartLayoutEngine())->arrange($flowchart, Theme::default());

        $segments = [];
        foreach ($arrangement->connections as $index => $connection) {
            foreach ($connection->segments as $segment) {
                $segments[] = [$index, $segment->start, $segment->end];
            }
        }
        $crossings = 0;
        foreach ($segments as [$one, $a, $b]) {
            foreach ($segments as [$other, $c, $d]) {
                // A horizontal segment of one edge against a vertical one of a later edge.
                if ($other > $one && abs($a->y - $b->y) < 1e-6 && abs($c->x - $d->x) < 1e-6
                    && $c->x > min($a->x, $b->x) + 0.5 && $c->x < max($a->x, $b->x) - 0.5
                    && $a->y > min($c->y, $d->y) + 0.5 && $a->y < max($c->y, $d->y) - 0.5) {
                    ++$crossings;
                }
                if ($other > $one && abs($c->y - $d->y) < 1e-6 && abs($a->x - $b->x) < 1e-6
                    && $a->x > min($c->x, $d->x) + 0.5 && $a->x < max($c->x, $d->x) - 0.5
                    && $c->y > min($a->y, $b->y) + 0.5 && $c->y < max($a->y, $b->y) - 0.5) {
                    ++$crossings;
                }
            }
        }
        $this->assertSame(0, $crossings);

        $kinds = [];
        foreach ($flowchart->edges as $index => $edge) {
            $start = $arrangement->connections[$index]->startPoint();
            $end = $arrangement->connections[$index]->endPoint();
            $kinds[$edge->from][\sprintf('%.1f,%.1f', $start->x, $start->y)]['out'] = true;
            $kinds[$edge->to][\sprintf('%.1f,%.1f', $end->x, $end->y)]['in'] = true;
        }
        foreach ($kinds as $node => $points) {
            foreach ($points as $point => $ends) {
                $this->assertCount(1, $ends, \sprintf('ends leaving and reaching %s share the port at %s', $node, $point));
            }
        }
    }

    public function testAWideLabelWidensItsGapOnly(): void
    {
        $flowchart = (new FlowchartParser())->parse("flowchart LR\n    A -->|a label much wider than any gap| B --> C\n");
        $arrangement = (new FlowchartLayoutEngine())->arrange($flowchart, Theme::default());
        $frames = $arrangement->frames;
        $label = $arrangement->labelFrames[0];

        $this->assertGreaterThanOrEqual($frames['A']->x + $frames['A']->width, $label->x);
        $this->assertLessThanOrEqual($frames['B']->x, $label->x + $label->width);
        $this->assertGreaterThan($frames['C']->x - $frames['B']->x - $frames['B']->width, $frames['B']->x - $frames['A']->x - $frames['A']->width);
    }

    public function testTheDocumentationFigureRoutesCleanly(): void
    {
        self::loadExample('flowchart-workflow.php');
        $flowchart = buildFlowchartWorkflow();
        $arrangement = (new FlowchartLayoutEngine())->arrange($flowchart, Theme::default());
        $shapes = self::shapes($flowchart);

        $tips = [];
        foreach ($flowchart->edges as $index => $edge) {
            $connection = $arrangement->connections[$index];
            $this->assertSame(PortSide::Top, $connection->end->side);
            $this->assertLessThan(self::TOLERANCE, self::outlineDistance($shapes[$edge->to], $arrangement->frames[$edge->to], $connection->endPoint()));
            $tips[] = \sprintf('%.1f,%.1f', $connection->endPoint()->x, $connection->endPoint()->y);
            foreach ($connection->segments as $segment) {
                foreach ($arrangement->frames as $id => $frame) {
                    if ((string) $id !== $edge->from && (string) $id !== $edge->to) {
                        $this->assertFalse(self::overlap(new Rect(min($segment->start->x, $segment->end->x), min($segment->start->y, $segment->end->y), abs($segment->end->x - $segment->start->x), abs($segment->end->y - $segment->start->y)), $frame));
                    }
                }
            }
        }
        $this->assertSame($tips, array_values(array_unique($tips)));
    }

    public function testADrawingSmallerThanTheCanvasSitsInItsMiddle(): void
    {
        $arrangement = (new FlowchartLayoutEngine())->arrange((new FlowchartParser())->parse("flowchart TD\n    A\n"), Theme::default());

        $frame = $arrangement->frames['A'];
        $this->assertEqualsWithDelta($arrangement->width - $frame->right(), $frame->x, 1.0);
        $this->assertEqualsWithDelta($arrangement->height - $frame->bottom(), $frame->y, 1.0);
    }

    public function testAChildSitsUnderItsOnlyParent(): void
    {
        $flowchart = (new FlowchartParser())->parse("flowchart TD\n    A[A rather wide parent node] --> B\n    A --> C\n    C --> D\n");
        $frames = (new FlowchartLayoutEngine())->arrange($flowchart, Theme::default())->frames;
        $centre = static fn (Rect $rect): float => $rect->x + $rect->width / 2.0;

        $this->assertEqualsWithDelta($centre($frames['C']), $centre($frames['D']), 0.5);
        $this->assertEqualsWithDelta($centre($frames['A']), ($centre($frames['B']) + $centre($frames['C'])) / 2.0, 0.5);
    }

    public function testAGapGrowsToGiveEveryBendItsOwnLevel(): void
    {
        $children = implode(' & ', array_map(static fn (int $n): string => 'C'.$n, range(1, 12)));
        $flowchart = (new FlowchartParser())->parse("flowchart TD\n    R[Root] --> ".$children."\n");
        $su = Theme::default()->spacingUnit;
        $arrangement = (new FlowchartLayoutEngine())->arrange($flowchart, Theme::default());

        $levels = [];
        foreach ($arrangement->connections as $connection) {
            if (!$connection->isStraight()) {
                $levels[] = $connection->points[1]->y;
            }
        }
        $levels = array_values(array_unique($levels));
        sort($levels);
        $this->assertGreaterThan(5, \count($levels));
        foreach (\array_slice($levels, 1) as $index => $level) {
            $this->assertGreaterThanOrEqual(1.25 * $su - 0.01, $level - $levels[$index]);
        }
        $gap = $arrangement->frames['C1']->y - ($arrangement->frames['R']->y + $arrangement->frames['R']->height);
        $this->assertGreaterThan(7.0 * $su, $gap);
    }

    /**
     * @return array<string, FlowShape>
     */
    private static function shapes(Flowchart $flowchart): array
    {
        $shapes = [];
        foreach ($flowchart->nodes as $node) {
            $shapes[$node->id] = $node->shape;
        }

        return $shapes;
    }

    private static function overlap(Rect $a, Rect $b): bool
    {
        return $a->x < $b->x + $b->width - 0.5 && $a->x + $a->width > $b->x + 0.5
            && $a->y < $b->y + $b->height - 0.5 && $a->y + $a->height > $b->y + 0.5;
    }

    /**
     * Distance from a point to the outline of the shape drawn in a frame.
     */
    private static function outlineDistance(FlowShape $shape, Rect $frame, Point $point): float
    {
        [$x, $y, $w, $h] = [$frame->x, $frame->y, $frame->width, $frame->height];
        $cx = $x + $w / 2.0;
        $cy = $y + $h / 2.0;

        return match ($shape) {
            FlowShape::Diamond => self::polygonDistance([[$cx, $y], [$x + $w, $cy], [$cx, $y + $h], [$x, $cy]], $point),
            FlowShape::Hexagon => self::polygonDistance([[$x + $h / 4.0, $y], [$x + $w - $h / 4.0, $y], [$x + $w, $cy], [$x + $w - $h / 4.0, $y + $h], [$x + $h / 4.0, $y + $h], [$x, $cy]], $point),
            FlowShape::Circle => abs(hypot($point->x - $cx, $point->y - $cy) - min($w, $h) / 2.0),
            FlowShape::Stadium => abs(self::segmentDistance([$x + $h / 2.0, $cy], [$x + $w - $h / 2.0, $cy], $point) - $h / 2.0),
            FlowShape::Cylinder => self::cylinderDistance($frame, $point),
            default => self::polygonDistance([[$x, $y], [$x + $w, $y], [$x + $w, $y + $h], [$x, $y + $h]], $point),
        };
    }

    private static function cylinderDistance(Rect $frame, Point $point): float
    {
        $rx = $frame->width / 2.0;
        $ry = min(Theme::default()->spacingUnit, $frame->height / 5.0);
        $dx = ($point->x - $frame->x - $rx) / $rx;
        $bulge = $ry * sqrt(max(0.0, 1.0 - $dx * $dx));
        $distances = [
            abs($point->y - ($frame->y + $ry - $bulge)),
            abs($point->y - ($frame->y + $frame->height - $ry + $bulge)),
        ];
        if ($point->y >= $frame->y + $ry && $point->y <= $frame->y + $frame->height - $ry) {
            $distances[] = abs($point->x - $frame->x);
            $distances[] = abs($point->x - $frame->x - $frame->width);
        }

        return min($distances);
    }

    /**
     * @param non-empty-list<array{0: float, 1: float}> $corners
     */
    private static function polygonDistance(array $corners, Point $point): float
    {
        $distances = [];
        foreach ($corners as $index => $corner) {
            $distances[] = self::segmentDistance($corner, $corners[($index + 1) % \count($corners)], $point);
        }

        return min($distances);
    }

    /**
     * @param array{0: float, 1: float} $a
     * @param array{0: float, 1: float} $b
     */
    private static function segmentDistance(array $a, array $b, Point $point): float
    {
        $dx = $b[0] - $a[0];
        $dy = $b[1] - $a[1];
        $length = $dx * $dx + $dy * $dy;
        $t = 0.0 === $length ? 0.0 : max(0.0, min(1.0, (($point->x - $a[0]) * $dx + ($point->y - $a[1]) * $dy) / $length));

        return hypot($point->x - $a[0] - $t * $dx, $point->y - $a[1] - $t * $dy);
    }
}
