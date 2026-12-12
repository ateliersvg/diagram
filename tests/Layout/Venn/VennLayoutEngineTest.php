<?php

declare(strict_types=1);

namespace Atelier\Diagram\Tests\Layout\Venn;

use Atelier\Diagram\Layout\Support\ThemeTextMeasurer;
use Atelier\Diagram\Layout\Venn\VennLayoutEngine;
use Atelier\Diagram\Renderer\Svg\SvgRenderer;
use Atelier\Diagram\Scene\CircleNode;
use Atelier\Diagram\Scene\Scene;
use Atelier\Diagram\Scene\TextNode;
use Atelier\Diagram\Tests\ExampleFixtures;
use Atelier\Diagram\Tests\Support\SceneText;
use Atelier\Diagram\Theme\Theme;
use Atelier\Diagram\Venn\VennDiagram;
use Atelier\Diagram\Venn\VennDiagramBuilder;
use Atelier\Diagram\Venn\VennSet;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * End-to-end snapshot: builder -> layout -> SvgRenderer against the frozen
 * reference artifacts reviewed in examples/output/. Builder validation and
 * layout edge cases are deliberately untested until part 3.3.
 */
#[CoversClass(VennLayoutEngine::class)]
#[CoversClass(VennDiagram::class)]
#[CoversClass(VennDiagramBuilder::class)]
#[CoversClass(VennSet::class)]
final class VennLayoutEngineTest extends TestCase
{
    use ExampleFixtures;

    public function testLayoutMatchesFrozenSnapshots(): void
    {
        self::loadExample('venn-diagrams.php');

        $engine = new VennLayoutEngine();
        $renderer = new SvgRenderer();
        $theme = Theme::default();

        foreach (['venn-2.svg' => buildVenn2(), 'venn-3.svg' => buildVenn3()] as $file => $diagram) {
            $svg = $renderer->render($engine->layout($diagram, $theme));

            $snapshot = file_get_contents(__DIR__.'/__snapshots__/'.$file);
            $this->assertNotFalse($snapshot);
            $this->assertSame(trim($snapshot), trim($svg), $file);
        }
    }

    public function testTargetCanvasPaddingStrokeAndWrappedLabels(): void
    {
        $diagram = (new VennDiagramBuilder())
            ->set('Long Alpha Label')
            ->set('Long Beta Label')
            ->regionLabel('AB', 'Shared capability label')
            ->targetSize(200, 400)
            ->paddingPercent(4)
            ->innerPaddingPercent(4)
            ->circleStrokeWidth(10)
            ->build();

        $scene = (new VennLayoutEngine())->layout($diagram, Theme::default());

        $this->assertSame(200.0, $scene->width);
        $this->assertSame(400.0, $scene->height);

        // The outlines, drawn over the translucent fills, carry the stroke.
        $circles = array_values(array_filter($scene->nodes, static fn ($node): bool => $node instanceof CircleNode && null === $node->style->fill));
        $this->assertCount(2, $circles);
        foreach ($circles as $circle) {
            \assert($circle instanceof CircleNode);
            $this->assertSame(10.0, $circle->style->strokeWidth);
            $this->assertSame(Theme::default()->nodeStrokeColor, $circle->style->stroke, 'A width set by the user outlines in the theme stroke colour.');
            $this->assertGreaterThanOrEqual(8.0, $circle->cx - $circle->r);
            $this->assertLessThanOrEqual(192.0, $circle->cx + $circle->r);
            $this->assertGreaterThanOrEqual(16.0, $circle->cy - $circle->r);
            $this->assertLessThanOrEqual(384.0, $circle->cy + $circle->r);
        }

        $texts = array_values(array_filter($scene->nodes, static fn ($node): bool => $node instanceof TextNode));
        $this->assertGreaterThan(3, \count($texts));
        $this->assertNotEmpty(array_filter($texts, static fn (TextNode $node): bool => str_contains($node->text, 'Shared') || str_contains($node->text, 'capability')));
    }

    public function testTargetCanvasPlacesTheThirdSetCentredBelowTheFirstTwo(): void
    {
        $diagram = (new VennDiagramBuilder())
            ->set('Alpha')
            ->set('Beta')
            ->set('Gamma')
            ->regionLabel('ABC', 'Core')
            ->targetSize(300, 300)
            ->build();

        $scene = (new VennLayoutEngine())->layout($diagram, Theme::default());

        $circles = array_values(array_filter($scene->nodes, static fn ($node): bool => $node instanceof CircleNode && null !== $node->style->fill));
        $this->assertCount(3, $circles);
        [$a, $b, $c] = $circles;
        \assert($a instanceof CircleNode && $b instanceof CircleNode && $c instanceof CircleNode);
        $this->assertSame($a->cy, $b->cy);
        $this->assertEqualsWithDelta(150.0, $c->cx, 1e-9);
        $this->assertEqualsWithDelta(150.0, ($a->cx + $b->cx) / 2.0, 1e-9);
        $this->assertGreaterThan($a->cy, $c->cy);
        $this->assertNotEmpty(array_filter($scene->nodes, static fn ($node): bool => $node instanceof TextNode && 'Core' === $node->text));
    }

    public function testSetNamesOnAFixedCanvasSitOutsideTheCirclesClearOfEveryOtherText(): void
    {
        foreach ([Theme::default(), Theme::blueprint()] as $theme) {
            $diagram = (new VennDiagramBuilder())
                ->set('Frontend')
                ->set('Backend')
                ->set('DevOps')
                ->regionLabel('A', 'CSS')
                ->regionLabel('B', 'SQL')
                ->regionLabel('C', 'Terraform')
                ->regionLabel('AB', 'HTTP')
                ->regionLabel('AC', 'CDN')
                ->regionLabel('BC', 'Docker')
                ->regionLabel('ABC', 'Full stack')
                ->targetSize(700, 520)
                ->build();
            $scene = (new VennLayoutEngine(ThemeTextMeasurer::for($theme)))->layout($diagram, $theme);
            $circles = $this->circles($scene);

            $this->assertSame([], SceneText::cropped($scene, $theme));
            foreach (['Frontend', 'Backend', 'DevOps'] as $name) {
                [$left, $top, $right, $bottom] = $this->box($scene, $theme, $name);
                foreach ($circles as $circle) {
                    $x = max($left, min($circle->cx, $right));
                    $y = max($top, min($circle->cy, $bottom));
                    $this->assertGreaterThan($circle->r, hypot($x - $circle->cx, $y - $circle->cy), $name.' overlaps a circle');
                }
            }
            $this->assertNoTextOverlaps($scene, $theme);
        }
    }

    public function testCardinalitiesAreWrittenUnderTheSetNames(): void
    {
        $diagram = (new VennDiagramBuilder())->set('Alpha', 42)->set('Beta', 1200)->set('Gamma')->build();
        $theme = Theme::default();
        $scene = (new VennLayoutEngine())->layout($diagram, $theme);

        $alpha = $this->text($scene, 'Alpha');
        $count = $this->text($scene, '(42)');
        $this->assertSame($alpha->x, $count->x);
        $this->assertGreaterThan($alpha->y, $count->y);
        $this->assertSame($theme->mutedTextColor, $count->style->fill);
        $this->assertSame('(1200)', $this->text($scene, '(1200)')->text);
        $this->assertNoTextOverlaps($scene, $theme);
    }

    public function testTwoLongSetNamesEachTakeTheOuterSideOfTheirCircle(): void
    {
        $theme = Theme::default();
        $diagram = (new VennDiagramBuilder())
            ->set('Customer relationship management platforms', 120)
            ->set('Enterprise resource planning suites', 80)
            ->regionLabel('A', 'Leads and opportunities')
            ->regionLabel('AB', 'Contacts')
            ->regionLabel('B', 'Invoices and stock')
            ->build();
        $scene = (new VennLayoutEngine())->layout($diagram, $theme);
        [$a] = $this->circles($scene);
        $names = array_values(array_filter($scene->nodes, static fn ($node): bool => $node instanceof TextNode && $node->style->fill === $theme->textColor && $node->y < $a->cy - $a->r));

        $this->assertLessThanOrEqual(5, \count($names), 'Each name wraps over two or three lines, not one word a line.');
        $this->assertNoTextOverlaps($scene, $theme);
    }

    public function testTheBandAboveTheCirclesIsAsDeepAsTheNamesInIt(): void
    {
        $theme = Theme::default();
        $scene = (new VennLayoutEngine())->layout((new VennDiagramBuilder())->set('Alpha')->set('Beta')->build(), $theme);
        [$a] = $this->circles($scene);
        [, $top] = $this->box($scene, $theme, 'Alpha');

        $this->assertEqualsWithDelta(3.0 * $theme->spacingUnit, $top, 0.5 * $theme->spacingUnit, 'The name starts at the margin.');
        $this->assertLessThanOrEqual(1.5 * $theme->spacingUnit + $theme->fontSize * 0.5, $a->cy - $a->r - $this->text($scene, 'Alpha')->y);
    }

    /**
     * @return list<CircleNode>
     */
    private function circles(Scene $scene): array
    {
        return array_values(array_filter($scene->nodes, static fn ($node): bool => $node instanceof CircleNode && null !== $node->style->fill));
    }

    private function text(Scene $scene, string $text): TextNode
    {
        foreach ($scene->nodes as $node) {
            if ($node instanceof TextNode && $text === $node->text) {
                return $node;
            }
        }
        $this->fail('No text '.$text);
    }

    /**
     * @return array{float, float, float, float}
     */
    private function box(Scene $scene, Theme $theme, string $text): array
    {
        return $this->bounds($this->text($scene, $text), $theme);
    }

    /**
     * Left, top, right and bottom of a text node, as the layouts measure it.
     *
     * @return array{float, float, float, float}
     */
    private function bounds(TextNode $node, Theme $theme): array
    {
        [$left, $right] = SceneText::span($node, $theme);

        // The glyphs, not the line box: region labels set their lines closer than a line box.
        return [$left, $node->y - 0.75 * $node->style->fontSize, $right, $node->y + 0.25 * $node->style->fontSize];
    }

    private function assertNoTextOverlaps(Scene $scene, Theme $theme): void
    {
        $texts = array_values(array_filter($scene->nodes, static fn ($node): bool => $node instanceof TextNode));
        foreach ($texts as $i => $first) {
            foreach (\array_slice($texts, $i + 1) as $second) {
                [$l1, $t1, $r1, $b1] = $this->bounds($first, $theme);
                [$l2, $t2, $r2, $b2] = $this->bounds($second, $theme);
                $this->assertFalse($l1 < $r2 - 0.01 && $l2 < $r1 - 0.01 && $t1 < $b2 - 0.01 && $t2 < $b1 - 0.01, $first->text.' overlaps '.$second->text);
            }
        }
    }
}
