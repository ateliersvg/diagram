<?php

declare(strict_types=1);

namespace Atelier\Diagram\Layout\Support;

use Atelier\Diagram\Model\LineStyle;
use Atelier\Diagram\Model\Style;
use Atelier\Diagram\Scene\Style\ShapeStyle;
use Atelier\Diagram\Scene\Style\TextStyle;
use Atelier\Diagram\Theme\Theme;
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

    /**
     * A style that sets a fill but no colour gets the theme's text or
     * background colour, whichever reads better on that fill.
     */
    public static function text(?Style $style, TextStyle $base, ?Theme $theme = null): TextStyle
    {
        if (null === $style) {
            return $base;
        }

        $fill = $style->fill();
        $color = $style->color() ?? (null !== $fill && null !== $theme ? $theme->inkOn($fill) : $base->fill);

        return new TextStyle($base->fontFamily, $base->fontSize, self::weight($style, $base->fontWeight), $base->anchor, $color);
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
