<?php

declare(strict_types=1);

namespace Atelier\Diagram\Tests\Theme;

use Atelier\Diagram\Theme\Contrast;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(Contrast::class)]
final class ContrastTest extends TestCase
{
    public function testConstructorIsPrivateStaticOnlyHelper(): void
    {
        $class = new \ReflectionClass(Contrast::class);
        $constructor = $class->getConstructor();

        $this->assertNotNull($constructor);
        $this->assertTrue($constructor->isPrivate());

        $instance = $class->newInstanceWithoutConstructor();
        $constructor->invoke($instance);
        $this->assertInstanceOf(Contrast::class, $instance);
    }

    public function testRatioRunsFromOneToTwentyOne(): void
    {
        $this->assertEqualsWithDelta(21.0, Contrast::ratio('#000000', '#ffffff'), 1e-9);
        $this->assertEqualsWithDelta(21.0, Contrast::ratio('#ffffff', '#000000'), 1e-9);
        $this->assertEqualsWithDelta(1.0, Contrast::ratio('#2563eb', '#2563eb'), 1e-9);
    }

    public function testDistanceIsTheCie76DifferenceOfTwoColors(): void
    {
        $this->assertEqualsWithDelta(100.0, Contrast::distance('#000000', '#ffffff'), 1e-3);
        $this->assertEqualsWithDelta(0.0, Contrast::distance('#2563eb', 'rgb(37, 99, 235)'), 1e-9);
        $this->assertEqualsWithDelta(53.585, Contrast::distance('#808080', 'black'), 1e-3);
        $this->assertEqualsWithDelta(170.585, Contrast::distance('#ff0000', '#00ff00'), 1e-3);
        $this->assertNull(Contrast::distance('none', '#ffffff'));
        $this->assertNull(Contrast::distance('#ffffff', 'var(--ink)'));
    }

    public function testRatioMatchesKnownWcagValues(): void
    {
        $this->assertEqualsWithDelta(4.54, Contrast::ratio('#767676', '#ffffff'), 0.01);
        $this->assertEqualsWithDelta(5.17, Contrast::ratio('#2563eb', '#ffffff'), 0.01);
        $this->assertEqualsWithDelta(1.36, Contrast::ratio('#d8d2c8', '#f5f3ef'), 0.01);
    }

    public function testLuminanceReadsHexNamedRgbAndHslColors(): void
    {
        $this->assertSame(1.0, Contrast::luminance('#ffffff'));
        $this->assertSame(0.0, Contrast::luminance('#000'));
        $this->assertEqualsWithDelta(0.2126, Contrast::luminance('red'), 1e-9);
        $this->assertEqualsWithDelta(0.2126, Contrast::luminance('rgb(255, 0, 0)'), 1e-9);
        $this->assertEqualsWithDelta(0.2126, Contrast::luminance('hsl(0, 100%, 50%)'), 1e-9);
        $this->assertEqualsWithDelta(0.7152, Contrast::luminance(' #00FF00 '), 1e-9);
        $this->assertEqualsWithDelta(0.0722, Contrast::luminance('#0000ff80'), 1e-9);
    }

    public function testLuminanceReadsTheFallbackOfACssVariable(): void
    {
        $this->assertSame(1.0, Contrast::luminance('var(--canvas, #ffffff)'));
        $this->assertSame(0.0, Contrast::luminance('var(--ink, var(--base, black))'));
        $this->assertNull(Contrast::luminance('var(--canvas)'));
    }

    public function testLuminanceClampsChannelsOutOfRange(): void
    {
        $this->assertEqualsWithDelta(0.2126, Contrast::luminance('rgb(300, -20, 0)'), 1e-9);
    }

    #[DataProvider('unreadableColors')]
    public function testAColorThatCannotBeReadGivesNull(string $color): void
    {
        $this->assertNull(Contrast::luminance($color));
        $this->assertNull(Contrast::ratio($color, '#ffffff'));
        $this->assertNull(Contrast::ratio('#ffffff', $color));
        $this->assertSame($color, Contrast::over($color, 0.5, '#ffffff'));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function unreadableColors(): iterable
    {
        yield 'none' => ['none'];
        yield 'transparent' => ['transparent'];
        yield 'currentColor' => ['currentColor'];
        yield 'paint server' => ['url(#gradient)'];
        yield 'not hex digits' => ['#zzzzzz'];
        yield 'five hex digits' => ['#12345'];
        yield 'empty' => [''];
    }

    public function testOverPaintsAColorAtAnOpacityOverAnother(): void
    {
        $this->assertSame('#808080', Contrast::over('#000000', 0.5, '#ffffff'));
        $this->assertSame('#2563eb', Contrast::over('#2563eb', 1.0, 'white'));
        $this->assertSame('#ffffff', Contrast::over('#2563eb', 0.0, 'white'));
        $this->assertSame('#000000', Contrast::over('#000', 2.0, '#fff'));
        $this->assertSame('#ffffff', Contrast::over('#000', -1.0, '#fff'));
        $this->assertSame('#000', Contrast::over('#000', 0.5, 'none'));
    }
}
