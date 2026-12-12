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
use Atelier\Layout\Text\FontWeight;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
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
     * @return iterable<string, array{float, float, int, string}>
     */
    public static function smallCanvases(): iterable
    {
        yield '300 by 80' => [300.0, 80.0, 3, 'Beta'];
        yield '200 by 60' => [200.0, 60.0, 3, 'Beta'];
        yield '200 by 120, a long name' => [200.0, 120.0, 3, 'A very long name for the second set of things'];
        yield '400 by 100' => [400.0, 100.0, 3, 'Beta'];
        yield '60 by 30' => [60.0, 30.0, 2, 'Beta'];
        yield 'no room at all' => [10.0, 10.0, 3, 'Beta'];
    }

    #[DataProvider('smallCanvases')]
    public function testASmallFixedCanvasKeepsItsCirclesAndDropsTheNamesBeforeThem(float $width, float $height, int $sets, string $second): void
    {
        $theme = Theme::default();
        $builder = (new VennDiagramBuilder())->set('Alpha', 120)->set($second, 80);
        if (3 === $sets) {
            $builder->set('Gamma', 40);
        }
        $diagram = $builder->regionLabel('AB', 'Shared')->targetSize($width, $height)->build();

        $scene = (new VennLayoutEngine())->layout($diagram, $theme);

        // Without names the circles take the whole canvas; with them, at least half of it.
        $roomy = min($width / 3.2, $height / (3 === $sets ? 2.0 + 0.6 * sqrt(3.0) : 2.0));
        foreach ($this->circles($scene) as $circle) {
            $this->assertGreaterThanOrEqual(0.5 * $roomy - 0.01, $circle->r);
            $this->assertGreaterThanOrEqual(-0.01, $circle->cx - $circle->r);
            $this->assertLessThanOrEqual($width + 0.01, $circle->cx + $circle->r);
            $this->assertGreaterThanOrEqual(-0.01, $circle->cy - $circle->r);
            $this->assertLessThanOrEqual($height + 0.01, $circle->cy + $circle->r);
        }
        foreach ($scene->nodes as $node) {
            if ($node instanceof TextNode && FontWeight::Bold === $node->style->fontWeight) {
                [$left, $top, $right, $bottom] = $this->bounds($node, $theme);
                $this->assertGreaterThanOrEqual($theme->spacingUnit - 0.01, $left, $node->text);
                $this->assertLessThanOrEqual($width - $theme->spacingUnit + 0.01, $right, $node->text);
                $this->assertGreaterThanOrEqual(0.0, $top, $node->text);
                $this->assertLessThanOrEqual($height, $bottom, $node->text);
            }
        }
    }

    public function testAFixedCanvasWritesTheNamesSmallerAndWithoutCardinalityBeforeDroppingThem(): void
    {
        $theme = Theme::default();
        $scene = (new VennLayoutEngine())->layout((new VennDiagramBuilder())->set('Alpha', 120)->set('Beta', 80)->set('Gamma', 40)->targetSize(400, 100)->build(), $theme);

        $alpha = $this->text($scene, 'Alpha');
        $this->assertLessThan($theme->fontSize, $alpha->style->fontSize);
        $this->assertNull(SceneText::find($scene, '(120)'));
    }

    public function testAFixedCanvasPaddedAwayEntirelyDrawsCirclesOfNoSize(): void
    {
        $diagram = (new VennDiagramBuilder())->set('Alpha')->set('Beta')->set('Gamma')->regionLabel('ABC', 'All')->targetSize(200, 200)->paddingPercent(50)->build();

        $scene = (new VennLayoutEngine())->layout($diagram, Theme::default());

        foreach ($this->circles($scene) as $circle) {
            $this->assertSame(0.0, $circle->r);
            $this->assertSame([100.0, 100.0], [$circle->cx, $circle->cy]);
        }
    }

    /**
     * @return iterable<string, array{VennDiagramBuilder}>
     */
    public static function labelledDiagrams(): iterable
    {
        $skills = static fn (): VennDiagramBuilder => (new VennDiagramBuilder())->set('Frontend', 42)->set('Backend', 35)->set('DevOps', 12)
            ->regionLabel('A', 'CSS')->regionLabel('B', 'SQL')->regionLabel('C', 'Terraform')
            ->regionLabel('AB', 'HTTP')->regionLabel('AC', 'CDN')->regionLabel('BC', 'Docker')->regionLabel('ABC', 'Full stack');
        $billing = static fn (): VennDiagramBuilder => (new VennDiagramBuilder())->set('Sales')->set('Finance')->set('Support')
            ->regionLabel('A', 'Leads')->regionLabel('B', 'Ledgers')->regionLabel('C', 'Tickets')
            ->regionLabel('AB', 'Billing data shared between both')->regionLabel('AC', 'Accounts')->regionLabel('BC', 'Refunds')->regionLabel('ABC', 'Customer record');
        $overlong = static fn (): VennDiagramBuilder => (new VennDiagramBuilder())->set('Left')->set('Right')
            ->regionLabel('A', 'SupercalifragilisticexpialidociousSupercalifragilisticexpialidocious')
            ->regionLabel('AB', 'one two three four five six seven eight nine ten eleven twelve thirteen fourteen fifteen sixteen seventeen eighteen nineteen twenty twenty-one twenty-two twenty-three twenty-four twenty-five twenty-six twenty-seven twenty-eight twenty-nine thirty')
            ->regionLabel('B', 'Short');

        yield 'skills' => [$skills()];
        yield 'skills on a fixed canvas' => [$skills()->targetSize(400, 300)->paddingPercent(5)];
        yield 'a long lens label' => [$billing()];
        yield 'a long lens label on a fixed canvas' => [$billing()->targetSize(500, 500)->innerPaddingPercent(4)];
        yield 'labels too long for their region' => [$overlong()];
    }

    #[DataProvider('labelledDiagrams')]
    public function testRegionLabelsStayInsideTheirRegion(VennDiagramBuilder $builder): void
    {
        $diagram = $builder->build();
        foreach ([Theme::default(), Theme::blueprint()] as $theme) {
            $scene = (new VennLayoutEngine(ThemeTextMeasurer::for($theme)))->layout($diagram, $theme);
            $circles = array_combine(array_map(static fn ($set): string => $set->id, $diagram->sets), $this->circles($scene));
            $regions = [];
            foreach ($diagram->regionLabels as $region => $label) {
                $regions[$label->text] = $region;
            }

            foreach ($scene->nodes as $node) {
                if (!$node instanceof TextNode || FontWeight::Bold === $node->style->fontWeight || $node->style->fill === $theme->mutedTextColor) {
                    continue;
                }
                $region = $this->regionOf($node->text, $regions);
                [$left, $top, $right, $bottom] = $this->bounds($node, $theme);
                foreach ([[$left, $top], [$right, $top], [$left, $bottom], [$right, $bottom]] as [$x, $y]) {
                    foreach ($circles as $id => $circle) {
                        $distance = hypot($x - $circle->cx, $y - $circle->cy);
                        if (str_contains($region, $id)) {
                            $this->assertLessThan($circle->r, $distance, $node->text.' leaves '.$id);
                        } else {
                            $this->assertGreaterThan($circle->r, $distance, $node->text.' enters '.$id);
                        }
                    }
                }
            }
            $this->assertNoTextOverlaps($scene, $theme);
        }
    }

    public function testALabelTooLongForItsRegionIsWrittenSmallerAndCutShort(): void
    {
        $theme = Theme::default();
        $scene = (new VennLayoutEngine())->layout((new VennDiagramBuilder())->set('Left')->set('Right')
            ->regionLabel('A', 'SupercalifragilisticexpialidociousSupercalifragilisticexpialidocious')
            ->regionLabel('AB', 'one two three four five six seven eight nine ten eleven twelve thirteen fourteen fifteen sixteen seventeen eighteen nineteen twenty twenty-one twenty-two twenty-three twenty-four twenty-five twenty-six twenty-seven twenty-eight twenty-nine thirty')
            ->build(), $theme);
        $texts = array_values(array_filter($scene->nodes, static fn ($node): bool => $node instanceof TextNode && FontWeight::Normal === $node->style->fontWeight));

        $this->assertStringEndsWith('…', $texts[0]->text);
        $this->assertStringStartsWith('Supercali', $texts[0]->text);
        $this->assertStringEndsWith('…', $texts[\count($texts) - 1]->text);
        $this->assertSame('one', explode(' ', $texts[1]->text)[0]);
        foreach ($texts as $text) {
            $this->assertEqualsWithDelta(0.78 * 0.86 * $theme->fontSize, $text->style->fontSize, 0.001);
        }
    }

    /**
     * @param array<string, string> $regions region by label text
     */
    private function regionOf(string $line, array $regions): string
    {
        foreach ($regions as $text => $region) {
            if (str_contains($text, rtrim($line, '…'))) {
                return $region;
            }
        }
        $this->fail('No region writes '.$line);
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
