<?php

declare(strict_types=1);

namespace Atelier\Diagram\Tests\Layout\C4;

use Atelier\Diagram\C4\C4DiagramBuilder;
use Atelier\Diagram\Layout\C4\C4LayoutEngine;
use Atelier\Diagram\Model\LineStyle;
use Atelier\Diagram\Scene\PathNode;
use Atelier\Diagram\Scene\RectNode;
use Atelier\Diagram\Scene\TextNode;
use Atelier\Diagram\Tests\Layout\Support\SceneGeometry;
use Atelier\Diagram\Theme\Theme;
use Atelier\Layout\Geometry\Rect;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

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
        $this->assertTextNodeExists($scene->nodes, 'System Boundary: Shop Platform');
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

        $title = self::textFrame($scene, 'System Boundary: Internet Banking');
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
}
