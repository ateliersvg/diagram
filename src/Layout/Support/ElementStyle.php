<?php

declare(strict_types=1);

namespace Atelier\Diagram\Layout\Support;

use Atelier\Diagram\Model\LineStyle;
use Atelier\Diagram\Model\Style;
use Atelier\Diagram\Scene\Style\ShapeStyle;
use Atelier\Diagram\Scene\Style\TextStyle;
use Atelier\Layout\Text\FontWeight;

/**
 * Puts the resolved Mermaid style of an element on top of the theme: the
 * fill, stroke, stroke width and dash of its shape, the colour and weight
 * of its text. What the style does not set keeps the theme value.
 *
 * @internal
 */
final class ElementStyle
{
    public static function shape(?Style $style, ShapeStyle $theme): ShapeStyle
    {
        if (null === $style) {
            return $theme;
        }

        return new ShapeStyle(
            $style->fill() ?? $theme->fill,
            $style->stroke() ?? $theme->stroke,
            $style->strokeWidth() ?? $theme->strokeWidth,
            match ($style->dashed()) {
                true => LineStyle::Dashed,
                false => LineStyle::Solid,
                null => $theme->lineStyle,
            },
            null === $style->fill() ? $theme->opacity : null,
            $theme->strokeLineCap,
            $theme->strokeLineJoin,
        );
    }

    public static function text(?Style $style, TextStyle $theme): TextStyle
    {
        if (null === $style) {
            return $theme;
        }

        return new TextStyle($theme->fontFamily, $theme->fontSize, self::weight($style, $theme->fontWeight), $theme->anchor, $style->color() ?? $theme->fill);
    }

    public static function weight(?Style $style, FontWeight $theme = FontWeight::Normal): FontWeight
    {
        return match ($style?->bold()) {
            true => FontWeight::Bold,
            false => FontWeight::Normal,
            null => $theme,
        };
    }
}
