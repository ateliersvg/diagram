<?php

declare(strict_types=1);

namespace Atelier\Diagram\Tests\Layout\Support;

use Atelier\Diagram\Layout\Support\SeriesColors;
use Atelier\Diagram\Theme\Theme;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(SeriesColors::class)]
final class SeriesColorsTest extends TestCase
{
    public function testConstructorIsPrivateStaticOnlyHelper(): void
    {
        $class = new \ReflectionClass(SeriesColors::class);
        $constructor = $class->getConstructor();
        $this->assertNotNull($constructor);
        $this->assertTrue($constructor->isPrivate());

        $instance = $class->newInstanceWithoutConstructor();
        $constructor->invoke($instance);
        $this->assertInstanceOf(SeriesColors::class, $instance);
    }

    public function testAShortSeriesTakesTheAccentsAsTheyAre(): void
    {
        $theme = Theme::default();

        $this->assertSame(\array_slice($theme->accentColors, 0, 4), SeriesColors::of($theme, 4));
        $this->assertSame([], SeriesColors::of($theme, 0));
    }

    public function testColorsItCannotReadRepeatButNeverEndOnTheFirstOne(): void
    {
        $theme = Theme::default()->withAccentColors(['var(--a)', 'var(--b)', 'var(--c)']);

        $this->assertSame(['var(--a)', 'var(--b)', 'var(--c)', 'var(--a)', 'var(--b)', 'var(--c)', 'var(--b)'], SeriesColors::of($theme, 7));
        $this->assertSame(['var(--a)', 'var(--b)', 'var(--c)', 'var(--a)', 'var(--b)'], SeriesColors::of($theme, 5));
    }

    public function testTwoColorsAlternateAsBestTheyCan(): void
    {
        $theme = Theme::default()->withAccentColors(['var(--a)', 'var(--b)']);

        $this->assertSame(['var(--a)', 'var(--b)', 'var(--a)'], SeriesColors::of($theme, 3));
    }
}
