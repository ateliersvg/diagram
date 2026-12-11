<?php

declare(strict_types=1);

namespace Atelier\Diagram\Tests\Model;

use Atelier\Diagram\Exception\InvalidArgumentException;
use Atelier\Diagram\Model\Style;
use Atelier\Diagram\Model\StyleSheet;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(Style::class)]
#[CoversClass(StyleSheet::class)]
final class StyleTest extends TestCase
{
    public function testAStyleReadsAndWritesTheMermaidForm(): void
    {
        $style = Style::fromMermaid(' fill:#fde68a , stroke : #b45309,stroke-width:2px,stroke-dasharray: 5 5,color:white,font-weight:bold');

        $this->assertSame('fill:#fde68a,stroke:#b45309,stroke-width:2px,stroke-dasharray:5 5,color:white,font-weight:bold', $style->toMermaid());
        $this->assertSame(['#fde68a', '#b45309', 'white', 2.0, true, true], [$style->fill(), $style->stroke(), $style->color(), $style->strokeWidth(), $style->dashed(), $style->bold()]);
    }

    public function testAPropertyLeftOutReadsAsNull(): void
    {
        $style = new Style(['stroke-dasharray' => 'none', 'font-weight' => '400']);

        $this->assertSame([null, null, null, null, false, false], [$style->fill(), $style->stroke(), $style->color(), $style->strokeWidth(), $style->dashed(), $style->bold()]);
        $this->assertNull((new Style(['fill' => 'red']))->dashed());
        $this->assertNull((new Style(['fill' => 'red']))->bold());
        $this->assertTrue((new Style(['font-weight' => '700']))->bold());
    }

    public function testAStyleOnTopReplacesTheSameProperties(): void
    {
        $style = Style::fromMermaid('fill:#fff,stroke:#000')->with(Style::fromMermaid('stroke:red,color:blue'));

        $this->assertSame('fill:#fff,stroke:red,color:blue', $style->toMermaid());
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function unreadable(): iterable
    {
        yield 'unknown property' => ['font-size:20px', 'Unsupported style property "font-size"; supported: fill, stroke, color, stroke-width, stroke-dasharray, font-weight.'];
        yield 'rgb colour' => ['fill:rgb(1', 'Style property "fill" cannot take "rgb(1".'];
        yield 'width in em' => ['stroke-width:2em', 'Style property "stroke-width" cannot take "2em".'];
        yield 'no value' => ['fill:', 'Style "fill:" is not a list of property:value pairs.'];
        yield 'no colon' => ['interpolate basis', 'Style "interpolate basis" is not a list of property:value pairs.'];
    }

    #[DataProvider('unreadable')]
    public function testAStyleOutsideTheSupportedPropertiesIsRejected(string $text, string $message): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage($message);

        Style::fromMermaid($text);
    }

    public function testAStyleSetsAProperty(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Style must set at least one property.');

        new Style([]);
    }

    public function testAnElementTakesTheDefaultClassThenItsClassesInTheOrderGivenThenItsOwnStyle(): void
    {
        $sheet = new StyleSheet(
            classDefs: ['b' => new Style(['fill' => 'blue', 'stroke' => 'blue']), 'default' => new Style(['fill' => 'white', 'color' => 'black']), 'a' => new Style(['fill' => 'red'])],
            classes: ['X' => ['a', 'b'], 'W' => ['b', 'a'], 'Y' => ['outside']],
            styles: ['X' => new Style(['stroke' => 'green']), 'Z' => new Style(['fill' => 'gray'])],
        );

        $this->assertSame('fill:blue,color:black,stroke:green', $sheet->forElement('X')?->toMermaid());
        $this->assertSame('fill:red,color:black,stroke:blue', $sheet->forElement('W')?->toMermaid());
        $this->assertSame('fill:white,color:black', $sheet->forElement('Y')?->toMermaid());
        $this->assertSame('fill:gray,color:black', $sheet->forElement('Z')?->toMermaid());
        $this->assertNull((new StyleSheet(classes: ['Y' => ['outside']]))->forElement('Y'));
        $this->assertSame('fill:gray', (new StyleSheet(styles: ['Z' => new Style(['fill' => 'gray'])]))->forElement('Z')?->toMermaid());
    }

    public function testALinkTakesTheDefaultLinkStyleThenItsOwn(): void
    {
        $sheet = new StyleSheet(linkStyles: [1 => new Style(['stroke' => 'red'])], defaultLinkStyle: new Style(['stroke' => 'gray', 'stroke-width' => '2']));

        $this->assertSame('stroke:gray,stroke-width:2', $sheet->forLink(0)?->toMermaid());
        $this->assertSame('stroke:red,stroke-width:2', $sheet->forLink(1)?->toMermaid());
        $this->assertSame('stroke:red', (new StyleSheet(linkStyles: [1 => new Style(['stroke' => 'red'])]))->forLink(1)?->toMermaid());
        $this->assertNull((new StyleSheet())->forLink(0));
    }

    public function testAnEmptySheetSaysSo(): void
    {
        $this->assertTrue((new StyleSheet())->isEmpty());
        $this->assertFalse((new StyleSheet(defaultLinkStyle: new Style(['stroke' => 'red'])))->isEmpty());
    }

    public function testAClassNameIsAnIdentifier(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Style class name "two words" is not a supported identifier.');

        new StyleSheet(classes: ['A' => ['two words']]);
    }

    public function testALinkIndexIsNotNegative(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Link style index -1 is negative.');

        new StyleSheet(linkStyles: [-1 => new Style(['stroke' => 'red'])]);
    }
}
