<?php

declare(strict_types=1);

namespace Atelier\Diagram\Tests\Gantt;

use Atelier\Diagram\Gantt\GanttChartBuilder;
use Atelier\Diagram\Gantt\GanttTag;
use Atelier\Diagram\Layout\Gantt\GanttLayoutEngine;
use Atelier\Diagram\Scene\LineNode;
use Atelier\Diagram\Scene\PathNode;
use Atelier\Diagram\Scene\RectNode;
use Atelier\Diagram\Scene\Scene;
use Atelier\Diagram\Scene\Style\TextAnchor;
use Atelier\Diagram\Scene\TextNode;
use Atelier\Diagram\Theme\Theme;
use Atelier\Layout\Text\FontWeight;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(GanttLayoutEngine::class)]
#[CoversClass(GanttChartBuilder::class)]
final class GanttLayoutEngineTest extends TestCase
{
    public function testEachTaskIsABarOnItsRowInItsSectionColor(): void
    {
        $theme = Theme::default();
        $scene = $this->layout((new GanttChartBuilder())
            ->section('Design')
            ->task('Research and interviews', '2026-01-05', '20d')
            ->task('Prototype', null, '10d', tags: [GanttTag::Active])
            ->section('Build')
            ->task('Done', null, '10d', tags: [GanttTag::Done])
            ->task('Critical path', null, '20d', tags: [GanttTag::Crit])
            ->task('Ship', null, '0d', tags: [GanttTag::Milestone]));

        $bars = array_values(array_filter($scene->nodes, static fn ($node): bool => $node instanceof RectNode && $node->cornerRadius > 0.0));
        $this->assertCount(4, $bars);
        [$research, $prototype, $done, $critical] = $bars;
        $this->assertSame([$theme->accentColors[0], $theme->accentColors[0]], [$research->style->fill, $research->style->stroke]);
        $this->assertSame([$theme->nodeFillColor, $theme->accentColors[0]], [$prototype->style->fill, $prototype->style->stroke]);
        $this->assertSame([$theme->mutedTextColor, 0.35], [$done->style->fill, $done->style->opacity]);
        $this->assertSame([$theme->accentColors[1], $theme->textColor, 2.0 * $theme->strokeWidth], [$critical->style->fill, $critical->style->stroke, $critical->style->strokeWidth]);
        $this->assertEqualsWithDelta($research->x + $research->width, $prototype->x, 1e-9, 'The prototype starts when the research ends.');
        $this->assertGreaterThan($research->y, $prototype->y);
        $this->assertEqualsWithDelta(2.0 * $prototype->width, $research->width, 1e-9);

        $diamonds = array_values(array_filter($scene->nodes, static fn ($node): bool => $node instanceof PathNode));
        $this->assertCount(1, $diamonds);
        $this->assertStringStartsWith('M ', $diamonds[0]->data);

        $research = $this->text($scene, 'Research and interviews');
        $this->assertSame([TextAnchor::Middle, $theme->backgroundColor], [$research->style->anchor, $research->style->fill]);
        $ship = $this->text($scene, 'Ship');
        $this->assertSame([TextAnchor::Start, $theme->textColor], [$ship->style->anchor, $ship->style->fill]);
        $this->assertSame(FontWeight::Bold, $this->text($scene, 'Design')->style->fontWeight);
        $this->assertSame('2026-01-11', $scene->nodes[array_key_first(array_filter($scene->nodes, static fn ($node): bool => $node instanceof TextNode && str_starts_with($node->text, '2026')))]->text);
    }

    public function testALabelTooWideForItsBarSitsToTheRightAndWidensTheCanvas(): void
    {
        $short = $this->layout((new GanttChartBuilder())->task('A', '2026-01-05', '10d')->task('B', null, '1d'));
        $long = $this->layout((new GanttChartBuilder())->task('A', '2026-01-05', '10d')->task('A label far too long to fit inside its bar', null, '1d'));

        $this->assertSame(TextAnchor::Start, $this->text($long, 'A label far too long to fit inside its bar')->style->anchor);
        $this->assertGreaterThan($short->width, $long->width);
    }

    public function testTheBuilderWrapsTheChartReadyToRender(): void
    {
        $this->assertStringContainsString('<svg', (new GanttChartBuilder())->task('A', '2026-01-05', '1d')->diagram()->toSvg());
    }

    public function testAChartWithoutSectionsHasNoNameColumn(): void
    {
        $scene = $this->layout((new GanttChartBuilder())->task('A', '2026-01-05', '10d'));
        $band = array_values(array_filter($scene->nodes, static fn ($node): bool => $node instanceof RectNode && 0.0 === $node->cornerRadius))[0];
        $axis = array_values(array_filter($scene->nodes, static fn ($node): bool => $node instanceof LineNode))[0];

        $this->assertSame(3.0 * Theme::default()->spacingUnit, $band->x);
        $this->assertLessThan($axis->x1, $band->x, 'The axis keeps half a tick label clear of the edge.');
    }

    public function testAChartThatStartsAndEndsAtOnceSpansADay(): void
    {
        $scene = $this->layout((new GanttChartBuilder())->title('A long title wider than the chart itself, by quite some way indeed')->task('Launch', '2026-01-05', '0d', tags: [GanttTag::Milestone]));

        $this->assertSame('A long title wider than the chart itself, by quite some way indeed', $scene->title);
        $this->assertCount(1, array_filter($scene->nodes, static fn ($node): bool => $node instanceof PathNode));
        $this->assertGreaterThan(64.0 * Theme::default()->spacingUnit, $scene->width);
    }

    private function layout(GanttChartBuilder $builder): Scene
    {
        return (new GanttLayoutEngine())->layout($builder->build(), Theme::default());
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
}
