<?php

declare(strict_types=1);

namespace Atelier\Diagram\Tests\Layout\Timeline;

use Atelier\Diagram\Diagram;
use Atelier\Diagram\Layout\Support\ThemeTextMeasurer;
use Atelier\Diagram\Layout\Timeline\TimelineLayoutEngine;
use Atelier\Diagram\Parser\TimelineDiagramParser;
use Atelier\Diagram\Renderer\Markdown\TimelineDiagramSerializer;
use Atelier\Diagram\Renderer\Svg\SvgRenderer;
use Atelier\Diagram\Scene\CircleNode;
use Atelier\Diagram\Scene\RectNode;
use Atelier\Diagram\Scene\Scene;
use Atelier\Diagram\Scene\Style\TextAnchor;
use Atelier\Diagram\Scene\TextNode;
use Atelier\Diagram\Theme\Theme;
use Atelier\Diagram\Timeline\TimelineDiagram;
use Atelier\Diagram\Timeline\TimelineDiagramBuilder;
use Atelier\Diagram\Timeline\TimelineEvent;
use Atelier\Diagram\Timeline\TimelineSection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(TimelineLayoutEngine::class)]
#[CoversClass(TimelineDiagram::class)]
#[CoversClass(TimelineDiagramBuilder::class)]
#[CoversClass(TimelineSection::class)]
#[CoversClass(TimelineEvent::class)]
#[CoversClass(TimelineDiagramParser::class)]
#[CoversClass(TimelineDiagramSerializer::class)]
final class TimelineLayoutEngineTest extends TestCase
{
    public function testDateTextOnAccentPillFollowsTheme(): void
    {
        $theme = Theme::dark();
        $diagram = (new TimelineDiagramBuilder())
            ->section('Discovery')
            ->event('Research', 'Jan')
            ->build();

        $scene = (new TimelineLayoutEngine())->layout($diagram, $theme);

        $texts = array_values(array_filter($scene->nodes, static fn ($node): bool => $node instanceof TextNode));
        $this->assertEmpty(array_filter($texts, static fn (TextNode $node): bool => '#ffffff' === $node->style->fill));
        $dates = array_values(array_filter($texts, static fn (TextNode $node): bool => 'Jan' === $node->text));
        $this->assertNotEmpty($dates);
        $this->assertSame($theme->backgroundColor, $dates[0]->style->fill);
    }

    public function testRendersTimelineToSvg(): void
    {
        $diagram = (new TimelineDiagramBuilder())
            ->title('Product launch')
            ->section('Discovery')
            ->event('Research complete', '2026-01')
            ->event('Prototype review', '2026-02')
            ->section('Build')
            ->event('Public launch', '2026-06')
            ->build();

        $svg = (new SvgRenderer())->render((new TimelineLayoutEngine())->layout($diagram, Theme::default()));

        $this->assertStringContainsString('Product launch', $svg);
        $this->assertStringContainsString('Discovery', $svg);
        $this->assertStringContainsString('Research complete', $svg);
        $this->assertStringContainsString('2026-06', $svg);
    }

    public function testEventLabelsBreakAtNewlinesWrapAndGrowTheCards(): void
    {
        $diagram = Diagram::fromMermaid("timeline\n    Industry 1.0 : Machinery, Water power, Steam <br>power\n    Industry 2.0 : Electricity, Internal combustion engine, Mass production, Assembly lines")->getModel();
        $this->assertInstanceOf(TimelineDiagram::class, $diagram);
        $theme = Theme::default();
        $scene = (new TimelineLayoutEngine())->layout($diagram, $theme);
        $texts = array_values(array_map(static fn (TextNode $node): string => $node->text, array_filter($scene->nodes, static fn ($node): bool => $node instanceof TextNode)));

        $this->assertContains('power', $texts);
        $this->assertNotContains('Steam <br>power', $texts);
        $cards = array_values(array_filter($scene->nodes, static fn ($node): bool => $node instanceof RectNode && 6.0 === $node->cornerRadius));
        $this->assertCount(2, $cards);
        $this->assertLessThanOrEqual(29.0 * $theme->spacingUnit, $cards[0]->width);
        $this->assertGreaterThan(8.4 * $theme->spacingUnit, $cards[0]->height);
    }

    public function testATitleWiderThanTheTimelineWidensTheCanvas(): void
    {
        foreach ([Theme::default(), Theme::blueprint()] as $theme) {
            $scene = $this->scene("timeline\n    title Quarterly roadmap review for the platform engineering organisation, including infrastructure, developer experience and security\n    2024 : One\n", $theme);

            $this->assertTextInsideTheCanvas($scene, $theme);
        }
    }

    public function testTheEventsOfOnePeriodShareOneDotOneDateAndOneCard(): void
    {
        $scene = $this->scene("timeline\n    2002 : LinkedIn\n    2004 : Facebook\n         : Google\n    2005 : YouTube\n", Theme::default());
        $cards = $this->cards($scene);
        $facebook = $this->text($scene, 'Facebook');
        $google = $this->text($scene, 'Google');

        $this->assertCount(3, array_filter($scene->nodes, static fn ($node): bool => $node instanceof CircleNode));
        $this->assertCount(1, array_filter($scene->nodes, static fn ($node): bool => $node instanceof TextNode && '2004' === $node->text));
        $this->assertCount(3, $cards);
        $this->assertSame($facebook->x, $google->x);
        $this->assertGreaterThan($facebook->y, $google->y);
        $this->assertGreaterThan($google->y, $cards[1]->y + $cards[1]->height, 'Both events sit in the card of their period.');
        $this->assertLessThan($facebook->y, $cards[1]->y);
    }

    public function testEachCardIsAsWideAsItsOwnText(): void
    {
        $scene = $this->scene("timeline\n    2002 : Short\n    2004 : A much longer event label that wraps on two lines\n", Theme::default());
        [$short, $long] = $this->cards($scene);

        $this->assertSame(17.0 * Theme::default()->spacingUnit, $short->width);
        $this->assertGreaterThan($short->width, $long->width);
        $this->assertGreaterThan($short->height, $long->height);
    }

    public function testSectionsAndPeriodsBreakAtBrAsMermaidDoes(): void
    {
        $source = "timeline\n    section Early<br>days\n        2002<br>spring : LinkedIn\n";
        $diagram = Diagram::fromMermaid($source)->getModel();
        $this->assertInstanceOf(TimelineDiagram::class, $diagram);
        $scene = (new TimelineLayoutEngine())->layout($diagram, Theme::default());
        $texts = array_map(static fn (TextNode $node): string => $node->text, array_values(array_filter($scene->nodes, static fn ($node): bool => $node instanceof TextNode)));

        $this->assertSame("Early\ndays", $diagram->sections[0]->title);
        $this->assertSame("2002\nspring", $diagram->sections[0]->events[0]->date);
        $this->assertSame(['Early', 'days', '2002', 'spring', 'LinkedIn'], $texts);
        $this->assertSame($source, Diagram::of($diagram)->toMermaid());
        $this->assertSame(TextAnchor::End, $this->text($scene, 'days')->style->anchor);
    }

    private function scene(string $source, Theme $theme): Scene
    {
        $diagram = Diagram::fromMermaid($source)->getModel();
        \assert($diagram instanceof TimelineDiagram);

        return (new TimelineLayoutEngine(ThemeTextMeasurer::for($theme)))->layout($diagram, $theme);
    }

    /**
     * @return list<RectNode>
     */
    private function cards(Scene $scene): array
    {
        return array_values(array_filter($scene->nodes, static fn ($node): bool => $node instanceof RectNode && 6.0 === $node->cornerRadius));
    }

    private function text(Scene $scene, string $text): TextNode
    {
        foreach ($scene->nodes as $node) {
            if ($node instanceof TextNode && $node->text === $text) {
                return $node;
            }
        }
        $this->fail('No text '.$text);
    }

    private function assertTextInsideTheCanvas(Scene $scene, Theme $theme): void
    {
        $measurer = ThemeTextMeasurer::for($theme);
        foreach ($scene->nodes as $node) {
            if (!$node instanceof TextNode) {
                continue;
            }
            $width = $measurer->measureLine($node->text, $node->style->fontSize, $node->style->fontWeight)->width;
            $left = match ($node->style->anchor) {
                TextAnchor::Start => $node->x,
                TextAnchor::Middle => $node->x - $width / 2.0,
                TextAnchor::End => $node->x - $width,
            };
            $this->assertGreaterThanOrEqual(0.0, $left, $node->text);
            $this->assertLessThanOrEqual($scene->width, $left + $width, $node->text);
        }
    }
}
