<?php

declare(strict_types=1);

namespace Atelier\Diagram\Tests\Layout\Kanban;

use Atelier\Diagram\Diagram;
use Atelier\Diagram\Kanban\KanbanColumn;
use Atelier\Diagram\Kanban\KanbanDiagram;
use Atelier\Diagram\Kanban\KanbanDiagramBuilder;
use Atelier\Diagram\Layout\Kanban\KanbanLayoutEngine;
use Atelier\Diagram\Layout\Support\ThemeTextMeasurer;
use Atelier\Diagram\Scene\LineNode;
use Atelier\Diagram\Scene\RectNode;
use Atelier\Diagram\Scene\Scene;
use Atelier\Diagram\Scene\TextNode;
use Atelier\Diagram\Tests\Support\SceneText;
use Atelier\Diagram\Theme\Contrast;
use Atelier\Diagram\Theme\Theme;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(KanbanLayoutEngine::class)]
final class KanbanLayoutEngineTest extends TestCase
{
    public function testLaysOutColumnsAndCards(): void
    {
        $diagram = (new KanbanDiagramBuilder())
            ->title('Delivery board')
            ->column('todo', 'Todo')
            ->card('todo', 'parser', 'Write parser', ticket: 'REQ-1')
            ->column('done', 'Done')
            ->card('done', 'CORE-1', 'Scene renderer')
            ->build();

        $scene = (new KanbanLayoutEngine())->layout($diagram, Theme::default());

        $this->assertGreaterThan(0.0, $scene->width);
        $this->assertGreaterThan(0.0, $scene->height);
        $this->assertGreaterThanOrEqual(6, \count(array_filter($scene->nodes, static fn ($node): bool => $node instanceof RectNode)));
        $this->assertNotEmpty(array_filter($scene->nodes, static fn ($node): bool => $node instanceof TextNode && 'Delivery board' === $node->text));
        $this->assertNotEmpty(array_filter($scene->nodes, static fn ($node): bool => $node instanceof TextNode && 'REQ-1' === $node->text));
    }

    public function testColumnsSharingAnIdEachGetTheirOwnLane(): void
    {
        $diagram = new KanbanDiagram([
            new KanbanColumn('lane', 'Todo'),
            new KanbanColumn('lane', 'Done'),
        ]);

        $scene = (new KanbanLayoutEngine())->layout($diagram, Theme::default());

        $headers = [];
        foreach ($scene->nodes as $node) {
            if ($node instanceof TextNode && \in_array($node->text, ['Todo', 'Done'], true)) {
                $headers[$node->text] = $node->x;
            }
        }
        $this->assertCount(2, $headers);
        $this->assertGreaterThan($headers['Todo'], $headers['Done']);
    }

    public function testCardsHaveNoEdgeStrip(): void
    {
        $diagram = (new KanbanDiagramBuilder())
            ->column('todo', 'Todo')
            ->card('todo', 'REQ-1', 'Write parser')
            ->build();

        $scene = (new KanbanLayoutEngine())->layout($diagram, Theme::default());

        $strips = array_filter($scene->nodes, static fn ($node): bool => $node instanceof RectNode && 4.0 === $node->width);
        $this->assertEmpty($strips);
    }

    public function testWrapsLongCardLabels(): void
    {
        $diagram = (new KanbanDiagramBuilder())
            ->column('todo', 'Todo')
            ->card('todo', 'REQ-1', 'Write parser documentation and review generated SVG output carefully')
            ->build();

        $scene = (new KanbanLayoutEngine())->layout($diagram, Theme::default());
        $labelLines = array_filter(
            $scene->nodes,
            static fn ($node): bool => $node instanceof TextNode && str_contains($node->text, 'parser') || $node instanceof TextNode && str_contains($node->text, 'generated'),
        );

        $this->assertGreaterThanOrEqual(2, \count($labelLines));
    }

    public function testColumnsKeyedOtherwiseThanByPositionKeepTheirLanes(): void
    {
        $diagram = new KanbanDiagram([1 => new KanbanColumn('todo', 'Todo'), 2 => new KanbanColumn('done', 'Done')]);

        $headers = [];
        foreach ((new KanbanLayoutEngine())->layout($diagram, Theme::default())->nodes as $node) {
            if ($node instanceof TextNode && \in_array($node->text, ['Todo', 'Done'], true)) {
                $headers[$node->text] = $node->x;
            }
        }
        $this->assertCount(2, $headers);
        $this->assertGreaterThan($headers['Todo'], $headers['Done']);
    }

    public function testACardShowsItsTicketAndNeverItsId(): void
    {
        $scene = $this->scene("kanban\n  todo[Todo]\n    [Create Documentation]\n    id6[Write the renderer]\n    id4[Create parsing tests]@{ ticket: MC-2038 }\n    id5[Plain card]\n", Theme::default());
        $texts = array_map(static fn (TextNode $node): string => $node->text, array_values(array_filter($scene->nodes, static fn ($node): bool => $node instanceof TextNode)));
        [, $documentation, $renderer, $parsing, $plain] = $this->rects($scene);

        $this->assertContains('MC-2038', $texts);
        $this->assertNotContains('id6', $texts);
        $this->assertNotContains('id4', $texts);
        $this->assertEmpty(preg_grep('/^card\d+$/', $texts));
        $this->assertGreaterThan($plain->height, $parsing->height, 'Only a card with a ticket has a row for it.');
        $this->assertSame($documentation->height, $renderer->height);
    }

    /**
     * @return iterable<string, array{Theme}>
     */
    public static function presetsWithAFill(): iterable
    {
        yield 'default' => [Theme::default()];
        yield 'dark' => [Theme::dark()];
        yield 'blueprint' => [Theme::blueprint()];
        yield 'neutral' => [Theme::neutral()];
    }

    #[DataProvider('presetsWithAFill')]
    public function testCardsStandOutFromTheirColumn(Theme $theme): void
    {
        [$column, $card] = $this->rects($this->scene("kanban\n  todo[Todo]\n    a[Card]\n", $theme));
        $columnFill = Contrast::over((string) $column->style->fill, $column->style->opacity ?? 1.0, $theme->backgroundColor);

        $this->assertGreaterThanOrEqual(3.0, Contrast::distance((string) $card->style->fill, $columnFill));
    }

    public function testPriorityIsAColoredRuleInsideTheLeftEdgeAsInMermaid(): void
    {
        $scene = $this->scene("kanban\n  todo[Todo]\n    a[Urgent]@{ priority: 'Very High' }\n    b[Later]@{ priority: 'Low' }\n    c[Usual]@{ priority: 'Medium' }\n", Theme::default());
        [, $urgent, $later] = $this->rects($scene);
        $rules = array_values(array_filter($scene->nodes, static fn ($node): bool => $node instanceof LineNode));

        $this->assertCount(2, $rules, 'Medium has no rule, as in Mermaid.');
        $this->assertSame(['#dc2626', '#2563eb'], [$rules[0]->style->stroke, $rules[1]->style->stroke]);
        $this->assertGreaterThan($urgent->x, $rules[0]->x1);
        $this->assertLessThan($urgent->x + 4.0, $rules[0]->x1);
        $this->assertGreaterThan($urgent->y, $rules[0]->y1);
        $this->assertLessThan($urgent->y + $urgent->height, $rules[0]->y2);
        $this->assertGreaterThan($later->y, $rules[1]->y1);
        $this->assertContains('Very High', array_map(static fn (TextNode $node): string => $node->text, array_values(array_filter($scene->nodes, static fn ($node): bool => $node instanceof TextNode))), 'The priority is still written.');
    }

    /**
     * @return iterable<string, array{Theme}>
     */
    public static function presets(): iterable
    {
        yield 'default' => [Theme::default()];
        yield 'dark' => [Theme::dark()];
        yield 'neutral' => [Theme::neutral()];
        yield 'mono' => [Theme::mono()];
        yield 'blueprint' => [Theme::blueprint()];
        yield 'colors it cannot read' => [Theme::default()->withAccentColors(['var(--a)', 'var(--b)'])->withBackgroundColor('var(--card)')];
    }

    #[DataProvider('presets')]
    public function testEachPriorityRuleStandsOutFromTheCardAndFromTheOthers(Theme $theme): void
    {
        $scene = $this->scene("kanban\n  todo[Todo]\n    a[One]@{ priority: 'Very High' }\n    b[Two]@{ priority: 'High' }\n    c[Three]@{ priority: 'Low' }\n    d[Four]@{ priority: 'Very Low' }\n", $theme);
        $rules = array_map(static fn (LineNode $rule): ?string => $rule->style->stroke, array_values(array_filter($scene->nodes, static fn ($node): bool => $node instanceof LineNode)));

        $this->assertCount(4, array_unique($rules));
        foreach ($rules as $index => $rule) {
            \assert(null !== $rule);
            $this->assertGreaterThanOrEqual(3.0, Contrast::ratio($rule, $theme->backgroundColor) ?? 3.0, $rule);
            if ($index > 0) {
                $this->assertGreaterThanOrEqual(15.0, Contrast::distance($rule, (string) $rules[$index - 1]) ?? 15.0, $rule);
            }
        }
        if ('mono' === $this->dataName()) {
            $luminances = array_map(static fn (?string $rule): float => (float) Contrast::luminance((string) $rule), $rules);
            $sorted = $luminances;
            sort($sorted);
            $this->assertSame($sorted, $luminances, 'On a gray theme, the higher the priority, the darker its gray.');
        }
    }

    public function testATitleWiderThanTheBoardWidensTheCanvas(): void
    {
        foreach ([Theme::default(), Theme::blueprint()] as $theme) {
            $scene = $this->scene("---\ntitle: Quarterly roadmap review for the platform engineering organisation, including infrastructure, developer experience and security\n---\nkanban\n  todo[Todo]\n    a[Card]\n", $theme);

            $this->assertSame([], SceneText::cropped($scene, $theme));
        }
    }

    public function testTheLastCardHasAsMuchRoomBelowItAsTheFirstAbove(): void
    {
        $builder = (new KanbanDiagramBuilder())->column('todo', 'Todo');
        foreach (range(1, 12) as $index) {
            $builder->card('todo', 'c'.$index, 'Card '.$index);
        }
        $scene = (new KanbanLayoutEngine())->layout($builder->build(), Theme::default());
        $rects = $this->rects($scene);
        [$column, $first] = $rects;
        $last = $rects[\count($rects) - 1];

        $this->assertEqualsWithDelta($first->y - ($column->y + 5.5 * Theme::default()->spacingUnit), $column->y + $column->height - ($last->y + $last->height), 0.01);
    }

    private function scene(string $source, Theme $theme): Scene
    {
        $diagram = Diagram::fromMermaid($source)->getModel();
        \assert($diagram instanceof KanbanDiagram);

        return (new KanbanLayoutEngine(ThemeTextMeasurer::for($theme)))->layout($diagram, $theme);
    }

    /**
     * The column, its header, then the cards, in order; the header left out.
     *
     * @return list<RectNode>
     */
    private function rects(Scene $scene): array
    {
        return array_values(array_filter($scene->nodes, static fn ($node): bool => $node instanceof RectNode && null !== $node->style->stroke));
    }
}
