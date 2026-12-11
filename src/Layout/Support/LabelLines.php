<?php

declare(strict_types=1);

namespace Atelier\Diagram\Layout\Support;

use Atelier\Diagram\Scene\Style\TextStyle;
use Atelier\Diagram\Scene\TextNode;
use Atelier\Layout\Text\TextMeasurerInterface;

/**
 * A label set as lines: broken at each "\n", then wrapped to a width.
 *
 * The line height matches the measured height of one line, so a label that
 * fits on one line takes the same room as measureLine() gives it.
 *
 * @internal
 */
final readonly class LabelLines
{
    public const float LINE_HEIGHT = 1.4;

    /**
     * @param list<string> $lines
     */
    private function __construct(
        public array $lines,
        public float $width,
        public float $height,
        private float $ascent,
        private float $lineBoxHeight,
    ) {
    }

    /**
     * Without a width, the label breaks only where it holds a "\n".
     */
    public static function of(TextMeasurerInterface $measurer, string $text, TextStyle $style, float $maxWidth = \PHP_FLOAT_MAX): self
    {
        $block = $measurer->wrap($text, $maxWidth, $style->fontSize, self::LINE_HEIGHT, false, $style->fontWeight);

        return new self($block->lines, $block->width, $block->height, $block->firstBaseline, self::LINE_HEIGHT * $style->fontSize);
    }

    /**
     * The baseline of the last line, the block's top edge at $top.
     */
    public function lastBaseline(float $top): float
    {
        return $top + $this->ascent + (\count($this->lines) - 1) * $this->lineBoxHeight;
    }

    /**
     * One text node per line, the block's top edge at $top. The style's
     * anchor says what $x is: the left edge, the centre or the right edge.
     *
     * @return list<TextNode>
     */
    public function nodes(float $x, float $top, TextStyle $style): array
    {
        $nodes = [];
        foreach ($this->lines as $index => $line) {
            $nodes[] = new TextNode($x, $top + $this->ascent + $index * $this->lineBoxHeight, $line, $style);
        }

        return $nodes;
    }
}
