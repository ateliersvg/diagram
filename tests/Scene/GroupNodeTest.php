<?php

declare(strict_types=1);

namespace Atelier\Diagram\Tests\Scene;

use Atelier\Diagram\Renderer\Svg\SvgRenderer;
use Atelier\Diagram\Scene\GroupNode;
use Atelier\Diagram\Scene\RectNode;
use Atelier\Diagram\Scene\Scene;
use Atelier\Diagram\Scene\Style\ShapeStyle;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(GroupNode::class)]
#[CoversClass(SvgRenderer::class)]
final class GroupNodeTest extends TestCase
{
    public function testATranslatedGroupIsRenderedWithATransform(): void
    {
        $child = new RectNode(0.0, 0.0, 10.0, 10.0, ShapeStyle::filled('#000000'));
        $renderer = new SvgRenderer();

        $this->assertStringContainsString('<g transform="translate(12.5 -3)">', $renderer->render(new Scene(100.0, 100.0, null, [new GroupNode([$child], translateX: 12.5, translateY: -3.0)])));
        $this->assertStringContainsString('<g>', $renderer->render(new Scene(100.0, 100.0, null, [new GroupNode([$child])])));
    }
}
