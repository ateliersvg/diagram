<?php

declare(strict_types=1);

namespace Atelier\Diagram\Layout\Support;

use Atelier\Diagram\Theme\Theme;
use Atelier\Layout\Text\CharWidthTextMeasurer;
use Atelier\Layout\Text\FontWeight;
use Atelier\Layout\Text\TextBlockMetrics;
use Atelier\Layout\Text\TextMeasurerInterface;
use Atelier\Layout\Text\TextMetrics;
use Atelier\Layout\Text\WrapsText;

/**
 * The measurer every layout engine uses.
 *
 * It breaks a line at each "\n" before it wraps, so a label read from
 * Mermaid's `<br>` keeps its lines. It also selects conservative metrics for
 * theme fonts the default Helvetica table cannot represent: every glyph in a
 * monospace face occupies the same advance, so narrow letters such as "i"
 * must not shrink a node.
 */
final readonly class ThemeTextMeasurer implements TextMeasurerInterface
{
    use WrapsText {
        wrap as private wrapParagraph;
    }

    private const float MONOSPACE_ADVANCE = 0.64;

    public function __construct(
        private TextMeasurerInterface $fallback = new CharWidthTextMeasurer(heightFactor: 1.4, ascentFactor: 0.92),
        private float $minimumAdvance = 0.0,
    ) {
    }

    public static function for(Theme $theme): self
    {
        if (!str_contains(strtolower($theme->fontFamily), 'monospace')) {
            return new self();
        }

        return new self(minimumAdvance: self::MONOSPACE_ADVANCE);
    }

    public function measureLine(string $text, float $fontSize, FontWeight $weight = FontWeight::Normal): TextMetrics
    {
        $metrics = $this->fallback->measureLine($text, $fontSize, $weight);
        $minimumWidth = mb_strlen($text) * $fontSize * $this->minimumAdvance;

        return new TextMetrics(max($metrics->width, $minimumWidth), $metrics->height, $metrics->ascent);
    }

    /**
     * Wraps each line of the text on its own. An empty line keeps its height.
     */
    public function wrap(string $text, float $maxWidth, float $fontSize, float $lineHeight = 1.2, bool $breakWords = false, FontWeight $weight = FontWeight::Normal): TextBlockMetrics
    {
        $paragraphs = explode("\n", $text);
        if (1 === \count($paragraphs) || '' === trim($text) || $maxWidth <= 0.0) {
            return $this->wrapParagraph($text, $maxWidth, $fontSize, $lineHeight, $breakWords, $weight);
        }

        $lines = [];
        $width = 0.0;
        foreach ($paragraphs as $paragraph) {
            $block = $this->wrapParagraph($paragraph, $maxWidth, $fontSize, $lineHeight, $breakWords, $weight);
            $lines = [...$lines, ...([] === $block->lines ? [''] : $block->lines)];
            $width = max($width, $block->width);
        }

        // As the trait measures it: the ascent of 'M'.
        $firstBaseline = $this->measureLine('M', $fontSize, $weight)->ascent;
        $lineBoxHeight = $fontSize * $lineHeight;

        return new TextBlockMetrics(
            lines: $lines,
            width: $width,
            height: \count($lines) * $lineBoxHeight,
            firstBaseline: $firstBaseline,
            lastBaseline: $firstBaseline + (\count($lines) - 1) * $lineBoxHeight,
        );
    }
}
