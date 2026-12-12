<?php

declare(strict_types=1);

namespace Atelier\Diagram\Tests\Layout\Architecture;

use Atelier\Diagram\Architecture\ArchitectureDiagram;
use Atelier\Diagram\Architecture\ArchitectureDiagramBuilder;
use Atelier\Diagram\Layout\Architecture\ArchitectureLayoutEngine;
use Atelier\Diagram\Parser\MermaidParser;
use Atelier\Diagram\Scene\LineNode;
use Atelier\Diagram\Scene\PathNode;
use Atelier\Diagram\Scene\RectNode;
use Atelier\Diagram\Scene\Scene;
use Atelier\Diagram\Scene\TextNode;
use Atelier\Diagram\Theme\Theme;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ArchitectureLayoutEngine::class)]
final class ArchitectureLayoutEngineTest extends TestCase
{
    public function testLaysOutGroupsNodesAndRelationships(): void
    {
        $diagram = (new ArchitectureDiagramBuilder())
            ->title('Checkout platform')
            ->group('Web', 'Web tier')
            ->component('App', 'Frontend app', 'Web')
            ->component('Api', 'Checkout API', 'Web')
            ->group('Data', 'Data tier')
            ->database('Orders', 'Orders DB', 'Data')
            ->relationship('App', 'Api', 'calls')
            ->relationship('Api', 'Orders', 'writes')
            ->build();

        $scene = (new ArchitectureLayoutEngine())->layout($diagram, Theme::default());

        $this->assertGreaterThan(0.0, $scene->width);
        $this->assertGreaterThan(0.0, $scene->height);
        $this->assertGreaterThanOrEqual(7, \count(array_filter($scene->nodes, static fn ($node): bool => $node instanceof RectNode)));
        $this->assertNotEmpty(array_filter($scene->nodes, static fn ($node): bool => $node instanceof PathNode));
        $this->assertNotEmpty(array_filter($scene->nodes, static fn ($node): bool => $node instanceof TextNode && 'Checkout platform' === $node->text));
        $this->assertNotEmpty(array_filter($scene->nodes, static fn ($node): bool => $node instanceof TextNode && 'Frontend app' === $node->text));
        $this->assertNotEmpty(array_filter($scene->nodes, static fn ($node): bool => $node instanceof TextNode && 'writes' === $node->text));
    }

    public function testCyclesAccentColorsWhenThemeProvidesAShortPalette(): void
    {
        $diagram = (new ArchitectureDiagramBuilder())
            ->group('Platform')
            ->person('Customer', 'Customer', 'Platform')
            ->system('Store', 'Store', 'Platform')
            ->container('Web', 'Web app', 'Platform')
            ->component('Api', 'API', 'Platform')
            ->database('Orders', 'Orders DB', 'Platform')
            ->queue('Events', 'Events', 'Platform')
            ->external('Stripe', 'Stripe', 'Platform')
            ->build();

        $theme = new Theme(
            backgroundColor: '#fff',
            nodeFillColor: '#f8fafc',
            nodeStrokeColor: '#111827',
            textColor: '#111827',
            mutedTextColor: '#6b7280',
            accentColors: ['#2563eb'],
            fontFamily: 'Helvetica, Arial, sans-serif',
            fontSize: 14.0,
            spacingUnit: 8.0,
        );

        $scene = (new ArchitectureLayoutEngine())->layout($diagram, $theme);

        $this->assertGreaterThan(0.0, $scene->width);
        $this->assertNotEmpty(array_filter($scene->nodes, static fn ($node): bool => $node instanceof TextNode && 'Orders DB' === $node->text));
        $this->assertNotEmpty(array_filter($scene->nodes, static fn ($node): bool => $node instanceof TextNode && 'Events' === $node->text));
    }

    public function testAnUnlabelledRelationshipDrawsOnlyItsArrow(): void
    {
        $diagram = (new ArchitectureDiagramBuilder())
            ->component('App', 'Frontend app')
            ->component('Api', 'Checkout API')
            ->relationship('App', 'Api')
            ->build();

        $scene = (new ArchitectureLayoutEngine())->layout($diagram, Theme::default());
        $texts = array_map(static fn (TextNode $node): string => $node->text, array_values(array_filter($scene->nodes, static fn ($node): bool => $node instanceof TextNode)));

        $this->assertSame(['COMPONENT', 'Frontend app', 'COMPONENT', 'Checkout API'], $texts);
        $this->assertNotEmpty(array_filter($scene->nodes, static fn ($node): bool => $node instanceof LineNode || $node instanceof PathNode));
    }

    public function testAccentColorsThatAreNotSixDigitHexFillNodesWithTheThemeNodeFill(): void
    {
        $diagram = (new ArchitectureDiagramBuilder())
            ->person('Customer', 'Customer')
            ->build();
        $theme = new Theme(
            backgroundColor: '#fff',
            nodeFillColor: '#f8fafc',
            nodeStrokeColor: '#111827',
            textColor: '#111827',
            mutedTextColor: '#6b7280',
            accentColors: ['rebeccapurple'],
            fontFamily: 'Helvetica, Arial, sans-serif',
            fontSize: 14.0,
            spacingUnit: 8.0,
        );

        $scene = (new ArchitectureLayoutEngine())->layout($diagram, $theme);

        $boxes = array_values(array_filter($scene->nodes, static fn ($node): bool => $node instanceof RectNode && 'rebeccapurple' === $node->style->stroke));
        $this->assertCount(1, $boxes);
        $this->assertSame('#f8fafc', $boxes[0]->style->fill);
    }

    public function testGroupPanelsBadgesAndNodeFillsFollowTheme(): void
    {
        $theme = Theme::dark();
        $diagram = (new ArchitectureDiagramBuilder())
            ->group('Web', 'Web tier')
            ->person('Customer', 'Customer', 'Web')
            ->database('Orders', 'Orders DB', 'Web')
            ->external('Stripe', 'Stripe', 'Web')
            ->build();

        $scene = (new ArchitectureLayoutEngine())->layout($diagram, $theme);

        $rects = array_values(array_filter($scene->nodes, static fn ($node): bool => $node instanceof RectNode));
        $lightFills = ['#f8fafc', '#eff6ff', '#f0fdf4', '#fff7ed', '#faf5ff', '#ecfeff'];
        $this->assertEmpty(array_filter($rects, static fn (RectNode $node): bool => \in_array($node->style->fill, $lightFills, true)));
        $this->assertNotEmpty(array_filter($rects, static fn (RectNode $node): bool => $theme->nodeFillColor === $node->style->fill));

        $badges = array_values(array_filter($scene->nodes, static fn ($node): bool => $node instanceof TextNode && 'PERSON' === $node->text));
        $this->assertNotEmpty($badges);
        $this->assertSame($theme->backgroundColor, $badges[0]->style->fill);
    }

    public function testAServiceOfNoGroupHasNoFrame(): void
    {
        $diagram = (new ArchitectureDiagramBuilder())
            ->group('Web', 'Web tier')
            ->component('App', 'Frontend app', 'Web')
            ->component('Loose', 'Standalone service')
            ->build();

        $scene = (new ArchitectureLayoutEngine())->layout($diagram, Theme::default());

        $this->assertSame([], array_filter($scene->nodes, static fn ($node): bool => $node instanceof TextNode && 'Ungrouped' === $node->text));
        // One frame for the group, its header band and rail, the two services and their badges.
        $this->assertCount(7, array_filter($scene->nodes, static fn ($node): bool => $node instanceof RectNode));
        $this->assertNotEmpty(array_filter($scene->nodes, static fn ($node): bool => $node instanceof TextNode && 'Standalone service' === $node->text));
    }

    public function testKindBadgeAndNodeLabelUseSeparateVerticalBands(): void
    {
        $diagram = (new ArchitectureDiagramBuilder())
            ->component('App', 'Frontend app')
            ->build();

        $scene = (new ArchitectureLayoutEngine())->layout($diagram, Theme::default());
        $texts = array_values(array_filter($scene->nodes, static fn ($node): bool => $node instanceof TextNode));
        $badge = array_values(array_filter($texts, static fn (TextNode $node): bool => 'COMPONENT' === $node->text))[0];
        $label = array_values(array_filter($texts, static fn (TextNode $node): bool => 'Frontend app' === $node->text))[0];

        $this->assertGreaterThan(22.0, $label->y - $badge->y);
    }

    private const string CHECKOUT = <<<'MERMAID'
        architecture-beta
            group api(cloud)[API tier]
            service db(database)[Orders DB] in api
            service app(server)[App] in api
            service u(user)[Buyer]
            service q(queue)[Jobs]
            service ext(internet)[Stripe]
            u:R --> L:app
            app:B -[reads, writes]-> T:db
            app:R -- L:q
            ext:L <-- R:app
        MERMAID;

    private const string WEB_TIER = <<<'MERMAID'
        architecture-beta
            group web(cloud)[Web tier]
            service lb(internet)[Load balancer]
            service web1(server)[Web 1] in web
            service web2(server)[Web 2] in web
            service web3(server)[Web 3] in web
            service cache(database)[Cache]
            lb:B --> T:web1
            lb:B --> T:web2
            lb:B --> T:web3
            web1:R -- L:cache
        MERMAID;

    private const string ROUND = <<<'MERMAID'
        architecture-beta
            service a[A]
            service b[B]
            service c[C]
            a:R -- L:b
            b:R -- L:c
            a:B -[under]- B:c
            a:B -- B:c
        MERMAID;

    private const string CROWDED = <<<'MERMAID'
        architecture-beta
            service s0[S0]
            service s1[S1]
            service s2[S2]
            s0:B -[lbl0]- R:s1
            s1:R -[lbl1]- L:s2
            s2:T -[lbl2]- R:s1
            s1:R -[lbl3]- T:s2
        MERMAID;

    public function testPlacesTheServicesAsTheirEdgeSidesSay(): void
    {
        $boxes = self::boxes(self::scene(self::WEB_TIER));

        foreach (['Web 1', 'Web 2', 'Web 3'] as $web) {
            $this->assertGreaterThan($boxes['Load balancer'][3], $boxes[$web][1], $web.' sits below the load balancer.');
        }
        $this->assertEqualsWithDelta($boxes['Web 1'][1], $boxes['Web 3'][1], 0.01);
        $this->assertGreaterThan($boxes['Web 1'][2], $boxes['Cache'][0]);

        $boxes = self::boxes(self::scene(self::CHECKOUT));
        $this->assertGreaterThan($boxes['Buyer'][2], $boxes['App'][0]);
        $this->assertGreaterThan($boxes['App'][3], $boxes['Orders DB'][1]);
        $this->assertGreaterThan($boxes['App'][2], $boxes['Jobs'][0]);
        $this->assertGreaterThan($boxes['App'][2], $boxes['Stripe'][0]);
    }

    public function testDrawsTheArrowheadsAnEdgeIsWrittenWith(): void
    {
        $scene = self::scene(self::CHECKOUT);
        $boxes = self::boxes($scene);
        $tips = [];
        foreach ($scene->nodes as $node) {
            if ($node instanceof PathNode && str_ends_with($node->data, 'Z')) {
                preg_match('/^M (-?[\d.]+) (-?[\d.]+)/', $node->data, $tip);
                foreach ($boxes as $name => [$left, $top, $right, $bottom]) {
                    if ((float) $tip[1] >= $left - 0.5 && (float) $tip[1] <= $right + 0.5 && (float) $tip[2] >= $top - 0.5 && (float) $tip[2] <= $bottom + 0.5) {
                        $tips[] = $name;
                    }
                }
            }
        }
        sort($tips);

        // --> at App and at the database, <-- at Stripe, none for -- to Jobs.
        $this->assertSame(['App', 'Orders DB', 'Stripe'], $tips);
    }

    public function testAnEdgePassesThroughNoOtherService(): void
    {
        foreach ([self::CHECKOUT, self::WEB_TIER, self::ROUND, self::CROWDED] as $source) {
            $scene = self::scene($source);
            $boxes = self::boxes($scene);
            foreach ($scene->nodes as $node) {
                $points = match (true) {
                    $node instanceof LineNode => [[$node->x1, $node->y1], [$node->x2, $node->y2]],
                    $node instanceof PathNode && !str_ends_with($node->data, 'Z') => array_map(static fn (array $match): array => [(float) $match[1], (float) $match[2]], self::pairs($node->data)),
                    default => [],
                };
                for ($i = 1; $i < \count($points); ++$i) {
                    foreach ($boxes as $name => [$left, $top, $right, $bottom]) {
                        for ($t = 0.05; $t < 0.96; $t += 0.05) {
                            $x = $points[$i - 1][0] + $t * ($points[$i][0] - $points[$i - 1][0]);
                            $y = $points[$i - 1][1] + $t * ($points[$i][1] - $points[$i - 1][1]);
                            $this->assertFalse($x > $left + 1.0 && $x < $right - 1.0 && $y > $top + 1.0 && $y < $bottom - 1.0, \sprintf('An edge runs through "%s".', $name));
                        }
                    }
                }
            }
        }
    }

    private const string CHECKOUT_PLATFORM = <<<'MERMAID'
        architecture-beta
            group Users[Users]
            service Customer(user)[Customer] in Users
            group Web[Web tier]
            service App[Frontend app] in Web
            service Api[Checkout API] in Web
            service Events(queue)[Domain events] in Web
            group Data[Data tier]
            service Orders(database)[Orders DB] in Data
            service _Ledger(database)[Ledger DB] in Data
            service Stripe(internet)[Payment provider]
            Customer:R -[uses]-> L:App
            App:R -[calls]-> L:Api
            Api:R -[writes]-> L:Orders
            Api:B -[publishes]-> T:Events
            Api:T -[charges]-> B:Stripe
            Events:R -[feeds]-> L:_Ledger
        MERMAID;

    public function testServicesLineUpAcrossTheirGroupsAsMermaidPlacesThem(): void
    {
        $scene = self::scene(self::CHECKOUT_PLATFORM);
        $boxes = self::boxes($scene);
        $middle = static fn (array $box): array => [($box[0] + $box[2]) / 2.0, ($box[1] + $box[3]) / 2.0];

        // One grid for all: an edge between groups runs straight, as in Mermaid's spatial map.
        $this->assertEqualsWithDelta($middle($boxes['Customer'])[1], $middle($boxes['Frontend app'])[1], 0.01);
        $this->assertEqualsWithDelta($middle($boxes['Checkout API'])[1], $middle($boxes['Orders DB'])[1], 0.01);
        $this->assertEqualsWithDelta($middle($boxes['Checkout API'])[0], $middle($boxes['Payment provider'])[0], 0.01);
        $this->assertEqualsWithDelta($middle($boxes['Domain events'])[1], $middle($boxes['Ledger DB'])[1], 0.01);
        $this->assertEqualsWithDelta($middle($boxes['Orders DB'])[0], $middle($boxes['Ledger DB'])[0], 0.01);
        // Every edge is one straight line, none a bent path.
        $this->assertCount(6, array_filter($scene->nodes, static fn ($node): bool => $node instanceof LineNode && 1.5 === $node->style->strokeWidth));
        $this->assertCount(0, array_filter($scene->nodes, static fn ($node): bool => $node instanceof PathNode && !str_ends_with($node->data, 'Z')));
    }

    public function testALabelKeepsOffTheServicesAndTheFrameOutlines(): void
    {
        $scene = self::scene(self::CHECKOUT_PLATFORM);
        $boxes = self::boxes($scene);
        $frames = array_values(array_filter($scene->nodes, static fn ($node): bool => $node instanceof RectNode && 6.0 === $node->cornerRadius && 0.92 === $node->style->opacity));
        $halos = array_values(array_filter($scene->nodes, static fn ($node): bool => $node instanceof RectNode && 0.96 === $node->style->opacity));
        $this->assertCount(3, $frames);
        $this->assertCount(6, $halos);

        foreach ($halos as $halo) {
            [$left, $top, $right, $bottom] = [$halo->x, $halo->y, $halo->x + $halo->width, $halo->y + $halo->height];
            foreach ($boxes as $name => $box) {
                $this->assertFalse($left < $box[2] && $right > $box[0] && $top < $box[3] && $bottom > $box[1], \sprintf('A label covers "%s".', $name));
            }
            foreach ($frames as $frame) {
                $inside = $left >= $frame->x && $right <= $frame->x + $frame->width && $top >= $frame->y + 26.0 && $bottom <= $frame->y + $frame->height;
                $outside = $right <= $frame->x || $left >= $frame->x + $frame->width || $bottom <= $frame->y || $top >= $frame->y + $frame->height;
                $this->assertTrue($inside || $outside, 'A label sits on a frame outline.');
            }
        }
    }

    public function testLabelsCrowdedOffTheirLinesStillKeepOffTheServices(): void
    {
        $scene = self::scene(<<<'MERMAID'
            architecture-beta
                service s0[S0]
                service s1[S1]
                service s2[S2]
                service s3[S3]
                s3:L -[lbl1]- R:s0
                s2:L -[lbl3]- L:s3
                s0:T -[lbl4]- R:s3
                s3:B -[lbl5]- B:s0
            MERMAID);
        $boxes = self::boxes($scene);
        $halos = array_values(array_filter($scene->nodes, static fn ($node): bool => $node instanceof RectNode && 0.96 === $node->style->opacity));

        $this->assertCount(4, $halos);
        foreach ($halos as $halo) {
            foreach ($boxes as $name => $box) {
                $this->assertFalse($halo->x < $box[2] && $halo->x + $halo->width > $box[0] && $halo->y < $box[3] && $halo->y + $halo->height > $box[1], \sprintf('A label covers "%s".', $name));
            }
            $this->assertGreaterThanOrEqual(0.0, $halo->x);
            $this->assertLessThanOrEqual($scene->width, $halo->x + $halo->width);
        }
    }

    public function testServicesNoEdgePlacesPackIntoANearSquareBlock(): void
    {
        $builder = new ArchitectureDiagramBuilder();
        for ($i = 1; $i <= 9; ++$i) {
            $builder->component('s'.$i, 'Service '.$i);
        }
        $boxes = self::boxes((new ArchitectureLayoutEngine())->layout($builder->build(), Theme::default()));
        $left = min(array_column($boxes, 0));
        $right = max(array_column($boxes, 2));
        $top = min(array_column($boxes, 1));
        $bottom = max(array_column($boxes, 3));

        $this->assertCount(9, $boxes);
        $this->assertLessThan(3.0, ($right - $left) / ($bottom - $top));
    }

    public function testAnEdgeWithoutSidesRunsRightToLeftAsItIsWritten(): void
    {
        $diagram = (new ArchitectureDiagramBuilder())->component('a', 'A')->component('b', 'B')->component('c', 'C')->relationship('a', 'b')->relationship('a', 'c')->build();
        $scene = (new ArchitectureLayoutEngine())->layout($diagram, Theme::default());
        $boxes = self::boxes($scene);
        $lines = array_values(array_filter($scene->nodes, static fn ($node): bool => $node instanceof LineNode || ($node instanceof PathNode && !str_ends_with($node->data, 'Z'))));

        // As in Mermaid the last edge on a side pair takes the cell right of a, the other the nearest free one; both leave a by its right side.
        $this->assertGreaterThan($boxes['A'][2], $boxes['B'][0]);
        $this->assertGreaterThan($boxes['A'][2], $boxes['C'][0]);
        $this->assertEqualsWithDelta($boxes['A'][1], $boxes['C'][1], 0.01);
        $this->assertCount(2, $lines);
        foreach ($lines as $line) {
            $start = $line instanceof LineNode ? $line->x1 : (float) self::pairs($line->data)[0][1];
            $this->assertEqualsWithDelta($boxes['A'][2], $start, 0.01);
        }
    }

    private static function scene(string $source): Scene
    {
        $diagram = (new MermaidParser())->parse($source);
        self::assertInstanceOf(ArchitectureDiagram::class, $diagram);

        return (new ArchitectureLayoutEngine())->layout($diagram, Theme::default());
    }

    /**
     * @return list<array{string, string, string}>
     */
    private static function pairs(string $data): array
    {
        preg_match_all('/(-?\d+(?:\.\d+)?) (-?\d+(?:\.\d+)?)/', $data, $matches, \PREG_SET_ORDER);

        return $matches;
    }

    /**
     * Each service's box, left, top, right and bottom, by its label.
     *
     * @return array<string, array{float, float, float, float}>
     */
    private static function boxes(Scene $scene): array
    {
        $boxes = [];
        $nodes = $scene->nodes;
        foreach ($nodes as $index => $node) {
            $label = $nodes[$index + 3] ?? null;
            if ($node instanceof RectNode && 5.0 === $node->cornerRadius && $label instanceof TextNode) {
                $boxes[$label->text] = [$node->x, $node->y, $node->x + $node->width, $node->y + $node->height];
            }
        }

        return $boxes;
    }
}
