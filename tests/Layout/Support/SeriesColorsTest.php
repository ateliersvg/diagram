<?php

declare(strict_types=1);

namespace Atelier\Diagram\Tests\Layout\Support;

use Atelier\Diagram\Layout\Support\SeriesColors;
use Atelier\Diagram\Theme\Contrast;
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

    public function testRepeatsAreHatchedOneWayTheFirstTimeRoundAndTheOtherAfter(): void
    {
        $theme = Theme::default()->withAccentColors(['var(--a)', 'var(--b)', 'var(--c)']);
        $ink = $theme->inkOn('var(--a)');

        $hatches = SeriesColors::hatches($theme, 7);

        $this->assertSame([null, null, null], \array_slice($hatches, 0, 3));
        $this->assertSame([$ink, 45.0], $hatches[3]);
        $this->assertSame(45.0, $hatches[5][1] ?? null);
        $this->assertSame([$theme->inkOn('var(--b)'), -45.0], $hatches[6], 'The seventh takes the second color, so as not to meet the first.');
    }

    public function testDerivedColorsStandOutFromTheBackgroundAndFromTheColorTheyFollow(): void
    {
        foreach ([Theme::default(), Theme::dark(), Theme::blueprint(), Theme::mono(), Theme::neutral()] as $theme) {
            $colors = SeriesColors::of($theme, 13);
            $accents = \count($theme->accentColors);
            foreach ($colors as $index => $color) {
                $this->assertGreaterThanOrEqual(3.0, Contrast::ratio($color, $theme->backgroundColor), $color);
                if ($index > $accents && !\in_array($color, \array_slice($colors, 0, $index), true)) {
                    $this->assertGreaterThanOrEqual(25.0, Contrast::distance($color, $colors[$index - 1]), $colors[$index - 1].' then '.$color);
                }
            }
        }
    }

    public function testAColorTooCloseToTheOneBeforeWaitsForTheNext(): void
    {
        // Pale versions of three near blues: each round's colors sit close to one another.
        $theme = Theme::default()->withAccentColors(['#1d4ed8', '#1e40af', '#2563eb']);

        $colors = SeriesColors::of($theme, 12);

        $this->assertSame(\array_slice($theme->accentColors, 0, 3), \array_slice($colors, 0, 3));
        $this->assertCount(\count($colors), $colors);
    }
}
