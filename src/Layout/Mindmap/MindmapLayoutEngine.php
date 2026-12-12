<?php

declare(strict_types=1);

namespace Atelier\Diagram\Layout\Mindmap;

use Atelier\Diagram\Layout\Support\LabelLines;
use Atelier\Diagram\Layout\Support\PathData;
use Atelier\Diagram\Layout\Support\SeriesColors;
use Atelier\Diagram\Layout\Support\ThemeTextMeasurer;
use Atelier\Diagram\Mindmap\MindmapDiagram;
use Atelier\Diagram\Mindmap\MindmapNode;
use Atelier\Diagram\Mindmap\MindmapShape;
use Atelier\Diagram\Scene\CircleNode;
use Atelier\Diagram\Scene\NodeInterface;
use Atelier\Diagram\Scene\PathNode;
use Atelier\Diagram\Scene\RectNode;
use Atelier\Diagram\Scene\Scene;
use Atelier\Diagram\Scene\Style\ShapeStyle;
use Atelier\Diagram\Scene\Style\TextAnchor;
use Atelier\Diagram\Scene\Style\TextStyle;
use Atelier\Diagram\Theme\Contrast;
use Atelier\Diagram\Theme\Theme;
use Atelier\Layout\Geometry\Rect;
use Atelier\Layout\Text\FontWeight;
use Atelier\Layout\Text\TextMeasurerInterface;

/**
 * Lays a mindmap out as Mermaid spreads it: the root in the middle, its
 * branches shared between the right and the left side so both hold about
 * the same height, each child one gap beyond its own parent, and every
 * top-level branch, or every depth with `colorBy: depth`, in a colour of
 * its own.
 */
final class MindmapLayoutEngine
{
    /** Mermaid's mindmap wrapping width, 200px, in spacing units. */
    private const float WRAP_UNITS = 25.0;

    /** Mermaid's section colors past the root's, which the branches or the depths cycle through. */
    private const int SECTIONS = 11;

    /** How much of the branch colour tints a node, over the background. */
    private const float TINT = 0.15;

    /** The lines leaving the root start over this share of its height, either side of its middle. */
    private const float ROOT_SPREAD = 0.3;

    public function __construct(
        private readonly TextMeasurerInterface $measurer = new ThemeTextMeasurer(),
    ) {
    }

    public function layout(MindmapDiagram $diagram, Theme $theme): Scene
    {
        $su = $theme->spacingUnit;
        $margin = 4.0 * $su;
        $rowGap = 2.0 * $su;

        /** @var array<string, LabelLines> $labels */
        $labels = [];
        /** @var array<string, array{width: float, height: float}> $sizes */
        $sizes = [];
        foreach ($diagram->nodesDepthFirst() as $node) {
            $isRoot = $node === $diagram->root;
            $labels[$node->id] = LabelLines::of($this->measurer, $node->label, $this->textStyle($theme, $isRoot, $theme->textColor), self::WRAP_UNITS * $su);
            $sizes[$node->id] = $this->size($node, $labels[$node->id], $theme, $isRoot);
        }

        $subtreeHeights = [];
        $this->subtreeHeight($diagram->root, $sizes, $subtreeHeights, $rowGap);

        // Root at the origin; the branches go right then left, split where
        // the two sides come closest in height, source order kept.
        $root = $diagram->root;
        $frames = [$root->id => new Rect(0.0, 0.0, $sizes[$root->id]['width'], $sizes[$root->id]['height'])];
        $sides = $this->split($root->children, $subtreeHeights, $rowGap);
        // The root takes the first color, then each top-level branch, or each depth, one of its own, as
        // Mermaid's eleven section colors: the accents, then lighter and darker versions of them.
        $depths = $diagram->colorByDepth ? self::depths($root) : [];
        $count = $diagram->colorByDepth ? max([0, ...$depths]) : \count($root->children);
        $series = SeriesColors::of($theme, 1 + min(max(1, $count), self::SECTIONS));
        $section = static fn (int $index): string => $series[1 + $index % self::SECTIONS];
        /** @var array<string, array{0: int, 1: string}> $branches side (1 right, -1 left) and colour of every non-root node */
        $branches = [];
        foreach ($root->children as $index => $child) {
            $branches[$child->id] = [$index < $sides ? 1 : -1, $section($index)];
        }
        foreach ([1 => \array_slice($root->children, 0, $sides), -1 => \array_slice($root->children, $sides)] as $side => $children) {
            $this->placeChildren($children, $frames[$root->id], $side, $sizes, $subtreeHeights, $rowGap, $theme, $frames);
        }

        // Every node inherits the side and the colour of its top-level branch, or takes the colour of its depth.
        foreach ($diagram->nodesDepthFirst() as $node) {
            foreach ($node->children as $child) {
                $branches[$child->id] ??= $branches[$node->id];
                if ($diagram->colorByDepth) {
                    $branches[$child->id][1] = $section($depths[$child->id] - 1);
                }
            }
        }

        // The canvas fits the frames, with the margin all round.
        [$left, $top, $right, $bottom] = [0.0, 0.0, 0.0, 0.0];
        foreach ($frames as $frame) {
            [$left, $top, $right, $bottom] = [min($left, $frame->x), min($top, $frame->y), max($right, $frame->right()), max($bottom, $frame->bottom())];
        }
        $dx = $margin - $left;
        $dy = $margin - $top;
        $frames = array_map(static fn (Rect $frame): Rect => new Rect($frame->x + $dx, $frame->y + $dy, $frame->width, $frame->height), $frames);
        $width = $right - $left + 2.0 * $margin;
        $height = $bottom - $top + 2.0 * $margin;

        /** @var list<NodeInterface> $nodes */
        $nodes = [];
        foreach ($diagram->nodesDepthFirst() as $node) {
            foreach ($node->children as $child) {
                $nodes[] = $this->connector($node, $frames[$node->id], $frames[$child->id], $branches[$child->id], $node === $root ? $this->rootOffset($root, $child, $branches, $sizes[$root->id]['height']) : 0.0, $theme);
            }
        }

        foreach ($diagram->nodesDepthFirst() as $node) {
            $frame = $frames[$node->id];
            $isRoot = $node === $root;
            $accent = $isRoot ? $series[0] : $branches[$node->id][1];
            $fill = $isRoot ? $accent : Contrast::over($accent, self::TINT, $theme->backgroundColor);
            $style = new ShapeStyle(fill: $fill, stroke: $accent, strokeWidth: $theme->strokeWidth);
            $label = $labels[$node->id];

            $nodes[] = $this->shape($node->shape, $frame, $style, $theme);
            $nodes = [...$nodes, ...$label->nodes($frame->x + $frame->width / 2.0, $frame->y + ($frame->height - $label->height) / 2.0, $this->textStyle($theme, $isRoot, $theme->inkOn($fill)))];
        }

        return new Scene($width, $height, $theme->backgroundColor, $nodes);
    }

    /**
     * How deep each node stands, the root at 0.
     *
     * @return array<string, int>
     */
    private static function depths(MindmapNode $node, int $depth = 0): array
    {
        $depths = [$node->id => $depth];
        foreach ($node->children as $child) {
            $depths = [...$depths, ...self::depths($child, $depth + 1)];
        }

        return $depths;
    }

    /**
     * @return array{width: float, height: float}
     */
    private function size(MindmapNode $node, LabelLines $label, Theme $theme, bool $isRoot): array
    {
        $su = $theme->spacingUnit;
        $fontSize = $this->textStyle($theme, $isRoot, $theme->textColor)->fontSize;
        $width = max(10.0 * $su, $label->width + 3.5 * $su);
        // Each line past the first makes the node taller by one line.
        $height = 4.0 * $su + $label->height - LabelLines::LINE_HEIGHT * $fontSize;

        return match ($node->shape) {
            // A circle holds its label across the diameter, corners included.
            MindmapShape::Circle => array_fill_keys(['width', 'height'], max($height, $label->width + 2.0 * $su, hypot($label->width, $label->height) + $su)),
            // The pointed ends of a hexagon sit outside the label.
            MindmapShape::Hexagon => ['width' => $width + $height / 2.0, 'height' => $height],
            // The points of a bang and the puffs of a cloud sit outside the label too.
            MindmapShape::Bang => ['width' => 1.45 * $width, 'height' => 1.7 * $height],
            MindmapShape::Cloud => ['width' => $width + 2.0 * $su, 'height' => 1.5 * $height],
            default => ['width' => $width, 'height' => $height],
        };
    }

    private function shape(MindmapShape $shape, Rect $frame, ShapeStyle $style, Theme $theme): NodeInterface
    {
        [$x, $y, $w, $h] = [$frame->x, $frame->y, $frame->width, $frame->height];

        return match ($shape) {
            MindmapShape::Circle => new CircleNode($x + $w / 2.0, $y + $h / 2.0, $w / 2.0, $style),
            MindmapShape::Hexagon => new PathNode($this->polygon([
                [$x + $h / 4.0, $y], [$x + $w - $h / 4.0, $y], [$x + $w, $y + $h / 2.0],
                [$x + $w - $h / 4.0, $y + $h], [$x + $h / 4.0, $y + $h], [$x, $y + $h / 2.0],
            ]), $style),
            MindmapShape::Bang => new PathNode($this->bang($frame), $style),
            MindmapShape::Cloud => new PathNode($this->cloud($frame), $style),
            MindmapShape::Square => new RectNode($x, $y, $w, $h, $style),
            MindmapShape::Rounded => new RectNode($x, $y, $w, $h, $style, $h / 2.0),
            MindmapShape::Default => new RectNode($x, $y, $w, $h, $style, 1.5 * $theme->spacingUnit),
        };
    }

    /**
     * @param list<array{float, float}> $points
     */
    private function polygon(array $points): string
    {
        return 'M'.implode('L', array_map(static fn (array $point): string => PathData::number($point[0]).' '.PathData::number($point[1]), $points)).'Z';
    }

    /**
     * A twelve-point starburst: its points on the ellipse of the frame,
     * joined by arcs curving inwards.
     */
    private function bang(Rect $frame): string
    {
        $cx = $frame->x + $frame->width / 2.0;
        $cy = $frame->y + $frame->height / 2.0;
        $points = [];
        for ($i = 0; $i < 12; ++$i) {
            $angle = M_PI * $i / 6.0;
            $points[] = [$cx + cos($angle) * $frame->width / 2.0, $cy + sin($angle) * $frame->height / 2.0];
        }

        $data = 'M'.PathData::number($points[0][0]).' '.PathData::number($points[0][1]);
        foreach ($points as $index => $point) {
            $next = $points[($index + 1) % 12];
            $radius = 0.8 * hypot($next[0] - $point[0], $next[1] - $point[1]);
            $data .= \sprintf('A%s %s 0 0 0 %s %s', PathData::number($radius), PathData::number($radius), PathData::number($next[0]), PathData::number($next[1]));
        }

        return $data.'Z';
    }

    /**
     * Puffs along the top and the bottom and one at each end, half
     * ellipses bulging out of a rectangle inset in the frame.
     */
    private function cloud(Rect $frame): string
    {
        $bulge = 0.2 * $frame->height;
        $left = $frame->x + $bulge;
        $right = $frame->right() - $bulge;
        $top = $frame->y + $bulge;
        $bottom = $frame->bottom() - $bulge;
        $puffs = max(2, (int) round(($right - $left) / (1.4 * ($bottom - $top))));
        $chord = ($right - $left) / $puffs;
        $arc = static fn (float $rx, float $ry, float $x, float $y): string => \sprintf('A%s %s 0 0 1 %s %s', PathData::number($rx), PathData::number($ry), PathData::number($x), PathData::number($y));

        $data = 'M'.PathData::number($left).' '.PathData::number($top);
        for ($i = 1; $i <= $puffs; ++$i) {
            $data .= $arc($chord / 2.0, $bulge, $left + $i * $chord, $top);
        }
        $data .= $arc($bulge, ($bottom - $top) / 2.0, $right, $bottom);
        for ($i = $puffs - 1; $i >= 0; --$i) {
            $data .= $arc($chord / 2.0, $bulge, $left + $i * $chord, $bottom);
        }

        return $data.$arc($bulge, ($bottom - $top) / 2.0, $left, $top).'Z';
    }

    private function textStyle(Theme $theme, bool $isRoot, string $color): TextStyle
    {
        return new TextStyle(
            $theme->fontFamily,
            $isRoot ? 1.12 * $theme->fontSize : $theme->fontSize,
            $isRoot ? FontWeight::Bold : FontWeight::Normal,
            TextAnchor::Middle,
            $color,
        );
    }

    /**
     * How many of the root's children go right: the first ones, up to where
     * the right and the left side come closest in height (the right side
     * on a tie). One child goes right.
     *
     * @param list<MindmapNode>    $children
     * @param array<string, float> $subtreeHeights
     */
    private function split(array $children, array $subtreeHeights, float $rowGap): int
    {
        $heights = array_map(static fn (MindmapNode $child): float => $subtreeHeights[$child->id] + $rowGap, $children);
        $total = array_sum($heights);
        $best = \count($children);
        $bestGap = $total;
        $right = 0.0;
        foreach ($heights as $index => $height) {
            $right += $height;
            $gap = abs($right - ($total - $right));
            if ($gap <= $bestGap) {
                [$best, $bestGap] = [$index + 1, $gap];
            }
        }

        return $best;
    }

    /**
     * @param array<string, array{width: float, height: float}> $sizes
     * @param array<string, float>                              $subtreeHeights
     */
    private function subtreeHeight(MindmapNode $node, array $sizes, array &$subtreeHeights, float $rowGap): float
    {
        $childrenHeight = 0.0;
        foreach ($node->children as $index => $child) {
            $childrenHeight += $this->subtreeHeight($child, $sizes, $subtreeHeights, $rowGap) + ($index > 0 ? $rowGap : 0.0);
        }

        return $subtreeHeights[$node->id] = max($sizes[$node->id]['height'], $childrenHeight);
    }

    /**
     * Stacks $children beside $parent, on $side, centred on the parent's
     * middle, each one a column gap away from the parent's edge.
     *
     * @param list<MindmapNode>                                 $children
     * @param array<string, array{width: float, height: float}> $sizes
     * @param array<string, float>                              $subtreeHeights
     * @param array<string, Rect>                               $frames
     */
    private function placeChildren(array $children, Rect $parent, int $side, array $sizes, array $subtreeHeights, float $rowGap, Theme $theme, array &$frames): void
    {
        $childrenHeight = 0.0;
        foreach ($children as $index => $child) {
            $childrenHeight += $subtreeHeights[$child->id] + ($index > 0 ? $rowGap : 0.0);
        }

        $top = $parent->y + ($parent->height - $childrenHeight) / 2.0;
        $edge = 1 === $side ? $parent->right() + 7.0 * $theme->spacingUnit : $parent->x - 7.0 * $theme->spacingUnit;
        foreach ($children as $child) {
            $size = $sizes[$child->id];
            $frame = $frames[$child->id] = new Rect(
                1 === $side ? $edge : $edge - $size['width'],
                $top + ($subtreeHeights[$child->id] - $size['height']) / 2.0,
                $size['width'],
                $size['height'],
            );
            $this->placeChildren($child->children, $frame, $side, $sizes, $subtreeHeights, $rowGap, $theme, $frames);
            $top += $subtreeHeights[$child->id] + $rowGap;
        }
    }

    /**
     * Where the line to $child leaves the root, from its middle: the lines
     * of one side fan out over the middle of the root's height.
     *
     * @param array<string, array{0: int, 1: string}> $branches
     */
    private function rootOffset(MindmapNode $root, MindmapNode $child, array $branches, float $rootHeight): float
    {
        $side = array_values(array_filter($root->children, static fn (MindmapNode $sibling): bool => $branches[$sibling->id][0] === $branches[$child->id][0]));
        $count = \count($side);
        if (1 === $count) {
            return 0.0;
        }

        return (array_search($child, $side, true) / ($count - 1) * 2.0 - 1.0) * self::ROOT_SPREAD * $rootHeight;
    }

    /**
     * @param array{0: int, 1: string} $branch side and colour of the child
     */
    private function connector(MindmapNode $parent, Rect $from, Rect $to, array $branch, float $offset, Theme $theme): PathNode
    {
        $side = $branch[0];
        $sy = $from->y + $from->height / 2.0 + $offset;
        $inset = $this->inset($parent->shape, $from, $offset, $theme);
        $sx = 1 === $side ? $from->right() - $inset : $from->x + $inset;
        $tx = 1 === $side ? $to->x : $to->right();
        $ty = $to->y + $to->height / 2.0;
        $bend = $side * max(16.0, abs($tx - $sx) / 2.0);

        return new PathNode(
            PathData::cubic($sx, $sy, $sx + $bend, $sy, $tx - $bend, $ty, $tx, $ty),
            ShapeStyle::stroked($branch[1], $theme->strokeWidth),
        );
    }

    /**
     * How far in from the side of its frame the outline of $shape runs,
     * $offset above or below the middle.
     */
    private function inset(MindmapShape $shape, Rect $frame, float $offset, Theme $theme): float
    {
        $halfHeight = $frame->height / 2.0;
        $rounding = static fn (float $radius): float => abs($offset) > $halfHeight - $radius
            ? $radius - sqrt(max(0.0, $radius ** 2 - (abs($offset) - $halfHeight + $radius) ** 2))
            : 0.0;

        return match ($shape) {
            MindmapShape::Square => 0.0,
            MindmapShape::Default => $rounding(1.5 * $theme->spacingUnit),
            MindmapShape::Rounded => $rounding($halfHeight),
            MindmapShape::Hexagon => abs($offset) / 2.0,
            MindmapShape::Circle, MindmapShape::Bang, MindmapShape::Cloud => $frame->width / 2.0 * (1.0 - sqrt(max(0.0, 1.0 - ($offset / $halfHeight) ** 2))),
        };
    }
}
