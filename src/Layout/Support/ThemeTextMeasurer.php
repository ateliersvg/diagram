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
 * must not shrink a node. Glyphs the Helvetica table does not hold but
 * whose width is known are measured as fonts draw them: CJK ideographs, kana,
 * Hangul and fullwidth forms take a full em, emoji 1.15 em, and the joiners,
 * variation selectors and skin tone modifiers that combine with them none.
 */
final readonly class ThemeTextMeasurer implements TextMeasurerInterface
{
    use WrapsText {
        wrap as private wrapParagraph;
    }

    private const float MONOSPACE_ADVANCE = 0.64;

    private const string WIDE = '/[\x{1100}-\x{115F}\x{2E80}-\x{A4CF}\x{AC00}-\x{D7A3}\x{F900}-\x{FAFF}\x{FF00}-\x{FF60}]/u';

    private const string EMOJI = '/[\x{2600}-\x{27BF}\x{1F300}-\x{1F3FA}\x{1F400}-\x{1FAFF}]/u';

    /** A joiner and the emoji it joins to the one before, which fonts draw as one glyph. */
    private const string ZERO_WIDTH = '/\x{200D}[\x{2600}-\x{27BF}\x{1F300}-\x{1FAFF}]?|[\x{FE00}-\x{FE0F}\x{1F3FB}-\x{1F3FF}]/u';

    private const float EMOJI_ADVANCE = 1.15;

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
        // Wide glyphs and emoji are measured here, the rest by the fallback.
        $fixed = 0.0;
        if (1 === preg_match('/[^\x{0}-\x{10FF}]/u', $text)) {
            $text = (string) preg_replace(self::ZERO_WIDTH, '', $text);
            $fixed = $fontSize * ((int) preg_match_all(self::WIDE, $text) + self::EMOJI_ADVANCE * (int) preg_match_all(self::EMOJI, $text));
            $text = (string) preg_replace([self::WIDE, self::EMOJI], '', $text);
        }
        $metrics = $this->fallback->measureLine($text, $fontSize, $weight);
        $minimumWidth = mb_strlen($text) * $fontSize * $this->minimumAdvance;

        return new TextMetrics(max($metrics->width, $minimumWidth) + $fixed, $metrics->height, $metrics->ascent);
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
