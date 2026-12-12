<?php

declare(strict_types=1);

namespace Atelier\Diagram\Tests\Support;

use Atelier\Diagram\Layout\Support\ThemeTextMeasurer;
use Atelier\Diagram\Scene\Scene;
use Atelier\Diagram\Scene\Style\TextAnchor;
use Atelier\Diagram\Scene\TextNode;
use Atelier\Diagram\Theme\Theme;

/**
 * Where the text of a scene lies, measured as the layouts measure it.
 */
final class SceneText
{
    private function __construct()
    {
    }

    /**
     * The left and right edges of a text node.
     *
     * @return array{float, float}
     */
    public static function span(TextNode $node, Theme $theme): array
    {
        $width = ThemeTextMeasurer::for($theme)->measureLine($node->text, $node->style->fontSize, $node->style->fontWeight)->width;
        $left = match ($node->style->anchor) {
            TextAnchor::Start => $node->x,
            TextAnchor::Middle => $node->x - $width / 2.0,
            TextAnchor::End => $node->x - $width,
        };

        return [$left, $left + $width];
    }

    /**
     * The text nodes that reach past the left or right edge of the canvas.
     *
     * @return list<string>
     */
    public static function cropped(Scene $scene, Theme $theme): array
    {
        $cropped = [];
        foreach ($scene->nodes as $node) {
            if ($node instanceof TextNode) {
                [$left, $right] = self::span($node, $theme);
                if ($left < 0.0 || $right > $scene->width) {
                    $cropped[] = $node->text;
                }
            }
        }

        return $cropped;
    }

    public static function find(Scene $scene, string $text): ?TextNode
    {
        foreach ($scene->nodes as $node) {
            if ($node instanceof TextNode && $node->text === $text) {
                return $node;
            }
        }

        return null;
    }
}
