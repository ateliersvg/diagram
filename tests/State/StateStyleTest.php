<?php

declare(strict_types=1);

namespace Atelier\Diagram\Tests\State;

use Atelier\Diagram\Diagram;
use Atelier\Diagram\Exception\InvalidArgumentException;
use Atelier\Diagram\Exception\ParseException;
use Atelier\Diagram\Layout\State\StateLayoutEngine;
use Atelier\Diagram\Layout\Support\ElementStyle;
use Atelier\Diagram\Model\Direction;
use Atelier\Diagram\Model\LineStyle;
use Atelier\Diagram\Model\Style;
use Atelier\Diagram\Model\StyleSheet;
use Atelier\Diagram\Parser\StateDiagramParser;
use Atelier\Diagram\Parser\Support\Preamble;
use Atelier\Diagram\Renderer\Markdown\MermaidStyleStatements;
use Atelier\Diagram\Renderer\Markdown\StateDiagramSerializer;
use Atelier\Diagram\Scene\PathNode;
use Atelier\Diagram\Scene\RectNode;
use Atelier\Diagram\Scene\Scene;
use Atelier\Diagram\Scene\TextNode;
use Atelier\Diagram\State\State;
use Atelier\Diagram\State\StateDiagram;
use Atelier\Diagram\State\StateDiagramBuilder;
use Atelier\Diagram\Theme\Theme;
use Atelier\Layout\Text\FontWeight;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(StateDiagram::class)]
#[CoversClass(StateDiagramBuilder::class)]
#[CoversClass(StateDiagramParser::class)]
#[CoversClass(StateDiagramSerializer::class)]
#[CoversClass(MermaidStyleStatements::class)]
#[CoversClass(StateLayoutEngine::class)]
#[CoversClass(ElementStyle::class)]
#[CoversClass(Preamble::class)]
#[CoversClass(Diagram::class)]
final class StateStyleTest extends TestCase
{
    private const string STYLED = <<<'MERMAID'
        stateDiagram-v2
            [*] --> Idle:::calm
            Idle --> Busy : start
            state Busy {
                Working --> Done
            }
            Busy --> Failed:::hot
            classDef calm fill:#dcfce7
            classDef hot fill:#fee2e2,stroke:#b91c1c
            class Working hot
            style Idle color:#14532d,font-weight:bold
        MERMAID;

    public function testEveryStyleStatementIsRead(): void
    {
        $styles = (new StateDiagramParser())->parse(self::STYLED)->styles;

        $this->assertSame(['calm', 'hot'], array_keys($styles->classDefs));
        $this->assertSame(['Idle' => ['calm'], 'Failed' => ['hot'], 'Working' => ['hot']], $styles->classes);
        $this->assertSame('color:#14532d,font-weight:bold', $styles->styles['Idle']->toMermaid());
    }

    public function testStylesAreWrittenAfterTheStructureAndReadBackTheSame(): void
    {
        $mermaid = Diagram::fromMermaid(self::STYLED)->toMermaid();

        $this->assertStringEndsWith(<<<'MERMAID'
                classDef calm fill:#dcfce7
                classDef hot fill:#fee2e2,stroke:#b91c1c
                class Idle calm
                class Failed,Working hot
                style Idle color:#14532d,font-weight:bold

            MERMAID, $mermaid);
        $this->assertSame($mermaid, Diagram::fromMermaid($mermaid)->toMermaid());
    }

    public function testAStyleWrittenAgainReplacesTheOneBeforeAndClassesAddUp(): void
    {
        $styles = (new StateDiagramParser())->parse("stateDiagram-v2\n    A --> B\n    style A fill:#f00\n    style A,B stroke:#00f\n    class A x\n    class A, B y\n")->styles;

        $this->assertSame(['A' => 'stroke:#00f', 'B' => 'stroke:#00f'], array_map(static fn (Style $style): string => $style->toMermaid(), $styles->styles));
        $this->assertSame(['A' => ['x', 'y'], 'B' => ['y']], $styles->classes);
    }

    public function testAStyleMayNameAStateDeclaredBelowIt(): void
    {
        $diagram = (new StateDiagramParser())->parse("stateDiagram-v2\n    class A hot\n    style B fill:#f00\n    A --> B\n");

        $this->assertSame(['A' => ['hot']], $diagram->styles->classes);
        $this->assertSame(['B'], array_keys($diagram->styles->styles));
    }

    /**
     * @return iterable<string, array{string, int, string}>
     */
    public static function rejected(): iterable
    {
        yield 'default class' => ["stateDiagram-v2\n    state A\n    classDef default fill:#f00\n", 3, 'A state diagram takes no "default" class'];
        yield 'unknown state' => ["stateDiagram-v2\n    state A\n    style B fill:#f00\n", 3, 'State style references unknown state "B"'];
        yield 'composite state' => ["stateDiagram-v2\n    state C {\n        state A\n    }\n    class C hot\n", 5, 'Mermaid draws no style on composite state "C"'];
        yield 'style inside a composite' => ["stateDiagram-v2\n    state C {\n        state A\n        style A fill:#f00\n    }\n", 4, 'only at the top level'];
        yield 'class inside a composite' => ["stateDiagram-v2\n    state C {\n        A --> B:::hot\n    }\n", 3, 'only at the top level'];
        yield 'class of a start' => ["stateDiagram-v2\n    [*]:::hot --> A\n", 2, 'A class on "[*]" is not supported'];
        yield 'class of a state alone' => ["stateDiagram-v2\n    A:::hot\n", 2, 'Mermaid gives no class to a state written alone'];
        yield 'unknown property' => ["stateDiagram-v2\n    state A\n    style A font-size:20px\n", 3, 'Unsupported style property "font-size"'];
        yield 'styles alone' => ["stateDiagram-v2\n    class A hot\n", 1, 'A state diagram must declare at least one state'];
    }

    #[DataProvider('rejected')]
    public function testAStyleMermaidWouldDrawOtherwiseIsRejectedAtItsLine(string $source, int $lineNumber, string $message): void
    {
        try {
            (new StateDiagramParser())->parse($source);
            $this->fail('Expected a ParseException.');
        } catch (ParseException $exception) {
            $this->assertSame($lineNumber, $exception->getLineNumber());
            $this->assertStringContainsString($message, $exception->getMessage());
        }
    }

    public function testAnInlineClassIsNoPartOfADescription(): void
    {
        $this->expectException(ParseException::class);

        Diagram::fromMermaid("stateDiagram-v2\n    A:::hot : Waiting\n");
    }

    public function testLenientModeKeepsTheDescriptionAfterAnInlineClass(): void
    {
        $result = Diagram::tryFromMermaid("stateDiagram-v2\n    A:::hot : Waiting\n", strict: false);

        $this->assertStringContainsString('state "Waiting" as A', $result->getModel()?->toMermaid() ?? '');
    }

    public function testLenientModeDrawsTheStylesItCanAndDropsTheRest(): void
    {
        $result = Diagram::tryFromMermaid("stateDiagram-v2\n    A --> B:::hot\n    classDef hot fill:#f00\n    classDef default fill:#fff\n    style C fill:#00f\n", strict: false);

        $this->assertTrue($result->isSuccess(), (string) $result->getDiagnostic()?->message);
        $this->assertSame([4, 5], array_map(static fn ($warning): int => $warning->lineNumber(), $result->getWarnings()));
        $this->assertStringEndsWith("    classDef hot fill:#f00\n    class B hot\n", $result->getModel()?->toMermaid() ?? '');
    }

    public function testTheBuilderTakesTheSameStatements(): void
    {
        $diagram = (new StateDiagramBuilder())
            ->composite('Busy', static fn (StateDiagramBuilder $inner) => $inner->state('Working'))
            ->classDef('hot', 'fill:#fee2e2')
            ->classDef('hot', new Style(['stroke' => '#b91c1c']))
            ->addClass('hot', 'Working', 'Idle')
            ->addClass('calm', 'Idle')
            ->addClass('hot', 'Idle')
            ->style('Idle', 'color:#14532d')
            ->style('Idle', 'font-weight:bold')
            ->build();

        $this->assertSame(['Busy', 'Idle'], array_map(static fn (State $state): string => $state->id, $diagram->states));
        $this->assertSame('fill:#fee2e2,stroke:#b91c1c', $diagram->styles->classDefs['hot']->toMermaid());
        $this->assertSame(['Working' => ['hot'], 'Idle' => ['calm', 'hot']], $diagram->styles->classes);
        // A second style takes the place of the first, as in Mermaid and the parser.
        $this->assertSame('font-weight:bold', $diagram->styles->styles['Idle']->toMermaid());
        $parsed = (new StateDiagramParser())->parse("stateDiagram-v2\n    state Idle\n    style Idle color:#14532d\n    style Idle font-weight:bold\n");
        $this->assertSame('font-weight:bold', $parsed->styles->styles['Idle']->toMermaid());
    }

    public function testTheModelStylesOnlyTheStatesMermaidStyles(): void
    {
        $plain = [new State('A', 'A')];
        $composite = [new State('C', 'C', composite: new StateDiagram(Direction::TopToBottom, [new State('A', 'A')], []))];
        $nested = [new State('C', 'C', composite: new StateDiagram(Direction::TopToBottom, [new State('A', 'A')], [], styles: new StyleSheet(styles: ['A' => new Style(['fill' => 'red'])])))];
        foreach ([
            'State style references unknown state "B".' => [$plain, new StyleSheet(styles: ['B' => new Style(['fill' => 'red'])])],
            'State style references composite state "C": Mermaid draws no style on a composite state.' => [$composite, new StyleSheet(classes: ['C' => ['hot']])],
            'State class name "my-class" is not a word: Mermaid reads no hyphen in it.' => [$plain, new StyleSheet(classes: ['A' => ['my-class']])],
            'A state diagram takes no "default" class: Mermaid rejects "classDef default" there.' => [$plain, new StyleSheet(['Default' => new Style(['fill' => 'red'])])],
            'Composite state "C" holds styles: Mermaid reads classDef, class and style only at the top level of a state diagram.' => [$nested, new StyleSheet()],
        ] as $message => [$states, $styles]) {
            try {
                new StateDiagram(Direction::TopToBottom, $states, [], styles: $styles);
                $this->fail('Expected an InvalidArgumentException for: '.$message);
            } catch (InvalidArgumentException $exception) {
                $this->assertSame($message, $exception->getMessage());
            }
        }
        $this->assertSame(['A' => ['hot']], (new StateDiagram(Direction::TopToBottom, $composite, [], styles: new StyleSheet(classes: ['A' => ['hot']])))->styles->classes, 'A state inside a composite takes a style.');
    }

    public function testAStateIsDrawnWithTheThemeUnderItsStyle(): void
    {
        $scene = $this->layout("stateDiagram-v2\n    Plain --> Styled\n    Styled --> Pick\n    state Pick <<choice>>\n    state Split <<fork>>\n    Pick --> Split\n    classDef dark fill:#1f2937\n    class Pick,Split dark\n    style Styled fill:#fde68a,stroke:#b45309,stroke-width:3px,stroke-dasharray:4 2,color:#7c2d12,font-weight:bold\n");
        $theme = Theme::default();

        $plain = $this->rect($scene, $theme->nodeFillColor);
        $this->assertSame([$theme->nodeStrokeColor, LineStyle::Solid], [$plain->style->stroke, $plain->style->lineStyle]);
        $styled = $this->rect($scene, '#fde68a');
        $this->assertSame(['#b45309', 3.0, LineStyle::Dashed], [$styled->style->stroke, $styled->style->strokeWidth, $styled->style->lineStyle]);
        $this->assertGreaterThan($plain->width, $styled->width, 'A bold label gets the room it needs.');
        $this->rect($scene, '#1f2937');
        $this->assertCount(1, array_filter($scene->nodes, static fn ($node): bool => $node instanceof PathNode && '#1f2937' === $node->style->fill));

        $text = $this->text($scene, 'Styled');
        $this->assertSame(['#7c2d12', FontWeight::Bold], [$text->style->fill, $text->style->fontWeight]);
        $this->assertSame([$theme->textColor, FontWeight::Normal], [$this->text($scene, 'Plain')->style->fill, $this->text($scene, 'Plain')->style->fontWeight]);
    }

    public function testAStateInsideACompositeIsDrawnWithItsStyle(): void
    {
        $scene = $this->layout("stateDiagram-v2\n    state Busy {\n        state Working\n    }\n    style Working fill:#fee2e2\n");

        $this->assertNotNull($this->findRect($scene->nodes, '#fee2e2'));
    }

    private function layout(string $source): Scene
    {
        return (new StateLayoutEngine())->layout((new StateDiagramParser())->parse($source), Theme::default());
    }

    private function rect(Scene $scene, string $fill): RectNode
    {
        return $this->findRect($scene->nodes, $fill) ?? throw new \LogicException('No rectangle filled '.$fill);
    }

    /**
     * @param list<\Atelier\Diagram\Scene\NodeInterface> $nodes
     */
    private function findRect(array $nodes, string $fill): ?RectNode
    {
        foreach ($nodes as $node) {
            if ($node instanceof RectNode && $fill === $node->style->fill) {
                return $node;
            }
            if ($node instanceof \Atelier\Diagram\Scene\GroupNode && null !== $found = $this->findRect($node->children, $fill)) {
                return $found;
            }
        }

        return null;
    }

    private function text(Scene $scene, string $text): TextNode
    {
        foreach ($scene->nodes as $node) {
            if ($node instanceof TextNode && $text === $node->text) {
                return $node;
            }
        }

        throw new \LogicException('No text '.$text);
    }
}
