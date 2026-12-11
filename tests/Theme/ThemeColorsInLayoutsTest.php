<?php

declare(strict_types=1);

namespace Atelier\Diagram\Tests\Theme;

use Atelier\Diagram\Diagram;
use Atelier\Diagram\Gantt\GanttChart;
use Atelier\Diagram\Layout\Architecture\ArchitectureLayoutEngine;
use Atelier\Diagram\Layout\Block\BlockLayoutEngine;
use Atelier\Diagram\Layout\C4\C4LayoutEngine;
use Atelier\Diagram\Layout\ClassDiagram\ClassDiagramLayoutEngine;
use Atelier\Diagram\Layout\Er\ErLayoutEngine;
use Atelier\Diagram\Layout\Flow\FlowchartLayoutEngine;
use Atelier\Diagram\Layout\Gantt\GanttLayoutEngine;
use Atelier\Diagram\Layout\Git\GitLayoutEngine;
use Atelier\Diagram\Layout\Journey\JourneyLayoutEngine;
use Atelier\Diagram\Layout\Mindmap\MindmapLayoutEngine;
use Atelier\Diagram\Layout\Pie\PieLayoutEngine;
use Atelier\Diagram\Layout\Requirement\RequirementLayoutEngine;
use Atelier\Diagram\Layout\Sequence\SequenceLayoutEngine;
use Atelier\Diagram\Layout\State\StateLayoutEngine;
use Atelier\Diagram\Layout\Timeline\TimelineLayoutEngine;
use Atelier\Diagram\Layout\Venn\VennLayoutEngine;
use Atelier\Diagram\Scene\CircleNode;
use Atelier\Diagram\Scene\RectNode;
use Atelier\Diagram\Scene\TextNode;
use Atelier\Diagram\Theme\Contrast;
use Atelier\Diagram\Theme\Theme;
use Atelier\Diagram\Venn\VennDiagramBuilder;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The layout engines draw connectors in the theme's edge color and pick
 * text on colored fills with Theme::inkOn().
 */
#[CoversClass(ArchitectureLayoutEngine::class)]
#[CoversClass(GitLayoutEngine::class)]
#[CoversClass(BlockLayoutEngine::class)]
#[CoversClass(C4LayoutEngine::class)]
#[CoversClass(ClassDiagramLayoutEngine::class)]
#[CoversClass(ErLayoutEngine::class)]
#[CoversClass(FlowchartLayoutEngine::class)]
#[CoversClass(GanttLayoutEngine::class)]
#[CoversClass(JourneyLayoutEngine::class)]
#[CoversClass(MindmapLayoutEngine::class)]
#[CoversClass(PieLayoutEngine::class)]
#[CoversClass(RequirementLayoutEngine::class)]
#[CoversClass(SequenceLayoutEngine::class)]
#[CoversClass(StateLayoutEngine::class)]
#[CoversClass(TimelineLayoutEngine::class)]
#[CoversClass(VennLayoutEngine::class)]
final class ThemeColorsInLayoutsTest extends TestCase
{
    private const string EDGE = '#c026d3';

    private const string LIGHT_ACCENT = '#fde047';

    private const string DARK_ACCENT = '#1e3a8a';

    /**
     * @return iterable<string, array{string}>
     */
    public static function connectedDiagrams(): iterable
    {
        yield 'flowchart' => ["flowchart LR\n    A --> B\n"];
        yield 'sequence' => ["sequenceDiagram\n    Alice->>Bob: Hi\n    Bob-->>Alice: Hello\n"];
        yield 'class' => ["classDiagram\n    Animal <|-- Dog\n    Dog --> Toy\n    Dog *-- Tail\n"];
        yield 'state' => ["stateDiagram-v2\n    [*] --> Idle\n    Idle --> [*]\n"];
        yield 'er' => ["erDiagram\n    CUSTOMER ||--o{ ORDER : places\n"];
        yield 'requirement' => ["requirementDiagram\n    requirement checkout {\n        id: REQ-1\n    }\n    element cart {\n        type: component\n    }\n    cart - satisfies -> checkout\n"];
        yield 'c4' => ["C4Context\n    Person(user, \"User\")\n    System(app, \"Application\")\n    Rel(user, app, \"uses\")\n"];
        yield 'architecture' => ["architecture-beta\n    service app(server)[App]\n    service db(database)[DB]\n    app:R --> L:db\n"];
        yield 'block' => ["block-beta\n    A B\n    A --> B\n"];
        yield 'mindmap' => ["mindmap\n    root\n        child\n"];
    }

    #[DataProvider('connectedDiagrams')]
    public function testConnectorsUseTheEdgeColor(string $source): void
    {
        $svg = Diagram::fromMermaid($source)->toSvg(Theme::default()->withEdgeColor(self::EDGE));

        $this->assertStringContainsString('stroke="'.self::EDGE.'"', $svg);
    }

    #[DataProvider('connectedDiagrams')]
    public function testConnectorsFollowTheNodeStrokeColorWhenNoEdgeColorIsSet(string $source): void
    {
        $diagram = Diagram::fromMermaid($source);
        $outlined = Theme::default()->withNodeStrokeColor(self::EDGE);

        $this->assertSame($diagram->toSvg($outlined->withEdgeColor(self::EDGE)), $diagram->toSvg($outlined));
        $this->assertNotSame($diagram->toSvg($outlined->withEdgeColor('#000000')), $diagram->toSvg($outlined));
    }

    public function testArrowheadsCardinalitiesAndAutonumbersUseTheEdgeColor(): void
    {
        $theme = Theme::default()->withEdgeColor(self::EDGE);

        $sequence = Diagram::fromMermaid("sequenceDiagram\n    autonumber\n    Alice->>Bob: Hi\n")->toSvg($theme);
        $this->assertMatchesRegularExpression('/<circle[^>]+fill="'.self::EDGE.'"/', $sequence);
        $this->assertMatchesRegularExpression('/<path[^>]+fill="'.self::EDGE.'"/', $sequence);
        $this->assertStringContainsString('fill="'.$theme->inkOn(self::EDGE).'">1</text>', $sequence);

        $er = Diagram::fromMermaid("erDiagram\n    CUSTOMER ||--o{ ORDER : places\n")->toSvg($theme);
        $this->assertStringContainsString('fill="'.self::EDGE.'">||</text>', $er);

        $state = Diagram::fromMermaid("stateDiagram-v2\n    [*] --> Idle\n")->toSvg($theme);
        $this->assertMatchesRegularExpression('/<circle[^>]+fill="'.self::EDGE.'"/', $state);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function textOnAccents(): iterable
    {
        yield 'pie percentage' => ["pie\n    \"Search\" : 60\n    \"Direct\" : 40\n", '60%'];
        yield 'gantt bar' => ["gantt\n    dateFormat YYYY-MM-DD\n    section Build\n    Write the code :2026-01-05, 30d\n", 'Write the code'];
        yield 'timeline date' => ["timeline\n    2026 : Launch\n", '2026'];
        yield 'journey score' => ["journey\n    section Buy\n        Pay: 3: Me\n", '3'];
        yield 'er header' => ["erDiagram\n    CUSTOMER ||--o{ ORDER : places\n", 'CUSTOMER'];
        yield 'requirement header' => ["requirementDiagram\n    requirement checkout {\n        id: REQ-1\n    }\n", 'checkout'];
        yield 'architecture badge' => ["architecture-beta\n    service db(database)[DB]\n", 'DATABASE'];
        yield 'mindmap root' => ["mindmap\n    root\n        child\n", 'root'];
    }

    #[DataProvider('textOnAccents')]
    public function testTextOnAnAccentFillUsesTheInkThatReadsOnIt(string $source, string $text): void
    {
        $diagram = Diagram::fromMermaid($source);
        $theme = Theme::default();

        $onLight = $diagram->toSvg($theme->withAccentColors([self::LIGHT_ACCENT]));
        $onDark = $diagram->toSvg($theme->withAccentColors([self::DARK_ACCENT]));

        $this->assertStringContainsString('fill="'.$theme->textColor.'">'.$text.'</text>', $onLight);
        $this->assertStringContainsString('fill="'.$theme->backgroundColor.'">'.$text.'</text>', $onDark);
    }

    #[DataProvider('presets')]
    public function testADoneGanttBarLabelReadsOnTheBarOverItsSectionBand(Theme $theme): void
    {
        $chart = Diagram::fromMermaid("gantt\n    dateFormat YYYY-MM-DD\n    section Build\n    Write the code :done, 2026-01-05, 30d\n")->getModel();
        \assert($chart instanceof GanttChart);
        $scene = (new GanttLayoutEngine())->layout($chart, $theme);

        $rects = array_values(array_filter($scene->nodes, static fn ($node): bool => $node instanceof RectNode && null !== $node->style->opacity));
        [$band, $bar] = $rects;
        \assert($band instanceof RectNode && $bar instanceof RectNode && null !== $band->style->fill && null !== $bar->style->fill);
        $under = Contrast::over($bar->style->fill, (float) $bar->style->opacity, Contrast::over($band->style->fill, (float) $band->style->opacity, $theme->backgroundColor));
        $label = array_values(array_filter($scene->nodes, static fn ($node): bool => $node instanceof TextNode && 'Write the code' === $node->text))[0];
        \assert($label instanceof TextNode);

        $this->assertGreaterThanOrEqual(4.5, Contrast::ratio($label->style->fill, $under));
    }

    public function testAFlowchartFillWithoutATextColorGetsReadableText(): void
    {
        $source = "flowchart LR\n    A[Ledger] --> B[Archive] --> C[Plain]\n    style A fill:#dbeafe\n    style B fill:#1e3a8a\n    style C fill:#dbeafe,color:#ff0000\n";
        $theme = Theme::dark();

        $svg = Diagram::fromMermaid($source)->toSvg($theme);

        $this->assertStringContainsString('fill="'.$theme->backgroundColor.'">Ledger</text>', $svg);
        $this->assertStringContainsString('fill="'.$theme->textColor.'">Archive</text>', $svg);
        $this->assertStringContainsString('fill="#ff0000">Plain</text>', $svg);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function styledFills(): iterable
    {
        yield 'state' => ["stateDiagram-v2\n    [*] --> Ledger\n    Ledger --> Plain\n    style Ledger fill:#dbeafe\n    style Plain fill:#dbeafe,color:#ff0000\n"];
        yield 'class' => ["classDiagram\n    class Ledger\n    class Plain\n    style Ledger fill:#dbeafe\n    style Plain fill:#dbeafe,color:#ff0000\n"];
        yield 'ER' => ["erDiagram\n    Ledger\n    Plain\n    style Ledger fill:#dbeafe\n    style Plain fill:#dbeafe,color:#ff0000\n"];
        yield 'block' => ["block-beta\n    Ledger Plain\n    style Ledger fill:#dbeafe\n    style Plain fill:#dbeafe,color:#ff0000\n"];
    }

    #[DataProvider('styledFills')]
    public function testAStyledFillWithoutATextColorGetsReadableTextInEveryStyledType(string $source): void
    {
        $theme = Theme::dark();

        $svg = Diagram::fromMermaid($source)->toSvg($theme);

        $this->assertMatchesRegularExpression('/<text[^>]*fill="'.preg_quote($theme->backgroundColor, '/').'"[^>]*>Ledger<\\/text>/', $svg);
        $this->assertStringContainsString('fill="#ff0000">Plain</text>', $svg);
    }

    /**
     * @return iterable<string, array{Theme}>
     */
    public static function presets(): iterable
    {
        yield 'default' => [Theme::default()];
        yield 'dark' => [Theme::dark()];
        yield 'blueprint' => [Theme::blueprint()];
        yield 'mono' => [Theme::mono()];
        yield 'neutral' => [Theme::neutral()];
    }

    #[DataProvider('presets')]
    public function testVennRegionLabelsReachFourAndAHalfToOneOnEveryPreset(Theme $theme): void
    {
        $builder = (new VennDiagramBuilder())->set('Alpha')->set('Beta')->set('Gamma');
        foreach (['A', 'B', 'C', 'AB', 'AC', 'BC', 'ABC'] as $region) {
            $builder = $builder->regionLabel($region, 'r'.$region);
        }
        $diagram = $builder->build();
        $accents = $theme->accentColors;
        $engine = new VennLayoutEngine();

        foreach ([$engine->layout($diagram, $theme), $engine->layout((clone $builder)->targetSize(400, 400)->build(), $theme)] as $scene) {
            $labels = array_filter($scene->nodes, static fn ($node): bool => $node instanceof TextNode && str_starts_with($node->text, 'r'));
            $this->assertCount(7, $labels);
            foreach ($labels as $label) {
                \assert($label instanceof TextNode);
                $fill = $theme->backgroundColor;
                foreach (['A', 'B', 'C'] as $index => $set) {
                    if (str_contains(substr($label->text, 1), $set)) {
                        $fill = Contrast::over($accents[$index], 0.3, $fill);
                    }
                }
                $this->assertGreaterThanOrEqual(4.5, Contrast::ratio($label->style->fill, $fill), $label->text);
            }
        }
    }

    #[DataProvider('presets')]
    public function testEveryVennLayoutOutlinesItsCirclesAtFullColor(Theme $theme): void
    {
        $builder = (new VennDiagramBuilder())->set('A')->set('B')->set('C');
        $engine = new VennLayoutEngine();

        foreach ([$engine->layout($builder->build(), $theme), $engine->layout((clone $builder)->targetSize(400, 400)->build(), $theme)] as $scene) {
            $outlines = array_values(array_filter($scene->nodes, static fn ($node): bool => $node instanceof CircleNode && null === $node->style->fill));
            $this->assertSame(\array_slice($theme->accentColors, 0, 3), array_map(static fn (CircleNode $circle): ?string => $circle->style->stroke, $outlines));
        }
    }

    #[DataProvider('presets')]
    public function testGitBranchNamesReadOnTheBackground(Theme $theme): void
    {
        $svg = Diagram::fromMermaid("gitGraph\n    commit\n    branch develop\n    commit\n    branch feature\n    commit\n    branch fix\n    commit\n    branch docs\n    commit\n    branch ops\n    commit\n")->toSvg($theme);

        foreach (['main', 'develop', 'feature', 'fix', 'docs', 'ops'] as $name) {
            $this->assertSame(1, preg_match('/<text[^>]*fill="([^"]+)"[^>]*>'.$name.'<\/text>/', $svg, $match), $name);
            $this->assertGreaterThanOrEqual(4.5, Contrast::ratio($match[1], $theme->backgroundColor), $name);
        }
    }
}
