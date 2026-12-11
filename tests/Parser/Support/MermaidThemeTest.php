<?php

declare(strict_types=1);

namespace Atelier\Diagram\Tests\Parser\Support;

use Atelier\Diagram\Parser\Support\MermaidTheme;
use Atelier\Diagram\Theme\Theme;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(MermaidTheme::class)]
final class MermaidThemeTest extends TestCase
{
    public function testConstructorIsPrivateStaticOnlyHelper(): void
    {
        $class = new \ReflectionClass(MermaidTheme::class);
        $constructor = $class->getConstructor();

        $this->assertNotNull($constructor);
        $this->assertTrue($constructor->isPrivate());

        $instance = $class->newInstanceWithoutConstructor();
        $constructor->invoke($instance);
        $this->assertInstanceOf(MermaidTheme::class, $instance);
    }

    public function testThreeMermaidThemesHaveAPreset(): void
    {
        $this->assertEquals(Theme::default(), MermaidTheme::preset('default'));
        $this->assertEquals(Theme::dark(), MermaidTheme::preset('dark'));
        $this->assertEquals(Theme::neutral(), MermaidTheme::preset('neutral'));
    }

    public function testForestBaseAndUnknownNamesHaveNoPreset(): void
    {
        $this->assertNull(MermaidTheme::preset('forest'));
        $this->assertNull(MermaidTheme::preset('base'));
        $this->assertNull(MermaidTheme::preset('Dark'));
    }

    public function testNamesAPresetMermaidKnowsAndNothingElse(): void
    {
        $this->assertSame('default', MermaidTheme::nameOf(Theme::default()));
        $this->assertSame('dark', MermaidTheme::nameOf(Theme::dark()));
        $this->assertSame('neutral', MermaidTheme::nameOf(Theme::neutral()));
        $this->assertNull(MermaidTheme::nameOf(Theme::blueprint()));
        $this->assertNull(MermaidTheme::nameOf(Theme::dark()->withFont('Inter, sans-serif')));
    }
}
