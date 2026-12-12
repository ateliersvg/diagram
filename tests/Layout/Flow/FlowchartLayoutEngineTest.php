<?php

declare(strict_types=1);

namespace Atelier\Diagram\Tests\Layout\Flow;

use Atelier\Diagram\Diagram;
use Atelier\Diagram\Flow\Flowchart;
use Atelier\Diagram\Flow\FlowchartBuilder;
use Atelier\Diagram\Layout\Flow\FlowchartLayoutEngine;
use Atelier\Diagram\Layout\Support\ConnectionLabelArtist;
use Atelier\Diagram\Model\Direction;
use Atelier\Diagram\Parser\FlowchartParser;
use Atelier\Diagram\Renderer\Svg\SvgRenderer;
use Atelier\Diagram\Scene\CircleNode;
use Atelier\Diagram\Scene\LineNode;
use Atelier\Diagram\Scene\PathNode;
use Atelier\Diagram\Scene\RectNode;
use Atelier\Diagram\Scene\TextNode;
use Atelier\Diagram\Tests\ExampleFixtures;
use Atelier\Diagram\Theme\Theme;
use Atelier\Layout\Geometry\Rect;
use Atelier\Layout\Geometry\RectIndex;
use Atelier\Layout\Text\FontWeight;
use Atelier\Layout\Text\TextBlockMetrics;
use Atelier\Layout\Text\TextMeasurerInterface;
use Atelier\Layout\Text\TextMetrics;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(FlowchartLayoutEngine::class)]
#[CoversClass(ConnectionLabelArtist::class)]
final class FlowchartLayoutEngineTest extends TestCase
{
    use ExampleFixtures;

    public function testRendersNodesAndLabeledEdges(): void
    {
        self::loadExample('flowchart-workflow.php');

        $svg = (new SvgRenderer())->render((new FlowchartLayoutEngine())->layout(buildFlowchartWorkflow(), Theme::default()));

        $snapshot = file_get_contents(__DIR__.'/__snapshots__/flowchart-workflow.svg');
        $this->assertNotFalse($snapshot);
        $this->assertSame(trim($snapshot), trim($svg));
    }

    public function testALabelInAFilledSubgraphTakesItsFill(): void
    {
        $flowchart = (new FlowchartParser())->parse("flowchart TD\n    subgraph outer [Outer]\n      subgraph inner [Inner]\n        a -->|deep| b\n      end\n      b -->|middle| c\n    end\n    c -->|out| d\n    style outer fill:#eef\n    style inner fill:#ffd\n");
        $theme = Theme::default();
        $scene = (new FlowchartLayoutEngine())->layout($flowchart, $theme);

        $fills = [];
        $halos = array_values(array_filter($scene->nodes, static fn ($node): bool => $node instanceof RectNode && 0.96 === $node->style->opacity));
        foreach ($scene->nodes as $node) {
            if ($node instanceof TextNode && \in_array($node->text, ['deep', 'middle', 'out'], true)) {
                foreach ($halos as $halo) {
                    if ($node->x > $halo->x && $node->x < $halo->x + $halo->width && $node->y > $halo->y && $node->y < $halo->y + $halo->height) {
                        $fills[$node->text] = $halo->style->fill;
                    }
                }
            }
        }
        ksort($fills);
        $this->assertSame(['deep' => '#ffd', 'middle' => '#eef', 'out' => $theme->backgroundColor], $fills);
    }

    public function testAvoidsNodeOverlapForLargeEdgeLabels(): void
    {
        $engine = new FlowchartLayoutEngine(new class implements TextMeasurerInterface {
            public function measureLine(string $text, float $fontSize, FontWeight $weight = FontWeight::Normal): TextMetrics
            {
                return 'edge label with enough width and height to collide' === $text
                    ? new TextMetrics(80.0, 30.0, 20.0)
                    : new TextMetrics(20.0, 20.0, 14.0);
            }

            public function wrap(string $text, float $maxWidth, float $fontSize, float $lineHeight = 1.2, bool $breakWords = false, FontWeight $weight = FontWeight::Normal): TextBlockMetrics
            {
                $line = $this->measureLine($text, $fontSize, $weight);

                return new TextBlockMetrics([$text], $line->width, $line->height, $line->ascent, $line->ascent);
            }
        });

        $flowchart = (new FlowchartBuilder())
            ->direction(Direction::TopToBottom)
            ->node('A', 'Alpha')
            ->node('B', 'Beta')
            ->edge('A', 'B', 'edge label with enough width and height to collide')
            ->build();

        $scene = $engine->layout($flowchart, Theme::default());

        $rects = array_values(array_filter($scene->nodes, static fn ($node): bool => $node instanceof RectNode));
        $texts = array_values(array_filter($scene->nodes, static fn ($node): bool => $node instanceof TextNode));

        $this->assertCount(3, $rects);
        $this->assertCount(3, $texts);

        $labelRects = array_values(array_filter($rects, static fn (RectNode $rect): bool => 80.0 < $rect->width));
        $nodeRects = array_values(array_filter($rects, static fn (RectNode $rect): bool => 80.0 >= $rect->width));

        $this->assertCount(1, $labelRects);
        $this->assertCount(2, $nodeRects);

        $labelRect = new Rect($labelRects[0]->x, $labelRects[0]->y, $labelRects[0]->width, $labelRects[0]->height);
        $this->assertTrue(RectIndex::from([
            'A' => new Rect($nodeRects[0]->x, $nodeRects[0]->y, $nodeRects[0]->width, $nodeRects[0]->height),
            'B' => new Rect($nodeRects[1]->x, $nodeRects[1]->y, $nodeRects[1]->width, $nodeRects[1]->height),
        ])->isFree($labelRect));
    }

    public function testThemeCanSetMinimumFlowchartNodeSize(): void
    {
        $flowchart = (new FlowchartBuilder())
            ->direction(Direction::LeftToRight)
            ->node('A', 'A')
            ->node('B', 'B')
            ->edge('A', 'B', 'next')
            ->build();

        $theme = new Theme(
            backgroundColor: '#fff',
            nodeFillColor: '#eee',
            nodeStrokeColor: '#333',
            textColor: '#111',
            mutedTextColor: '#666',
            accentColors: ['#00f'],
            fontFamily: 'sans-serif',
            fontSize: 14.0,
            spacingUnit: 8.0,
            minNodeWidth: 100.0,
            minNodeHeight: 88.0,
        );

        $svg = (new SvgRenderer())->render((new FlowchartLayoutEngine())->layout($flowchart, $theme));

        $this->assertStringContainsString('width="100"', $svg);
        $this->assertStringContainsString('height="88"', $svg);
    }

    public function testReroutesAStraightEdgeAroundABlockingNodeLeftToRight(): void
    {
        // A->B->C lays out colinearly across three left-to-right ranks, so the
        // extra A->C edge runs straight through B and must detour into a bent
        // path instead of a straight line.
        $flowchart = (new FlowchartBuilder())
            ->direction(Direction::LeftToRight)
            ->node('A', 'A')
            ->node('B', 'B')
            ->node('C', 'C')
            ->edge('A', 'B')
            ->edge('B', 'C')
            ->edge('A', 'C')
            ->build();

        $scene = (new FlowchartLayoutEngine())->layout($flowchart, Theme::default());

        // Edges render as LineNode when straight, PathNode when bent (arrowheads
        // are always paths). Two adjacent edges stay straight; the blocked A->C
        // detours, so exactly two straight lines remain.
        $lines = array_values(array_filter($scene->nodes, static fn ($node): bool => $node instanceof LineNode));
        $this->assertCount(2, $lines, 'A->C blocked by B should detour to a path, leaving two straight edges');
    }

    public function testConnectsADiagonalEdgeAsAPath(): void
    {
        // A fans out to two siblings sharing rank 1; at least one branch is not
        // axis-aligned with A, so its connection is non-straight and drawn as a path.
        $flowchart = (new FlowchartBuilder())
            ->direction(Direction::LeftToRight)
            ->node('A', 'A')
            ->node('B', 'B')
            ->node('C', 'C')
            ->edge('A', 'B')
            ->edge('A', 'C')
            ->build();

        $scene = (new FlowchartLayoutEngine())->layout($flowchart, Theme::default());

        // At least one branch is not axis-aligned with A, so fewer than two of
        // the two edges stay straight.
        $lines = array_values(array_filter($scene->nodes, static fn ($node): bool => $node instanceof LineNode));
        $this->assertLessThan(2, \count($lines), 'a diagonal branch edge should render as a path, not a straight line');
    }

    public function testSelfLoopEdgeDoesNotAffectRanking(): void
    {
        $flowchart = (new FlowchartBuilder())
            ->direction(Direction::TopToBottom)
            ->node('A', 'A')
            ->node('B', 'B')
            ->edge('A', 'B')
            ->edge('A', 'A')
            ->build();

        $scene = (new FlowchartLayoutEngine())->layout($flowchart, Theme::default());

        $rects = array_values(array_filter($scene->nodes, static fn ($node): bool => $node instanceof RectNode));
        $this->assertCount(2, $rects, 'the self-loop must not create or displace a rank');
    }

    public function testTheTitleStaysCentredWhenALaneWidensTheDrawing(): void
    {
        // A -> C skips B, the widest node, so its channel runs beside B and
        // past every node.
        $flowchart = (new FlowchartParser())->parse("---\ntitle: T\n---\nflowchart TD\n    A --> B[A middle node wide enough to fill the canvas] --> C\n    A --> C\n");
        $engine = new FlowchartLayoutEngine();
        $scene = $engine->layout($flowchart, Theme::default());
        $arrangement = $engine->arrange($flowchart, Theme::default());

        $title = array_values(array_filter($scene->nodes, static fn ($node): bool => $node instanceof TextNode && 'T' === $node->text))[0];
        $middle = $arrangement->frames['B'];
        $this->assertGreaterThan($middle->x + $middle->width, max(array_map(static fn ($point): float => $point->x, $arrangement->connections[2]->points)));
        $this->assertGreaterThan($middle->width + 2.0 * 4.0 * Theme::default()->spacingUnit, $scene->width);
        $this->assertSame($scene->width / 2.0, $title->x);
    }

    public function testNodeLabelsBreakAtNewlinesAndWrapAtMermaidsWidth(): void
    {
        $flowchart = Diagram::fromMermaid("flowchart TD\n A[\"one<br/>two\"] --> B[This node has a really long label that should wrap at about two hundred pixels]\n A --> C((one<br>two))\n subgraph S [Group<br/>two lines]\n  C\n end")->getModel();
        $this->assertInstanceOf(Flowchart::class, $flowchart);
        $theme = Theme::default();
        $scene = (new FlowchartLayoutEngine())->layout($flowchart, $theme);
        $texts = self::texts($scene);

        $this->assertContains('one', $texts);
        $this->assertContains('two', $texts);
        $this->assertContains('Group', $texts);
        $this->assertContains('two lines', $texts);
        $this->assertNotContains("one\ntwo", $texts);

        $this->assertContains('This node has a really long', $texts);
        $rects = array_values(array_filter($scene->nodes, static fn ($node): bool => $node instanceof RectNode && 4.0 === $node->cornerRadius));
        $widest = max(array_map(static fn (RectNode $rect): float => $rect->width, $rects));
        $this->assertLessThanOrEqual(30.0 * $theme->spacingUnit, $widest);

        $circle = array_values(array_filter($scene->nodes, static fn ($node): bool => $node instanceof CircleNode))[0];
        $this->assertGreaterThan(2.0 * 1.4 * $theme->fontSize, 2.0 * $circle->r);
    }

    public function testALongDiamondWrapsAndStaysOfBoundedAspect(): void
    {
        $flowchart = Diagram::fromMermaid("flowchart TD\n A{Is the request authorised by the gateway and the upstream service?} --> B{ok?}")->getModel();
        $this->assertInstanceOf(Flowchart::class, $flowchart);
        $scene = (new FlowchartLayoutEngine())->layout($flowchart, Theme::default());

        $diamonds = array_values(array_filter($scene->nodes, static fn ($node): bool => $node instanceof PathNode && 3 === substr_count($node->data, 'L')));
        $this->assertCount(2, $diamonds);
        foreach ($diamonds as $diamond) {
            preg_match_all('/-?\d+(?:\.\d+)?/', $diamond->data, $numbers);
            $values = array_map(floatval(...), $numbers[0]);
            // M top, L right, L bottom, L left.
            $width = $values[2] - $values[6];
            $height = $values[5] - $values[1];
            $this->assertLessThanOrEqual(2.4 + 1e-6, $width / $height);
        }
        $this->assertContains('Is the request', self::texts($scene));
    }

    /**
     * @return list<string>
     */
    private static function texts(\Atelier\Diagram\Scene\Scene $scene): array
    {
        return array_values(array_map(static fn (TextNode $node): string => $node->text, array_filter($scene->nodes, static fn ($node): bool => $node instanceof TextNode)));
    }
}
