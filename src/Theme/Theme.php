<?php

declare(strict_types=1);

namespace Atelier\Diagram\Theme;

use Atelier\Diagram\Exception\InvalidArgumentException;
use Atelier\Diagram\Scene\BackgroundPattern;
use Atelier\Diagram\Scene\PatternKind;

/**
 * Visual theme consumed by layout engines.
 *
 * By the time a Scene exists, all styling is resolved into node styles --
 * renderers never read the theme.
 */
final readonly class Theme
{
    /**
     * Connector color: edges, arrowheads, sequence messages, relations, ER
     * cardinalities, autonumber discs. Follows nodeStrokeColor unless set.
     */
    public string $edgeColor;

    /**
     * The edge color as given, null when it follows nodeStrokeColor.
     */
    private ?string $ownEdgeColor;

    /**
     * @param string                 $backgroundColor   diagram background color
     * @param string                 $nodeFillColor     default node fill
     * @param string                 $nodeStrokeColor   default node outline
     * @param string                 $textColor         primary text color
     * @param string                 $mutedTextColor    secondary text color (legends, captions)
     * @param list<string>           $accentColors      non-empty list, cycled for git lanes / venn circles
     * @param string                 $fontFamily        font family for all text
     * @param float                  $fontSize          base font size, px
     * @param float                  $spacingUnit       base spacing unit, px, all layout gaps are multiples of it
     * @param float                  $strokeWidth       base stroke width, px, node outlines and edges derive from it
     * @param float|null             $minNodeWidth      optional minimum node width, px
     * @param float|null             $minNodeHeight     optional minimum node height, px
     * @param BackgroundPattern|null $backgroundPattern optional canvas decoration transferred onto the Scene
     * @param string|null            $edgeColor         connector color (edges, arrowheads, messages, relations), null for $nodeStrokeColor
     */
    public function __construct(
        public string $backgroundColor,
        public string $nodeFillColor,
        public string $nodeStrokeColor,
        public string $textColor,
        public string $mutedTextColor,
        public array $accentColors,
        public string $fontFamily,
        public float $fontSize,
        public float $spacingUnit,
        public float $strokeWidth = 1.5,
        public ?float $minNodeWidth = null,
        public ?float $minNodeHeight = null,
        public ?BackgroundPattern $backgroundPattern = null,
        ?string $edgeColor = null,
    ) {
        if (null !== $edgeColor && '' === trim($edgeColor)) {
            throw new InvalidArgumentException('Theme edgeColor must be a color or null, got an empty string.');
        }
        if ([] === $accentColors) {
            throw new InvalidArgumentException('Theme accentColors must be a non-empty list of colors.');
        }
        if ($fontSize <= 0.0) {
            throw new InvalidArgumentException(\sprintf('Theme fontSize must be positive, got %s.', $fontSize));
        }
        if ($spacingUnit <= 0.0) {
            throw new InvalidArgumentException(\sprintf('Theme spacingUnit must be positive, got %s.', $spacingUnit));
        }
        if ($strokeWidth <= 0.0) {
            throw new InvalidArgumentException(\sprintf('Theme strokeWidth must be positive, got %s.', $strokeWidth));
        }
        if (null !== $minNodeWidth && $minNodeWidth <= 0.0) {
            throw new InvalidArgumentException(\sprintf('Theme minNodeWidth must be positive when set, got %s.', $minNodeWidth));
        }
        if (null !== $minNodeHeight && $minNodeHeight <= 0.0) {
            throw new InvalidArgumentException(\sprintf('Theme minNodeHeight must be positive when set, got %s.', $minNodeHeight));
        }
        $this->ownEdgeColor = $edgeColor;
        $this->edgeColor = $edgeColor ?? $nodeStrokeColor;
    }

    /**
     * The standard look: light background, dark text, 6 accent colors.
     */
    public static function default(): self
    {
        return new self(
            backgroundColor: '#ffffff',
            nodeFillColor: '#f1f5f9',
            nodeStrokeColor: '#334155',
            textColor: '#1e293b',
            mutedTextColor: '#5b6577',
            accentColors: ['#2563eb', '#d97706', '#db2777', '#dc2626', '#0f766e', '#15803d'],
            fontFamily: 'Helvetica, Arial, sans-serif',
            fontSize: 14.0,
            spacingUnit: 8.0,
            strokeWidth: 1.5,
        );
    }

    /**
     * A dark look for slate/navy surfaces: deep background, light text,
     * cyan node outlines, 6 saturated accent colors.
     */
    public static function dark(): self
    {
        return new self(
            backgroundColor: '#020617',
            nodeFillColor: '#111827',
            nodeStrokeColor: '#67e8f9',
            textColor: '#f8fafc',
            mutedTextColor: '#94a3b8',
            accentColors: ['#22d3ee', '#fbbf24', '#34d399', '#a78bfa', '#fb7185', '#f97316'],
            fontFamily: 'Helvetica, Arial, sans-serif',
            fontSize: 14.0,
            spacingUnit: 8.0,
            strokeWidth: 1.8,
        );
    }

    /**
     * A technical-drawing look: deep navy field with a cyan minor grid and a
     * heavier major grid, mono text, thin strokes.
     */
    public static function blueprint(): self
    {
        return new self(
            backgroundColor: '#06182b',
            nodeFillColor: '#08243d',
            nodeStrokeColor: '#e6fbff',
            textColor: '#ffffff',
            mutedTextColor: '#bae6fd',
            accentColors: ['#67e8f9', '#fcd34d', '#f9a8d4', '#a5b4fc', '#e6fbff', '#86efac'],
            fontFamily: 'ui-monospace, SFMono-Regular, Menlo, Consolas, monospace',
            fontSize: 13.0,
            spacingUnit: 8.0,
            strokeWidth: 0.95,
            backgroundPattern: new BackgroundPattern(
                PatternKind::Grid,
                '#67e8f9',
                size: 16.0,
                lineWidth: 0.45,
                opacity: 0.26,
                majorColor: '#e6fbff',
                majorSize: 80.0,
                majorLineWidth: 0.8,
                majorOpacity: 0.22,
            ),
        );
    }

    /**
     * A grayscale ink look: white field, near-black outlines and text, six
     * grays for accents.
     */
    public static function mono(): self
    {
        return new self(
            backgroundColor: '#ffffff',
            nodeFillColor: '#ffffff',
            nodeStrokeColor: '#111111',
            textColor: '#111111',
            mutedTextColor: '#4b5563',
            accentColors: ['#111111', '#4b5563', '#8b919a', '#262a30', '#6b7280', '#374151'],
            fontFamily: 'system-ui, -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif',
            fontSize: 14.0,
            spacingUnit: 8.0,
            strokeWidth: 1.6,
        );
    }

    /**
     * A warm paper look: soft beige field, sand nodes, thin taupe outlines,
     * darker connectors, six muted earth accents.
     */
    public static function neutral(): self
    {
        return new self(
            backgroundColor: '#f5f3ef',
            nodeFillColor: '#e4ded4',
            nodeStrokeColor: '#7d7567',
            textColor: '#201f1c',
            mutedTextColor: '#5f594f',
            accentColors: ['#9a4f2e', '#3f5f7f', '#4f6b45', '#74466a', '#80621a', '#3d6b66'],
            fontFamily: 'Optima, Candara, "Gill Sans", sans-serif',
            fontSize: 14.0,
            spacingUnit: 8.0,
            strokeWidth: 1.0,
            edgeColor: '#655e53',
        );
    }

    /**
     * The text color for text drawn on $fill: textColor or backgroundColor,
     * whichever contrasts more with it (WCAG). textColor on a tie, or when a
     * color cannot be read.
     */
    public function inkOn(string $fill): string
    {
        $onText = Contrast::ratio($fill, $this->textColor);
        $onBackground = Contrast::ratio($fill, $this->backgroundColor);
        if (null === $onText || null === $onBackground || $onText >= $onBackground) {
            return $this->textColor;
        }

        return $this->backgroundColor;
    }

    public function withBackgroundColor(string $color): self
    {
        return $this->with(['backgroundColor' => $color]);
    }

    public function withNodeFillColor(string $color): self
    {
        return $this->with(['nodeFillColor' => $color]);
    }

    public function withNodeStrokeColor(string $color): self
    {
        return $this->with(['nodeStrokeColor' => $color]);
    }

    /**
     * Null makes the edge color follow nodeStrokeColor again.
     */
    public function withEdgeColor(?string $color): self
    {
        return $this->with(['edgeColor' => $color]);
    }

    public function withTextColor(string $color): self
    {
        return $this->with(['textColor' => $color]);
    }

    public function withMutedTextColor(string $color): self
    {
        return $this->with(['mutedTextColor' => $color]);
    }

    /**
     * @param list<string> $colors non-empty list, cycled for git lanes / venn circles
     */
    public function withAccentColors(array $colors): self
    {
        return $this->with(['accentColors' => $colors]);
    }

    /**
     * A new font family, and a new base size when $size is given.
     */
    public function withFont(string $family, ?float $size = null): self
    {
        return $this->with(['fontFamily' => $family, 'fontSize' => $size ?? $this->fontSize]);
    }

    public function withFontSize(float $size): self
    {
        return $this->with(['fontSize' => $size]);
    }

    public function withSpacingUnit(float $unit): self
    {
        return $this->with(['spacingUnit' => $unit]);
    }

    public function withStrokeWidth(float $width): self
    {
        return $this->with(['strokeWidth' => $width]);
    }

    /**
     * A null width or height leaves that side without a minimum.
     */
    public function withMinNodeSize(?float $width, ?float $height): self
    {
        return $this->with(['minNodeWidth' => $width, 'minNodeHeight' => $height]);
    }

    /**
     * Null leaves the canvas plain.
     */
    public function withBackgroundPattern(?BackgroundPattern $pattern): self
    {
        return $this->with(['backgroundPattern' => $pattern]);
    }

    /**
     * A copy with $changes applied, checked by the constructor like any theme.
     *
     * @param array{backgroundColor?: string, nodeFillColor?: string, nodeStrokeColor?: string, textColor?: string, mutedTextColor?: string, accentColors?: list<string>, fontFamily?: string, fontSize?: float, spacingUnit?: float, strokeWidth?: float, minNodeWidth?: float|null, minNodeHeight?: float|null, backgroundPattern?: BackgroundPattern|null, edgeColor?: string|null} $changes
     */
    private function with(array $changes): self
    {
        return new self(...[
            'backgroundColor' => $this->backgroundColor,
            'nodeFillColor' => $this->nodeFillColor,
            'nodeStrokeColor' => $this->nodeStrokeColor,
            'textColor' => $this->textColor,
            'mutedTextColor' => $this->mutedTextColor,
            'accentColors' => $this->accentColors,
            'fontFamily' => $this->fontFamily,
            'fontSize' => $this->fontSize,
            'spacingUnit' => $this->spacingUnit,
            'strokeWidth' => $this->strokeWidth,
            'minNodeWidth' => $this->minNodeWidth,
            'minNodeHeight' => $this->minNodeHeight,
            'backgroundPattern' => $this->backgroundPattern,
            'edgeColor' => $this->ownEdgeColor,
            ...$changes,
        ]);
    }
}
