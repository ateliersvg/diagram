<?php

declare(strict_types=1);

namespace Atelier\Diagram\Tests\Pie;

use Atelier\Diagram\Diagram;
use Atelier\Diagram\Exception\InvalidArgumentException;
use Atelier\Diagram\Exception\ParseException;
use Atelier\Diagram\Layout\Pie\PieLayoutEngine;
use Atelier\Diagram\Layout\Support\SeriesColors;
use Atelier\Diagram\Model\Title;
use Atelier\Diagram\Parser\PieChartParser;
use Atelier\Diagram\Pie\PieChart;
use Atelier\Diagram\Pie\PieChartBuilder;
use Atelier\Diagram\Pie\PieSlice;
use Atelier\Diagram\Renderer\Markdown\PieChartSerializer;
use Atelier\Diagram\Scene\CircleNode;
use Atelier\Diagram\Scene\PathNode;
use Atelier\Diagram\Scene\RectNode;
use Atelier\Diagram\Scene\Scene;
use Atelier\Diagram\Scene\TextNode;
use Atelier\Diagram\Theme\Contrast;
use Atelier\Diagram\Theme\Theme;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(PieChart::class)]
#[CoversClass(PieSlice::class)]
#[CoversClass(PieChartBuilder::class)]
#[CoversClass(PieChartParser::class)]
#[CoversClass(PieChartSerializer::class)]
#[CoversClass(SeriesColors::class)]
#[CoversClass(PieLayoutEngine::class)]
final class PieChartTest extends TestCase
{
    private const string PRODUCT = <<<'MERMAID'
        pie showData
            title Key elements in Product X
            "Calcium" : 42.96
            'Potassium' : 50.05
            "Magnesium" : 10.01
            "Iron" :  5
        MERMAID;

    public function testAPieChartIsReadAsMermaidWritesIt(): void
    {
        $chart = (new PieChartParser())->parse(self::PRODUCT);

        $this->assertTrue($chart->showData);
        $this->assertSame('Key elements in Product X', $chart->title?->text);
        $this->assertSame(
            [['Calcium', 42.96], ['Potassium', 50.05], ['Magnesium', 10.01], ['Iron', 5.0]],
            array_map(static fn (PieSlice $slice): array => [$slice->label, $slice->value], $chart->slices),
        );
        $this->assertEqualsWithDelta(108.02, $chart->total(), 1e-9);
    }

    public function testTheHeaderLineMayCarryTheTitle(): void
    {
        $chart = (new PieChartParser())->parse("pie title Pets adopted by volunteers\n    \"Dogs\" : 386\n");
        $this->assertSame('Pets adopted by volunteers', $chart->title?->text);
        $this->assertFalse($chart->showData);

        $chart = (new PieChartParser())->parse("---\ntitle: From the frontmatter\n---\npie\n    \"Dogs\" : 386\n");
        $this->assertSame('From the frontmatter', $chart->title?->text);
    }

    public function testAPieChartIsWrittenBackTheSame(): void
    {
        $mermaid = Diagram::fromMermaid(self::PRODUCT)->toMermaid();

        $this->assertSame("pie showData\n    title Key elements in Product X\n    \"Calcium\" : 42.96\n    \"Potassium\" : 50.05\n    \"Magnesium\" : 10.01\n    \"Iron\" : 5\n", $mermaid);
        $this->assertSame($mermaid, Diagram::fromMermaid($mermaid)->toMermaid());
        $this->assertSame("pie\n    \"Huge\" : 100000000000000000000\n    \"Tiny\" : 0.000001\n", Diagram::pie()->slice('Huge', 1e20)->slice('Tiny', 1e-6)->diagram()->toMermaid());
    }

    /**
     * @return iterable<string, array{string, int, string}>
     */
    public static function rejected(): iterable
    {
        yield 'negative value' => ["pie\n    \"A\" : -1\n", 2, 'Pie slice "A" must have a value of zero or more, got -1'];
        yield 'value Mermaid cannot read' => ["pie\n    \"A\" : .5\n", 2, 'Unsupported pie chart syntax'];
        yield 'empty label' => ["pie\n    \"\" : 1\n", 2, 'Pie slice label must not be empty'];
        yield 'same label twice' => ["pie\n    \"A\" : 1\n    \"A\" : 2\n", 3, 'Duplicate pie slice "A"'];
        yield 'every value zero' => ["pie\n    \"A\" : 0\n", 1, 'Pie chart values must not all be zero'];
        yield 'no slice' => ["pie\n", 1, 'Pie chart must contain at least one slice'];
        yield 'another header' => ["pie chart\n    \"A\" : 1\n", 1, 'Expected "pie", "pie showData" or "pie title Text" header'];
    }

    #[DataProvider('rejected')]
    public function testWhatMermaidWouldNotDrawIsRejectedAtItsLine(string $source, int $lineNumber, string $message): void
    {
        try {
            (new PieChartParser())->parse($source);
            $this->fail('Expected a ParseException.');
        } catch (ParseException $exception) {
            $this->assertSame($lineNumber, $exception->getLineNumber());
            $this->assertStringContainsString($message, $exception->getMessage());
        }
    }

    public function testAParserNeedsAHeader(): void
    {
        $this->expectException(ParseException::class);

        (new PieChartParser())->parse('');
    }

    public function testTheModelChecksWhatTheBuilderChecks(): void
    {
        foreach ([
            'Pie chart must contain at least one slice.' => static fn (): PieChart => new PieChart([]),
            'Duplicate pie slice "A".' => static fn (): PieChart => new PieChart([new PieSlice('A', 1.0), new PieSlice('A', 2.0)]),
            'Pie slice label must be non-empty.' => static fn (): PieSlice => new PieSlice(' ', 1.0),
            'Pie slice "A" must have a value of zero or more, got INF.' => static fn (): PieSlice => new PieSlice('A', \INF),
            'Pie chart must contain at least one slice' => static fn (): PieChart => (new PieChartBuilder())->build(),
        ] as $message => $build) {
            try {
                $build();
                $this->fail('Expected an InvalidArgumentException.');
            } catch (InvalidArgumentException $exception) {
                $this->assertStringStartsWith($message, $exception->getMessage());
            }
        }
    }

    public function testALabelWithADoubleQuoteCannotBeWritten(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Cannot render pie chart to Mermaid: label of slice "6" pipe" contains a line break or a double quote.');

        (new PieChartSerializer())->serialize(new PieChart([new PieSlice('6" pipe', 1.0)], new Title('Pipes')));
    }

    public function testEachSliceIsAnArcClockwiseFromTwelveOClock(): void
    {
        $scene = $this->layout((new PieChartBuilder())->slice('A', 1)->slice('B', 3));
        $slices = array_values(array_filter($scene->nodes, static fn ($node): bool => $node instanceof PathNode));
        $accents = Theme::default()->accentColors;

        $this->assertCount(2, $slices);
        // A, a quarter: from the top to three o'clock, the short arc; B: the long way back.
        $this->assertMatchesRegularExpression('/^M (\S+) (\S+) L \1 \S+ A \S+ \S+ 0 0 1 \S+ \2 Z$/', $slices[0]->data);
        $this->assertMatchesRegularExpression('/ 0 1 1 /', $slices[1]->data);
        $this->assertSame([$accents[0], $accents[1]], [$slices[0]->style->fill, $slices[1]->style->fill]);
        $this->assertSame(['25%', '75%'], $this->texts($scene, '/%$/'));
    }

    public function testAWholePieIsACircleAndAnEmptySliceIsNotDrawn(): void
    {
        $scene = $this->layout((new PieChartBuilder())->slice('All', 2)->slice('None', 0));

        $this->assertCount(1, array_filter($scene->nodes, static fn ($node): bool => $node instanceof CircleNode));
        $this->assertCount(0, array_filter($scene->nodes, static fn ($node): bool => $node instanceof PathNode));
        $this->assertSame(['100%'], $this->texts($scene, '/%$/'));
        $this->assertContains('None', $this->texts($scene, '/^None$/'));
    }

    public function testANarrowSliceHasNoPercentageAndTheLegendGivesTheValuesWhenAsked(): void
    {
        $scene = $this->layout((new PieChartBuilder())->title('Shares')->showData()->slice('Wide', 96)->slice('Narrow', 4));

        $this->assertSame(['96%'], $this->texts($scene, '/%$/'));
        $this->assertSame(['Wide [96]', 'Narrow [4]'], $this->texts($scene, '/\[/'));
        $this->assertSame('Shares', $scene->title);
        $this->assertSame(['Shares'], $this->texts($scene, '/^Shares$/'));
    }

    /**
     * @return iterable<string, array{Theme, int}>
     */
    public static function presets(): iterable
    {
        yield 'default' => [Theme::default(), 12];
        yield 'dark' => [Theme::dark(), 12];
        yield 'blueprint' => [Theme::blueprint(), 12];
        yield 'neutral' => [Theme::neutral(), 12];
        yield 'mono' => [Theme::mono(), 6];
    }

    #[DataProvider('presets')]
    public function testSlicesPastTheAccentsKeepColorsOfTheirOwn(Theme $theme, int $distinct): void
    {
        $builder = new PieChartBuilder();
        foreach (range('A', 'M') as $label) {
            $builder->slice($label, 1);
        }
        $scene = (new PieLayoutEngine())->layout($builder->build(), $theme);
        $fills = array_map(static fn (PathNode $slice): string => (string) $slice->style->fill, array_values(array_filter($scene->nodes, static fn ($node): bool => $node instanceof PathNode)));
        $swatches = array_map(static fn (RectNode $swatch): string => (string) $swatch->style->fill, array_values(array_filter($scene->nodes, static fn ($node): bool => $node instanceof RectNode)));

        $this->assertCount(13, $fills);
        $this->assertSame($fills, $swatches, 'The legend names each slice by its color.');
        $this->assertSame(\array_slice($theme->accentColors, 0, 6), \array_slice($fills, 0, 6));
        foreach ($fills as $index => $fill) {
            $this->assertGreaterThanOrEqual(12.0, Contrast::distance($fill, $fills[($index + 1) % 13]), 'Neighbouring slices, the last and the first too, differ.');
        }
        $unique = array_values(array_unique($fills));
        $this->assertGreaterThanOrEqual($distinct, \count($unique));
        foreach ($unique as $index => $fill) {
            foreach (\array_slice($unique, $index + 1) as $other) {
                if (\in_array($fill, $theme->accentColors, true) && \in_array($other, $theme->accentColors, true)) {
                    continue; // The accents are the theme's own choice.
                }
                $this->assertGreaterThanOrEqual(12.0, Contrast::distance($fill, $other), $fill.' and '.$other.' look alike.');
            }
        }
        $labels = array_values(array_filter($scene->nodes, static fn ($node): bool => $node instanceof TextNode && str_ends_with($node->text, '%')));
        foreach ($labels as $index => $label) {
            $this->assertGreaterThanOrEqual(4.5, Contrast::ratio($label->style->fill, $fills[$index]), 'The share reads on its slice.');
        }

        // Past the palette, a color comes back hatched, so slice and swatch still pair up.
        $marks = static fn (array $nodes): array => array_map(static fn (PathNode|RectNode $node): string => $node->style->fill.' '.$node->style->hatch.' '.$node->style->hatchAngle, $nodes);
        $slices = $marks(array_values(array_filter($scene->nodes, static fn ($node): bool => $node instanceof PathNode)));
        $this->assertSame($slices, $marks(array_values(array_filter($scene->nodes, static fn ($node): bool => $node instanceof RectNode))));
        $this->assertCount(13, array_unique($slices));
        $derived = static fn (string $color): bool => !\in_array($color, $theme->accentColors, true);
        foreach ($fills as $index => $fill) {
            $this->assertGreaterThanOrEqual(3.0, Contrast::ratio($fill, $theme->backgroundColor), $fill.' fades into the background.');
            if ($index > 0 && $derived($fill) && $derived($fills[$index - 1])) {
                $this->assertGreaterThanOrEqual(25.0, Contrast::distance($fill, $fills[$index - 1]), 'Neighbouring derived colors differ clearly.');
            }
        }
    }

    /**
     * @return iterable<string, array{Theme, list<int>}>
     */
    public static function piesWithAnEmptySlice(): iterable
    {
        yield 'mono, an empty first slice' => [Theme::mono(), [0, 1, 1, 1, 1, 1, 1, 1, 1]];
        yield 'default, an empty first slice of 29' => [Theme::default(), [0, ...array_fill(0, 28, 1)]];
        yield 'default, empty slices in the middle' => [Theme::default(), [1, 1, 0, 1, 1, 1, 1, 0, 1]];
    }

    /**
     * @param list<int> $values
     */
    #[DataProvider('piesWithAnEmptySlice')]
    public function testTheColorsGoRoundTheDrawnSlicesOnly(Theme $theme, array $values): void
    {
        $builder = new PieChartBuilder();
        foreach ($values as $index => $value) {
            $builder->slice('S'.$index, $value);
        }
        $scene = (new PieLayoutEngine())->layout($builder->build(), $theme);
        $mark = static fn (PathNode|RectNode $node): string => $node->style->fill.' '.$node->style->hatch.' '.$node->style->hatchAngle;
        $slices = array_map($mark, array_values(array_filter($scene->nodes, static fn ($node): bool => $node instanceof PathNode)));
        $swatches = array_map($mark, array_values(array_filter($scene->nodes, static fn ($node): bool => $node instanceof RectNode)));

        $this->assertCount(\count(array_filter($values)), $slices);
        foreach ($slices as $index => $slice) {
            $this->assertNotSame($slice, $slices[($index + 1) % \count($slices)], 'Neighbouring slices, the last and the first too, differ.');
        }
        $this->assertCount(\count($values), array_unique($swatches));
    }

    private function layout(PieChartBuilder $builder): Scene
    {
        return (new PieLayoutEngine())->layout($builder->build(), Theme::default());
    }

    /**
     * @return list<string>
     */
    private function texts(Scene $scene, string $pattern): array
    {
        $texts = [];
        foreach ($scene->nodes as $node) {
            if ($node instanceof TextNode && 1 === preg_match($pattern, $node->text)) {
                $texts[] = $node->text;
            }
        }

        return $texts;
    }
}
