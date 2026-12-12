<?php

declare(strict_types=1);

namespace Atelier\Diagram\Tests\Layout\Journey;

use Atelier\Diagram\Diagram;
use Atelier\Diagram\Journey\JourneyActor;
use Atelier\Diagram\Journey\JourneyDiagram;
use Atelier\Diagram\Journey\JourneyDiagramBuilder;
use Atelier\Diagram\Journey\JourneySection;
use Atelier\Diagram\Journey\JourneyTask;
use Atelier\Diagram\Layout\Journey\JourneyLayoutEngine;
use Atelier\Diagram\Layout\Support\ThemeTextMeasurer;
use Atelier\Diagram\Model\LineStyle;
use Atelier\Diagram\Renderer\Svg\SvgRenderer;
use Atelier\Diagram\Scene\CircleNode;
use Atelier\Diagram\Scene\LineNode;
use Atelier\Diagram\Scene\PathNode;
use Atelier\Diagram\Scene\RectNode;
use Atelier\Diagram\Scene\Scene;
use Atelier\Diagram\Scene\TextNode;
use Atelier\Diagram\Tests\Support\SceneText;
use Atelier\Diagram\Theme\Theme;
use Atelier\Layout\Text\FontWeight;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(JourneyLayoutEngine::class)]
#[CoversClass(JourneyDiagramBuilder::class)]
#[CoversClass(JourneyDiagram::class)]
#[CoversClass(JourneySection::class)]
#[CoversClass(JourneyTask::class)]
#[CoversClass(JourneyActor::class)]
final class JourneyLayoutEngineTest extends TestCase
{
    public function testRendersJourneyDiagramToSvg(): void
    {
        $diagram = (new JourneyDiagramBuilder())
            ->title('Checkout experience')
            ->section('Browse')
            ->task('Open product page', 5, ['Customer'])
            ->section('Payment')
            ->task('Enter card', 3, ['Customer', 'PSP'])
            ->build();

        $svg = (new SvgRenderer())->render((new JourneyLayoutEngine())->layout($diagram, Theme::default()));

        $this->assertStringContainsString('Checkout experience', $svg);
        $this->assertStringContainsString('Browse', $svg);
        $this->assertStringContainsString('Open product page', $svg);
        $this->assertStringContainsString('Customer + PSP', $svg);
    }

    public function testEachFaceSitsAsHighAsItsScoreAndSmilesOrFrownsWithIt(): void
    {
        $builder = (new JourneyDiagramBuilder())->section('Spectrum');
        foreach ([3, 1, 5, 2, 4] as $score) {
            $builder->task('Step '.$score, $score, ['Customer']);
        }
        $theme = Theme::default();
        $scene = (new JourneyLayoutEngine())->layout($builder->build(), $theme);

        $faces = array_values(array_filter($scene->nodes, static fn ($node): bool => $node instanceof CircleNode && $node->r > $theme->spacingUnit));
        $this->assertCount(5, $faces);
        $heights = [];
        foreach ($faces as $index => $face) {
            $heights[[3, 1, 5, 2, 4][$index]] = $face->cy;
        }
        ksort($heights);
        for ($score = 2; $score <= 5; ++$score) {
            $this->assertLessThan($heights[$score - 1], $heights[$score], 'A better score sits higher.');
        }

        // A straight mouth at 3; the others bend down into a smile above 3, up into a frown below.
        $mouths = array_values(array_filter($scene->nodes, static fn ($node): bool => $node instanceof PathNode));
        $this->assertCount(4, $mouths);
        $this->assertSame([1, 0, 1, 0], array_map(static fn (PathNode $mouth): int => (int) explode(' ', $mouth->data)[8], $mouths));
        $this->assertCount(1, array_filter($scene->nodes, static fn ($node): bool => $node instanceof LineNode && LineStyle::Solid === $node->style->lineStyle));
        $this->assertCount(5, array_filter($scene->nodes, static fn ($node): bool => $node instanceof LineNode && LineStyle::Dashed === $node->style->lineStyle));
    }

    public function testCardsShareOneRowUnderSectionHeadersThatSpanTheirTasks(): void
    {
        $scene = $this->scene("journey\n    section Discover\n      See an ad: 3: Customer\n      Click through: 4: Customer\n    section Buy\n      Add to cart: 4: Customer\n      Confirm: 2: Customer\n      Track parcel: 3: Customer\n", Theme::default());
        $cards = $this->cards($scene);
        $headers = array_values(array_filter($scene->nodes, static fn ($node): bool => $node instanceof RectNode && null === $node->style->stroke && $node->height > 3.0 * Theme::default()->spacingUnit));

        $this->assertCount(5, $cards);
        $this->assertCount(1, array_unique(array_map(static fn (RectNode $card): float => $card->y, $cards)));
        $this->assertCount(1, array_unique(array_map(static fn (RectNode $card): float => $card->width, $cards)));
        $this->assertCount(2, $headers);
        $this->assertSame([$cards[0]->x, $cards[1]->x + $cards[1]->width], [$headers[0]->x, $headers[0]->x + $headers[0]->width]);
        $this->assertSame([$cards[2]->x, $cards[4]->x + $cards[4]->width], [$headers[1]->x, $headers[1]->x + $headers[1]->width]);
        $this->assertNotSame($cards[0]->style->stroke, $cards[2]->style->stroke, 'Each section has its color.');
    }

    public function testTaskAndActorTextStayInsideTheirCardAndApart(): void
    {
        $theme = Theme::default();
        $scene = $this->scene("journey\n    section Buy\n      Add to cart: 4: Customer\n      Enter shipping address and payment details on a small screen: 1: Customer, Support agent, Payment provider, Fraud check service\n      Confirm: 2: Customer\n      Receive confirmation e-mail: 5: Customer, Mailer\n      Track parcel: 3: Customer, Carrier\n", $theme);
        $card = $this->cards($scene)[1];
        $task = array_values(array_filter($scene->nodes, static fn ($node): bool => $node instanceof TextNode && FontWeight::Bold === $node->style->fontWeight && $node->x > $card->x && $node->x < $card->x + $card->width && \strlen($node->text) > 1));
        $actors = array_values(array_filter($scene->nodes, static fn ($node): bool => $node instanceof TextNode && $theme->mutedTextColor === $node->style->fill && $node->x > $card->x && $node->x < $card->x + $card->width));

        $this->assertGreaterThan(1, \count($actors));
        foreach ([...$task, ...$actors] as $line) {
            [$left, $right] = SceneText::span($line, $theme);
            $this->assertGreaterThan($card->x, $left, $line->text);
            $this->assertLessThan($card->x + $card->width, $right, $line->text);
            $this->assertLessThan($card->y + $card->height, $line->y + 0.3 * $line->style->fontSize, $line->text.' stays above the bottom edge.');
        }
        $this->assertLessThan($actors[0]->y - $actors[0]->style->fontSize, $task[\count($task) - 1]->y, 'The task text ends above the actors.');
    }

    public function testATitleWiderThanTheTasksWidensTheCanvas(): void
    {
        foreach ([Theme::default(), Theme::blueprint()] as $theme) {
            $scene = $this->scene("journey\n    title Quarterly roadmap review for the platform engineering organisation, including infrastructure, developer experience and security\n    section A\n      One: 3: Me\n", $theme);

            $this->assertSame([], SceneText::cropped($scene, $theme));
        }
    }

    private function scene(string $source, Theme $theme): Scene
    {
        $diagram = Diagram::fromMermaid($source)->getModel();
        \assert($diagram instanceof JourneyDiagram);

        return (new JourneyLayoutEngine(ThemeTextMeasurer::for($theme)))->layout($diagram, $theme);
    }

    /**
     * @return list<RectNode>
     */
    private function cards(Scene $scene): array
    {
        return array_values(array_filter($scene->nodes, static fn ($node): bool => $node instanceof RectNode && null !== $node->style->stroke));
    }
}
