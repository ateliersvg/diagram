<?php

declare(strict_types=1);

namespace Atelier\Diagram\Tests\Layout\C4;

use Atelier\Diagram\C4\C4BoundaryKind;
use Atelier\Diagram\C4\C4DiagramBuilder;
use Atelier\Diagram\Layout\C4\C4LayoutEngine;
use Atelier\Diagram\Model\LineStyle;
use Atelier\Diagram\Parser\C4DiagramParser;
use Atelier\Diagram\Renderer\Markdown\C4DiagramSerializer;
use Atelier\Diagram\Scene\PathNode;
use Atelier\Diagram\Scene\RectNode;
use Atelier\Diagram\Scene\TextNode;
use Atelier\Diagram\Tests\Layout\Support\SceneGeometry;
use Atelier\Diagram\Theme\Theme;
use Atelier\Layout\Geometry\Rect;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(C4BoundaryKind::class)]
#[CoversClass(C4LayoutEngine::class)]
final class C4LayoutEngineTest extends TestCase
{
    use SceneGeometry;

    public function testLaysOutBoundariesExternalElementsStereotypesAndRelationshipLabels(): void
    {
        $diagram = (new C4DiagramBuilder())
            ->containerView()
            ->title('Shop platform')
            ->person('buyer', 'Buyer', 'Places orders')
            ->externalPerson('auditor', 'Auditor')
            ->system('shop', 'Shop')
            ->externalSystem('stripe', 'Stripe')
            ->externalContainer('cache', 'Cache', 'Redis')
            ->externalComponent('legacy', 'Legacy adapter', 'PHP')
            ->boundary('platform', 'Shop Platform')
                ->container('web', 'Web App', 'Symfony')
                ->database('db', 'Orders DB', 'PostgreSQL')
                ->component('api', 'API', 'PHP')
                ->componentDatabase('projection', 'Projection DB', 'SQLite')
            ->endBoundary()
            ->relationship('buyer', 'web', 'uses')
            ->relationship('web', 'api', 'submits checkout', 'HTTPS')
            ->relationship('api', 'db', 'writes')
            ->relationship('api', 'stripe', 'charges card')
            ->build();

        $scene = (new C4LayoutEngine())->layout($diagram, Theme::default());

        $this->assertGreaterThan(0.0, $scene->width);
        $this->assertGreaterThan(0.0, $scene->height);
        $this->assertNotEmpty(array_filter($scene->nodes, static fn ($node): bool => $node instanceof PathNode));
        $this->assertTextNodeExists($scene->nodes, 'Shop Platform');
        $this->assertTextNodeExists($scene->nodes, '[SYSTEM]');
        $this->assertTextNodeExists($scene->nodes, '[Person]');
        $this->assertTextNodeExists($scene->nodes, '[External Person]');
        $this->assertTextNodeExists($scene->nodes, '[Software System]');
        $this->assertTextNodeExists($scene->nodes, '[External System]');
        $this->assertTextNodeExists($scene->nodes, '[External Container: Redis]');
        $this->assertTextNodeExists($scene->nodes, '[External Component: PHP]');
        $this->assertTextNodeExists($scene->nodes, '[Container: Symfony]');
        $this->assertTextNodeExists($scene->nodes, '[Database: PostgreSQL]');
        $this->assertTextNodeExists($scene->nodes, '[Component: PHP]');
        $this->assertTextNodeExists($scene->nodes, '[Component DB: SQLite]');
        $this->assertTextNodeExists($scene->nodes, 'submits checkout /');
        $this->assertNotEmpty(array_filter($scene->nodes, static fn ($node): bool => $node instanceof RectNode && LineStyle::Dashed === $node->style->lineStyle));
    }

    public function testKeepsCompactSpacingWhenThereAreNoRelationships(): void
    {
        $diagram = (new C4DiagramBuilder())
            ->contextView()
            ->system('app', 'Application')
            ->build();

        $scene = (new C4LayoutEngine())->layout($diagram, Theme::default());

        $this->assertSame(560.0, $scene->width);
        $this->assertTextNodeExists($scene->nodes, '[Software System]');
        $this->assertTextNodeExists($scene->nodes, 'Application');
    }

    public function testBoundaryAndElementColorsFollowTheme(): void
    {
        $theme = Theme::dark();
        $accent = $theme->accentColors[0];
        $diagram = (new C4DiagramBuilder())
            ->containerView()
            ->person('buyer', 'Buyer')
            ->externalSystem('stripe', 'Stripe')
            ->boundary('shop', 'Shop')
                ->container('web', 'Web App', 'Symfony')
                ->database('db', 'Orders DB', 'PostgreSQL')
            ->endBoundary()
            ->relationship('buyer', 'web', 'uses')
            ->build();

        $scene = (new C4LayoutEngine())->layout($diagram, $theme);

        $rects = array_values(array_filter($scene->nodes, static fn ($node): bool => $node instanceof RectNode));
        $this->assertEmpty(array_filter($rects, static fn (RectNode $node): bool => '#0369a1' === $node->style->stroke));
        $lightFills = ['#f8fafc', '#dbeafe', '#e0f2fe', '#eff6ff', '#fef9c3'];
        $this->assertEmpty(array_filter($rects, static fn (RectNode $node): bool => \in_array($node->style->fill, $lightFills, true)));
        $this->assertNotEmpty(array_filter($rects, static fn (RectNode $node): bool => $accent === $node->style->stroke && LineStyle::Dashed === $node->style->lineStyle));
        $this->assertNotEmpty(array_filter($rects, static fn (RectNode $node): bool => $theme->nodeFillColor === $node->style->fill));
    }

    public function testAccentColorsThatAreNotSixDigitHexFillElementsWithTheThemeNodeFill(): void
    {
        $diagram = (new C4DiagramBuilder())
            ->person('buyer', 'Buyer')
            ->build();

        $scene = (new C4LayoutEngine())->layout($diagram, new Theme(
            backgroundColor: '#ffffff',
            nodeFillColor: '#f8fafc',
            nodeStrokeColor: '#334155',
            textColor: '#1e293b',
            mutedTextColor: '#64748b',
            accentColors: ['rebeccapurple'],
            fontFamily: 'Helvetica, Arial, sans-serif',
            fontSize: 14.0,
            spacingUnit: 8.0,
        ));

        $boxes = array_values(array_filter($scene->nodes, static fn ($node): bool => $node instanceof RectNode && 'rebeccapurple' === $node->style->stroke));
        $this->assertCount(1, $boxes);
        $this->assertSame('#f8fafc', $boxes[0]->style->fill);
    }

    public function testRelationshipsGoAroundElementsAndTheirLabelsKeepOffElementsAndTitles(): void
    {
        // Mermaid's container sample: before, edges ran through Mobile App,
        // Web Application and Database, and labels sat on their titles.
        $diagram = (new C4DiagramBuilder())
            ->externalSystem('email', 'E-Mail System', 'The internal Microsoft Exchange system')
            ->person('customer', 'Customer', 'A customer of the bank')
            ->boundary('c1', 'Internet Banking')
                ->container('spa', 'Single-Page App', 'JavaScript, Angular')
                ->container('mobile', 'Mobile App', 'C#, Xamarin')
                ->container('web', 'Web Application', 'Java, Spring MVC')
                ->database('db', 'Database', 'SQL Database')
                ->container('api', 'API Application', 'Java, Docker Container')
            ->endBoundary()
            ->externalSystem('bank', 'Mainframe Banking System')
            ->relationship('customer', 'web', 'Uses', 'HTTPS')
            ->relationship('customer', 'spa', 'Uses', 'HTTPS')
            ->relationship('customer', 'mobile', 'Uses')
            ->relationship('web', 'spa', 'Delivers')
            ->relationship('spa', 'api', 'Uses', 'async, JSON/HTTPS')
            ->relationship('mobile', 'api', 'Uses', 'async, JSON/HTTPS')
            ->relationship('api', 'db', 'Reads from and writes to', 'sync, JDBC')
            ->relationship('email', 'customer', 'Sends e-mails to')
            ->relationship('api', 'email', 'Sends e-mails using', 'sync, SMTP')
            ->relationship('api', 'bank', 'Uses', 'sync/async, XML/HTTPS')
            ->build();
        $theme = Theme::default();
        $scene = (new C4LayoutEngine())->layout($diagram, $theme);

        $boxes = array_map(static fn (string $label): Rect => self::boxOf($scene, $label), ['E-Mail System', 'Customer', 'Single-Page App', 'Mobile App', 'Web Application', 'Database', 'API Application', 'Mainframe Banking System']);
        $edges = self::paths($scene->nodes, $theme->edgeColor);
        $this->assertCount(10, $edges);
        self::assertPathsClearOf($edges, $boxes);

        $title = self::textFrame($scene, 'Internet Banking');
        foreach ($scene->nodes as $node) {
            if ($node instanceof TextNode && str_contains($node->text, '/') || $node instanceof TextNode && \in_array($node->text, ['Uses', 'Delivers', 'Sends e-mails to'], true)) {
                $label = self::boxOf($scene, $node->text);
                self::assertClearOf($label, [...$boxes, $title]);
            }
        }
    }

    public function testElementsRankAlongTheirRelationshipsPersonsFirst(): void
    {
        $diagram = (new C4DiagramBuilder())
            ->externalSystem('stripe', 'Stripe')
            ->person('buyer', 'Buyer')
            ->externalSystem('warehouse', 'Warehouse')
            ->relationship('buyer', 'stripe', 'charges card')
            ->relationship('buyer', 'warehouse', 'creates shipment')
            ->relationship('stripe', 'buyer', 'sends receipts')
            ->build();

        $scene = (new C4LayoutEngine())->layout($diagram, Theme::default());
        $buyer = self::boxOf($scene, 'Buyer');
        $stripe = self::boxOf($scene, 'Stripe');
        $warehouse = self::boxOf($scene, 'Warehouse');

        $this->assertLessThan($stripe->y, $buyer->y + $buyer->height);
        $this->assertSame($stripe->y, $warehouse->y);
    }

    /**
     * @param list<object> $nodes
     */
    private function assertTextNodeExists(array $nodes, string $text): void
    {
        $this->assertNotEmpty(
            array_filter($nodes, static fn ($node): bool => $node instanceof TextNode && $text === $node->text),
            \sprintf('Expected text node "%s".', $text),
        );
    }

    public function testABoundaryShowsItsLabelThenItsKindAsMermaidDoes(): void
    {
        $diagram = (new C4DiagramParser())->parse("C4Context\n    System_Boundary(s, \"Shop\") {\n        System(a, \"A\")\n    }\n    Container_Boundary(c, \"Core\") {\n        Container(b, \"B\")\n    }\n    Boundary(g, \"Group\") {\n        System(d, \"D\")\n    }\n");
        $scene = (new C4LayoutEngine())->layout($diagram, Theme::default());

        foreach (['Shop' => '[SYSTEM]', 'Core' => '[CONTAINER]', 'Group' => '[system]'] as $label => $type) {
            $title = self::textFrame($scene, $label);
            $kind = self::textFrame($scene, $type);
            $this->assertEqualsWithDelta($title->x, $kind->x, 0.01, "{$type} lines up under {$label}");
            $this->assertGreaterThanOrEqual($title->bottom(), $kind->y, "{$type} sits under {$label}");
        }
        $this->assertSame([C4BoundaryKind::System, C4BoundaryKind::Container, C4BoundaryKind::Generic], array_map(static fn ($boundary) => $boundary->kind, $diagram->boundaries));
        $this->assertStringContainsString('    Container_Boundary(c, "Core") {', (new C4DiagramSerializer())->serialize($diagram));
        $this->assertStringContainsString('    Boundary(g, "Group") {', (new C4DiagramSerializer())->serialize($diagram));
    }

    /**
     * Mermaid's C4 renderer breaks every text at <br>: the element grows to
     * hold its lines, each inside it and under the one before, and the
     * Mermaid written back keeps the breaks.
     */
    public function testTextsBreakAtBrAndTheirBoxesHoldEveryLine(): void
    {
        $source = "C4Context\n    Boundary(b0, \"Bank<br/>boundary\") {\n        Person(customerD, \"Banking Customer D\", \"A customer of the bank, <br/> with personal bank accounts.\")\n    }\n    System_Ext(core, \"Mainframe<br>Banking\", \"Stores the core banking information <BR /> about customers.\")\n    Rel(customerD, core, \"Uses<br/>daily\", \"XML<br/>HTTPS\")\n";
        $diagram = (new C4DiagramParser())->parse($source);
        $scene = (new C4LayoutEngine())->layout($diagram, Theme::default());

        foreach ($scene->nodes as $node) {
            if ($node instanceof TextNode) {
                $this->assertStringNotContainsStringIgnoringCase('<br', $node->text);
            }
        }
        foreach ([['A customer of the bank,', 'with personal bank accounts.'], ['Mainframe', 'Banking'], ['Stores the core banking information', 'about customers.']] as [$first, $second]) {
            $box = self::boxOf($scene, $first);
            $above = self::textFrame($scene, $first);
            $below = self::textFrame($scene, $second);
            $this->assertGreaterThanOrEqual($above->bottom() - 0.01, $below->y, "{$second} sits under {$first}");
            foreach ([$above, $below] as $line) {
                $this->assertGreaterThanOrEqual($box->x, $line->x);
                $this->assertLessThanOrEqual($box->right(), $line->right());
                $this->assertGreaterThan($box->y, $line->y);
                $this->assertLessThan($box->bottom(), $line->bottom());
            }
        }
        $this->assertGreaterThan(self::textFrame($scene, 'Bank')->bottom() - 0.01, self::textFrame($scene, 'boundary')->y);
        $this->assertGreaterThanOrEqual(self::textFrame($scene, 'boundary')->bottom() - 0.01, self::textFrame($scene, '[system]')->y);
        $this->assertTextNodeExists($scene->nodes, 'Uses');
        $this->assertTextNodeExists($scene->nodes, 'daily / XML');

        $mermaid = (new C4DiagramSerializer())->serialize($diagram);
        $this->assertStringContainsString('Person(customerD, "Banking Customer D", "A customer of the bank,<br/>with personal bank accounts.")', $mermaid);
        $this->assertStringContainsString('Rel(customerD, core, "Uses<br/>daily", "XML<br/>HTTPS")', $mermaid);
        $this->assertSame($mermaid, (new C4DiagramSerializer())->serialize((new C4DiagramParser())->parse($mermaid)));
    }

    public function testALabelInABoundaryTakesTheBoundarysFill(): void
    {
        $diagram = (new C4DiagramParser())->parse("C4Container\n    Person(u, \"User\")\n    Container_Boundary(c, \"Core\") {\n        Container(a, \"A\")\n        Container(b, \"B\")\n    }\n    System_Ext(e, \"Mail\")\n    Rel(u, a, \"uses\")\n    Rel(u, e, \"outside\")\n    Rel(a, b, \"inside\")\n");
        $theme = Theme::default()->withNodeFillColor('#fafaf0');
        $scene = (new C4LayoutEngine())->layout($diagram, $theme);

        $halos = [];
        foreach ($scene->nodes as $node) {
            if ($node instanceof RectNode && 0.96 === $node->style->opacity) {
                foreach (['outside', 'inside'] as $label) {
                    $text = self::textFrame($scene, $label);
                    if ($text->x >= $node->x && $text->right() <= $node->x + $node->width) {
                        $halos[$label] = $node->style->fill;
                    }
                }
            }
        }
        $this->assertSame(['outside' => $theme->backgroundColor, 'inside' => '#fafaf0'], $halos);
    }

    /**
     * A relationship's label keeps off the dashed frame of a boundary, as
     * it keeps off the elements.
     */
    /**
     * @return iterable<string, array{0: string, 1: list<string>}>
     */
    public static function provideLabelsBesideBoundaries(): iterable
    {
        yield 'room beside the frame' => ["C4Container\n  System_Boundary(b0, \"Boundary 0\") {\n    Container(e0, \"Element e0\")\n    Container(e1, \"Element e1\")\n    Container(e2, \"Element e2\")\n  }\n  Person(p3, \"Person p3\")\n  Person(p4, \"Person p4\")\n  Person(p5, \"Person p5\")\n  Rel(p3, p4, \"uses\")\n  Rel(e0, e1, \"sends data to\")\n  Rel(p5, e1, \"reads from\")\n  Rel(e0, p4, \"reads from\")\n  Rel(e2, e1, \"sends data to\")\n", ['uses', 'sends data to', 'reads from']];
        // Nowhere free for the label to the provider: it covers an edge
        // rather than the frame.
        yield 'nowhere free' => ["C4Container\n  Person(user, \"User\", \"Uses the app\")\n  Container_Boundary(app, \"Application\") {\n    Container(web, \"Web App\", \"PHP, Symfony\", \"Serves pages<br>and the API\")\n    Container(spa, \"SPA\", \"TypeScript\", \"Single page<br>application\")\n    ContainerDb(db, \"Database\", \"PostgreSQL\", \"Holds user<br>data and<br>orders\")\n    Container(worker, \"Worker\", \"PHP\", \"Async jobs\")\n  }\n  System_Ext(pay, \"Payment provider\", \"Takes money\")\n  Rel(user, spa, \"Uses\", \"HTTPS\")\n  Rel(spa, web, \"Calls API\", \"JSON/HTTPS\")\n  Rel(web, db, \"Reads from and writes to\", \"SQL\")\n  Rel(web, worker, \"Publishes\")\n  Rel(worker, db, \"Updates\")\n  Rel(web, pay, \"Charges cards<br>through\", \"HTTPS\")\n  Rel(pay, web, \"Webhooks\")\n  Rel(user, pay, \"Pays\")\n", ['Charges cards', 'Webhooks', 'Publishes', 'Pays']];
    }

    /**
     * @param list<string> $labels
     */
    #[DataProvider('provideLabelsBesideBoundaries')]
    public function testALabelKeepsOffTheFrameOfABoundary(string $source, array $labels): void
    {
        $theme = Theme::default();
        $diagram = (new C4DiagramParser())->parse($source);
        $scene = (new C4LayoutEngine())->layout($diagram, $theme);

        $frame = array_values(array_filter($scene->nodes, static fn ($node): bool => $node instanceof RectNode && LineStyle::Dashed === $node->style->lineStyle && $theme->nodeFillColor === $node->style->fill))[0];
        $border = [
            new Rect($frame->x, $frame->y, $frame->width, 0.0),
            new Rect($frame->x, $frame->y + $frame->height, $frame->width, 0.0),
            new Rect($frame->x, $frame->y, 0.0, $frame->height),
            new Rect($frame->x + $frame->width, $frame->y, 0.0, $frame->height),
        ];
        foreach ($labels as $label) {
            $halo = self::boxOf($scene, $label);
            foreach ($border as $side) {
                $this->assertFalse($side->x < $halo->x + $halo->width && $side->x + $side->width > $halo->x && $side->y < $halo->y + $halo->height && $side->y + $side->height > $halo->y, \sprintf('The label "%s" sits on the boundary\'s frame.', $label));
            }
        }
    }

    public function testTwoArrowsCloseTogetherCrossTheHeaderThroughOneGap(): void
    {
        $theme = Theme::default();
        $diagram = (new C4DiagramParser())->parse("C4Context\n  Person(a, \"Alice\", \"First person\")\n  Person(b, \"Bob\", \"Second person\")\n  Person(c, \"Carol\", \"Third\")\n  System_Boundary(sys, \"Our system with a long boundary name\") {\n    System(s1, \"Front\", \"Front door\")\n    System(s2, \"Back\", \"Back office\")\n  }\n  Rel(a, s1, \"Uses daily\")\n  Rel(b, s1, \"Uses weekly\")\n  Rel(c, s2, \"Administers\")\n  Rel(a, s2, \"Reports to\")\n");
        $scene = (new C4LayoutEngine())->layout($diagram, $theme);

        $band = array_values(array_filter($scene->nodes, static fn ($node): bool => $node instanceof RectNode && null === $node->style->stroke && 0.16 === $node->style->opacity));
        // Two gaps, each for a pair of arrows: three pieces, none a sliver.
        $this->assertCount(3, $band);
        foreach ($band as $piece) {
            $this->assertGreaterThanOrEqual(1.5 * $theme->spacingUnit, $piece->width);
        }
    }

    /**
     * The header band stops beside an arrow that crosses it, and the title
     * keeps clear of the arrow.
     */
    public function testAnArrowCrossesABoundaryHeaderThroughAGapClearOfTheTitle(): void
    {
        $theme = Theme::default();
        $su = $theme->spacingUnit;
        $diagram = (new C4DiagramParser())->parse("C4Container\n    System_Boundary(shop, \"Shop Platform\") {\n        Container(web, \"Web App\", \"Symfony\", \"Checkout UI\")\n    }\n    Person(buyer, \"Buyer\", \"Places and tracks orders\")\n    Rel(buyer, web, \"orders\", \"HTTPS\")\n");
        $scene = (new C4LayoutEngine())->layout($diagram, $theme);

        $band = array_values(array_filter($scene->nodes, static fn ($node): bool => $node instanceof RectNode && null === $node->style->stroke && 0.16 === $node->style->opacity));
        $this->assertCount(2, $band);
        $arrow = array_values(array_filter(self::paths($scene->nodes, $theme->edgeColor), static fn (PathNode $path): bool => \count(self::pathPoints($path)) > 3))[0];
        $points = self::pathPoints($arrow);
        $x = $points[\count($points) - 1][0];
        foreach ($band as $piece) {
            $this->assertFalse($piece->x < $x && $x < $piece->x + $piece->width, 'The header band runs under the arrow.');
        }
        $title = self::textFrame($scene, 'Shop Platform');
        $this->assertGreaterThanOrEqual(1.25 * $su, min(abs($title->x - $x), abs($title->x + $title->width - $x)));
    }
}
