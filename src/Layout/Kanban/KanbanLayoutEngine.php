<?php

declare(strict_types=1);

namespace Atelier\Diagram\Layout\Kanban;

use Atelier\Diagram\Kanban\KanbanCard;
use Atelier\Diagram\Kanban\KanbanDiagram;
use Atelier\Diagram\Layout\Support\SeriesColors;
use Atelier\Diagram\Layout\Support\ThemeTextMeasurer;
use Atelier\Diagram\Layout\Support\TitleArtist;
use Atelier\Diagram\Scene\LineNode;
use Atelier\Diagram\Scene\NodeInterface;
use Atelier\Diagram\Scene\RectNode;
use Atelier\Diagram\Scene\Scene;
use Atelier\Diagram\Scene\Style\ShapeStyle;
use Atelier\Diagram\Scene\Style\TextAnchor;
use Atelier\Diagram\Scene\Style\TextStyle;
use Atelier\Diagram\Scene\TextNode;
use Atelier\Diagram\Theme\Contrast;
use Atelier\Diagram\Theme\Theme;
use Atelier\Layout\Alignment;
use Atelier\Layout\Element\TextBlock;
use Atelier\Layout\Geometry\Rect;
use Atelier\Layout\LayoutContext;
use Atelier\Layout\Text\FontWeight;
use Atelier\Layout\Text\TextLayout;
use Atelier\Layout\Text\TextMeasurerInterface;
use Atelier\Layout\Track\TrackGroup;
use Atelier\Layout\Value\Dimension;

final class KanbanLayoutEngine
{
    private const float CARD_RADIUS = 6.0;

    /** Mermaid's priority colors; Medium, like any other value, has none. */
    private const array PRIORITY_COLORS = ['Very High' => '#dc2626', 'High' => '#f97316', 'Low' => '#2563eb', 'Very Low' => '#7dd3fc'];

    /** On a gray theme, how much of the ink each priority's gray holds: the higher, the darker. */
    private const array PRIORITY_INK = ['Very High' => 1.0, 'High' => 0.8, 'Low' => 0.62, 'Very Low' => 0.45];

    /** How far apart the channels of a gray may lie. */
    private const int GRAY_SPREAD = 32;

    /** A rule is a graphical object: 3:1 against the card it sits on (WCAG 1.4.11). */
    private const float PRIORITY_CONTRAST = 3.0;

    private readonly TitleArtist $titles;

    public function __construct(
        private readonly TextMeasurerInterface $measurer = new ThemeTextMeasurer(),
    ) {
        $this->titles = new TitleArtist($this->measurer);
    }

    public function layout(KanbanDiagram $diagram, Theme $theme): Scene
    {
        $su = $theme->spacingUnit;
        $margin = 4.0 * $su;
        $columnGap = 2.5 * $su;
        $columnWidth = 27.5 * $su;
        $headerHeight = 5.5 * $su;
        $cardGap = 1.4 * $su;
        $cardPadding = 1.5 * $su;
        $lineHeight = 1.25 * $theme->fontSize;
        // A card is inset 1.25 units on each side of its column.
        $labelWidth = $columnWidth - 2.5 * $su - 2.0 * $cardPadding;
        $context = $this->layoutContext();

        $cardHeights = [];
        $maxCardsHeight = 0.0;
        foreach ($diagram->columns as $column) {
            $columnCardsHeight = 0.0;
            foreach ($column->cards as $card) {
                $labelLayout = $this->labelLayout($card->id, $card->label, $labelWidth, $theme->fontSize, $lineHeight, $context);
                $cardHeight = max(
                    5.0 * $su,
                    $cardPadding + $this->referenceHeight($card, $labelWidth, 0.78 * $theme->fontSize, $cardPadding) + $labelLayout->contentHeight + $cardPadding,
                );
                $cardHeights[$card->id] = $cardHeight;
                $columnCardsHeight += $cardHeight;
            }
            if ([] !== $column->cards) {
                $columnCardsHeight += (\count($column->cards) - 1) * $cardGap;
            }
            $maxCardsHeight = max($maxCardsHeight, $columnCardsHeight);
        }

        $titleHeight = $this->titles->blockHeight($diagram->title, $theme);
        $width = max(
            360.0,
            2.0 * $margin + \count($diagram->columns) * $columnWidth + (\count($diagram->columns) - 1) * $columnGap,
            null === $diagram->title ? 0.0 : $this->titles->measure($diagram->title, $theme)->width + 2.0 * $margin,
        );
        // As much room under the last card as above the first.
        $height = max(260.0, 2.0 * $margin + $titleHeight + $headerHeight + $maxCardsHeight + 2.8 * $su);

        /** @var list<NodeInterface> $nodes */
        $nodes = [];

        // Cards in the background color stand out from their column in the node fill.
        $columnStyle = new ShapeStyle($theme->nodeFillColor, $theme->nodeStrokeColor, $theme->strokeWidth);
        $cardStyle = new ShapeStyle($theme->backgroundColor, $theme->nodeStrokeColor, $theme->strokeWidth);
        $priorities = $this->priorityColors($theme);
        $columnTextStyle = new TextStyle($theme->fontFamily, 1.0 * $theme->fontSize, FontWeight::Bold, TextAnchor::Start, $theme->textColor);
        $countStyle = new TextStyle($theme->fontFamily, 0.86 * $theme->fontSize, FontWeight::Bold, TextAnchor::End, $theme->mutedTextColor);
        $idStyle = new TextStyle($theme->fontFamily, 0.78 * $theme->fontSize, FontWeight::Bold, TextAnchor::Start, $theme->mutedTextColor);
        $labelStyle = new TextStyle($theme->fontFamily, $theme->fontSize, FontWeight::Normal, TextAnchor::Start, $theme->textColor);

        if (null !== $diagram->title) {
            $nodes[] = $this->titles->node($diagram->title, $theme, $width / 2.0, $margin);
        }
        $top = $margin + $titleHeight;

        $colors = SeriesColors::of($theme, \count($diagram->columns));
        $laneLayout = $this->laneLayout($diagram, $margin, $top, $width - 2.0 * $margin, $height - $top - $margin, $columnWidth, $columnGap, $headerHeight);
        foreach (array_values($diagram->columns) as $columnIndex => $column) {
            // laneLayout() adds one track per column, in column order, and
            // place() keeps that order. Looking the lane up by position rather
            // than by id keeps columns that share an id in their own lanes.
            $lane = $laneLayout->tracks[$columnIndex];
            $accent = $colors[$columnIndex];
            $nodes[] = new RectNode($lane->frame->x, $lane->frame->y, $lane->frame->width, $lane->frame->height, $columnStyle, 7.0);
            $nodes[] = new RectNode($lane->headerFrame->x, $lane->headerFrame->y, $lane->headerFrame->width, $lane->headerFrame->height, new ShapeStyle($accent, null, opacity: 0.16), 7.0);

            $columnMetrics = $this->measurer->measureLine($column->label, $columnTextStyle->fontSize, FontWeight::Bold);
            $nodes[] = new TextNode($lane->headerFrame->x + 1.7 * $su, $lane->headerFrame->y + ($lane->headerFrame->height - $columnMetrics->height) / 2.0 + $columnMetrics->ascent, $column->label, $columnTextStyle);

            $countText = (string) \count($column->cards);
            $countMetrics = $this->measurer->measureLine($countText, $countStyle->fontSize, FontWeight::Bold);
            $nodes[] = new TextNode($lane->headerFrame->right() - 1.7 * $su, $lane->headerFrame->y + ($lane->headerFrame->height - $countMetrics->height) / 2.0 + $countMetrics->ascent, $countText, $countStyle);

            $cardY = $lane->bodyFrame->y + 1.4 * $su;
            foreach ($column->cards as $card) {
                $cardHeight = $cardHeights[$card->id];
                $nodes = [...$nodes, ...$this->cardNodes($card, $lane->frame->x + 1.25 * $su, $cardY, $lane->frame->width - 2.5 * $su, $cardHeight, $cardPadding, $lineHeight, $cardStyle, $idStyle, $labelStyle, $context, $priorities)];
                $cardY += $cardHeight + $cardGap;
            }
        }

        return new Scene($width, $height, $theme->backgroundColor, $nodes, title: $diagram->title?->text);
    }

    /**
     * @param array<string, string> $priorities
     *
     * @return list<NodeInterface>
     */
    private function cardNodes(KanbanCard $card, float $x, float $y, float $width, float $height, float $padding, float $lineHeight, ShapeStyle $cardStyle, TextStyle $idStyle, TextStyle $labelStyle, LayoutContext $context, array $priorities): array
    {
        $nodes = [
            new RectNode($x, $y, $width, $height, $cardStyle, self::CARD_RADIUS),
        ];
        // As Mermaid marks it: a colored rule inside the left edge.
        $priority = $priorities[$card->priority ?? ''] ?? null;
        if (null !== $priority) {
            $nodes[] = new LineNode($x + 2.0, $y + self::CARD_RADIUS / 2.0, $x + 2.0, $y + $height - self::CARD_RADIUS / 2.0, new ShapeStyle(null, $priority, 4.0));
        }

        // The ticket is the reference people know the card by; Mermaid never shows the id.
        $idMetrics = $this->measurer->measureLine($card->ticket ?? '', $idStyle->fontSize, FontWeight::Bold);
        if (null !== $card->ticket) {
            $nodes[] = new TextNode($x + $padding, $y + $padding + $idMetrics->ascent, $card->ticket, $idStyle);
        }
        $details = self::details($card);
        if ('' !== $details) {
            // Beside the ticket when both fit, on a row of their own otherwise.
            $detailsRow = $this->detailsOnTheirOwnRow($card, $width - 2.0 * $padding, $idStyle->fontSize) ? $idMetrics->height + 0.25 * $padding : 0.0;
            $nodes[] = new TextNode($x + $width - $padding, $y + $padding + $detailsRow + $idMetrics->ascent, $details, new TextStyle($idStyle->fontFamily, $idStyle->fontSize, FontWeight::Normal, TextAnchor::End, $idStyle->fill));
        }

        $labelY = $y + $padding + $this->referenceHeight($card, $width - 2.0 * $padding, $idStyle->fontSize, $padding);
        $labelLayout = $this->labelLayout($card->id, $card->label, $width - 2.0 * $padding, $labelStyle->fontSize, $lineHeight, $context, $x + $padding, $labelY);
        foreach ($labelLayout->lines as $line) {
            $nodes[] = new TextNode($line->frame->x, $line->baseline, $line->text, $labelStyle);
        }

        return $nodes;
    }

    /**
     * The height of the ticket and details rows above the label, and the
     * gap under them; nothing for a card with neither.
     */
    private function referenceHeight(KanbanCard $card, float $innerWidth, float $fontSize, float $padding): float
    {
        if (null === $card->ticket && '' === self::details($card)) {
            return 0.0;
        }
        $row = $this->measurer->measureLine($card->ticket ?? '', $fontSize, FontWeight::Bold)->height;
        $detailsRow = $this->detailsOnTheirOwnRow($card, $innerWidth, $fontSize) ? $row + 0.25 * $padding : 0.0;

        return $row + $detailsRow + 0.5 * $padding;
    }

    private static function details(KanbanCard $card): string
    {
        return implode(' · ', array_filter([$card->assigned, $card->priority], static fn (?string $value): bool => null !== $value));
    }

    private function detailsOnTheirOwnRow(KanbanCard $card, float $innerWidth, float $fontSize): bool
    {
        $details = self::details($card);
        if ('' === $details || null === $card->ticket) {
            return false;
        }

        $reference = $this->measurer->measureLine($card->ticket, $fontSize, FontWeight::Bold)->width;

        return $reference + $fontSize + $this->measurer->measureLine($details, $fontSize)->width > $innerWidth;
    }

    private function labelLayout(string $id, string $text, float $width, float $fontSize, float $lineHeight, LayoutContext $context, float $x = 0.0, float $y = 0.0): TextLayout
    {
        return TextBlock::of('kanban.card.'.$id.'.label', $text, $fontSize)
            ->weight(FontWeight::Normal)
            ->lineHeight($lineHeight / $fontSize)
            ->breakWords()
            ->align(Alignment::Start, Alignment::Start)
            ->layout($context, new Rect($x, $y, $width, 1_000_000.0));
    }

    private function layoutContext(): LayoutContext
    {
        return new LayoutContext(textMeasurer: $this->measurer);
    }

    private function laneLayout(KanbanDiagram $diagram, float $x, float $y, float $width, float $height, float $columnWidth, float $gap, float $headerHeight): \Atelier\Layout\Track\PlacedTrackGroup
    {
        $pack = TrackGroup::horizontal('kanban.columns')
            ->gap($gap)
            ->headerSize($headerHeight);

        foreach ($diagram->columns as $column) {
            $pack = $pack->addTrack($column->id, Dimension::fixed($columnWidth));
        }

        return $pack->place(new Rect($x, $y, $width, $height));
    }

    /**
     * Mermaid's priority colors, grays of decreasing ink on a gray theme, each
     * moved towards the text color until it stands out from the card.
     *
     * @return array<string, string>
     */
    private function priorityColors(Theme $theme): array
    {
        // A theme is gray when its accents all are, slate grays included: their channels lie close together.
        $gray = [] === array_filter($theme->accentColors, static function (string $color): bool {
            $channels = 1 === preg_match('/^#([0-9a-f]{2})([0-9a-f]{2})([0-9a-f]{2})$/i', $color, $hex) ? [hexdec($hex[1]), hexdec($hex[2]), hexdec($hex[3])] : [0, 255];

            return max($channels) - min($channels) > self::GRAY_SPREAD;
        });
        $colors = [];
        foreach (self::PRIORITY_COLORS as $priority => $color) {
            $color = $gray ? Contrast::over($theme->textColor, self::PRIORITY_INK[$priority], $theme->backgroundColor) : $color;
            for ($step = 0; $step < 10 && (Contrast::ratio($color, $theme->backgroundColor) ?? self::PRIORITY_CONTRAST) < self::PRIORITY_CONTRAST; ++$step) {
                $color = Contrast::over($theme->textColor, 0.1, $color);
            }
            $colors[$priority] = $color;
        }

        return $colors;
    }
}
