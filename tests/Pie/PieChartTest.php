<?php

declare(strict_types=1);

namespace Atelier\Diagram\Tests\Pie;

use Atelier\Diagram\Diagram;
use Atelier\Diagram\Exception\InvalidArgumentException;
use Atelier\Diagram\Exception\ParseException;
use Atelier\Diagram\Layout\Pie\PieLayoutEngine;
use Atelier\Diagram\Model\Title;
use Atelier\Diagram\Parser\PieChartParser;
use Atelier\Diagram\Pie\PieChart;
use Atelier\Diagram\Pie\PieChartBuilder;
use Atelier\Diagram\Pie\PieSlice;
use Atelier\Diagram\Renderer\Markdown\PieChartSerializer;
use Atelier\Diagram\Scene\CircleNode;
use Atelier\Diagram\Scene\PathNode;
use Atelier\Diagram\Scene\Scene;
use Atelier\Diagram\Scene\TextNode;
use Atelier\Diagram\Theme\Theme;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(PieChart::class)]
#[CoversClass(PieSlice::class)]
#[CoversClass(PieChartBuilder::class)]
#[CoversClass(PieChartParser::class)]
#[CoversClass(PieChartSerializer::class)]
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

    public function testColorsCycleThroughTheThemeAccents(): void
    {
        $builder = new PieChartBuilder();
        $accents = Theme::default()->accentColors;
        foreach (array_keys([...$accents, 'one more']) as $index) {
            $builder->slice('S'.$index, 1);
        }
        $slices = array_values(array_filter($this->layout($builder)->nodes, static fn ($node): bool => $node instanceof PathNode));

        $this->assertSame($accents[0], $slices[\count($accents)]->style->fill);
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
