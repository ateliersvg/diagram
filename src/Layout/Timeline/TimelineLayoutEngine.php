<?php

declare(strict_types=1);

namespace Atelier\Diagram\Layout\Timeline;

use Atelier\Diagram\Layout\Support\LabelLines;
use Atelier\Diagram\Layout\Support\SeriesColors;
use Atelier\Diagram\Layout\Support\ThemeTextMeasurer;
use Atelier\Diagram\Layout\Support\TitleArtist;
use Atelier\Diagram\Scene\CircleNode;
use Atelier\Diagram\Scene\LineNode;
use Atelier\Diagram\Scene\NodeInterface;
use Atelier\Diagram\Scene\RectNode;
use Atelier\Diagram\Scene\Scene;
use Atelier\Diagram\Scene\Style\ShapeStyle;
use Atelier\Diagram\Scene\Style\TextAnchor;
use Atelier\Diagram\Scene\Style\TextStyle;
use Atelier\Diagram\Theme\Theme;
use Atelier\Diagram\Timeline\TimelineDiagram;
use Atelier\Layout\Text\FontWeight;
use Atelier\Layout\Text\TextMeasurerInterface;

/**
 * Timeline layout: one lane per section, its name in a gutter on the
 * left, its time periods left to right along an axis. A period is one dot
 * on the axis and one card, above and below the axis in turn, holding its
 * date in a pill in the section's accent color and its events under it.
 * Each card is as wide as its own text needs; labels wrap at 24 spacing
 * units and break at "\n", the date and the section name too.
 */
final class TimelineLayoutEngine
{
    /** An event label wraps at this many spacing units. */
    private const float WRAP_UNITS = 24.0;

    /** Least card width, in spacing units. */
    private const float CARD_UNITS = 17.0;

    /** Gap between a card and the axis, and between two periods, in spacing units. */
    private const float AXIS_GAP_UNITS = 2.1;
    private const float PERIOD_GAP_UNITS = 4.0;

    private readonly TitleArtist $titles;

    public function __construct(
        private readonly TextMeasurerInterface $measurer = new ThemeTextMeasurer(),
    ) {
        $this->titles = new TitleArtist($this->measurer);
    }

    public function layout(TimelineDiagram $diagram, Theme $theme): Scene
    {
        $su = $theme->spacingUnit;
        $margin = 4.0 * $su;
        $labelStyle = new TextStyle($theme->fontFamily, 0.94 * $theme->fontSize, FontWeight::Bold, TextAnchor::Middle, $theme->textColor);
        $dateSize = 0.78 * $theme->fontSize;
        $sectionStyle = new TextStyle($theme->fontFamily, 0.95 * $theme->fontSize, FontWeight::Bold, TextAnchor::End, $theme->textColor);

        $sectionTitleWidth = 0.0;
        $laneWidth = 0.0;
        /** @var list<list<array{date: LabelLines, events: list<LabelLines>, width: float, pill: float, height: float}>> $lanes */
        $lanes = [];
        /** @var list<LabelLines|null> $sectionTitles */
        $sectionTitles = [];
        foreach ($diagram->sections as $section) {
            $title = '' === $section->title ? null : LabelLines::of($this->measurer, $section->title, $sectionStyle);
            $sectionTitles[] = $title;
            $sectionTitleWidth = max($sectionTitleWidth, $title->width ?? 0.0);

            // Consecutive events of one time period share its card.
            /** @var list<string> $dates */
            $dates = [];
            /** @var list<list<string>> $labels */
            $labels = [];
            foreach ($section->events as $event) {
                if ($event->date !== ($dates[\count($dates) - 1] ?? null)) {
                    $dates[] = $event->date;
                    $labels[] = [];
                }
                $labels[\count($labels) - 1][] = $event->label;
            }

            $periods = [];
            foreach ($dates as $index => $text) {
                $date = LabelLines::of($this->measurer, $text, new TextStyle($theme->fontFamily, $dateSize, FontWeight::Bold));
                $events = array_map(fn (string $label): LabelLines => LabelLines::of($this->measurer, $label, $labelStyle, self::WRAP_UNITS * $su), $labels[$index]);
                $width = max(self::CARD_UNITS * $su, (float) $theme->minNodeWidth, $date->width + 4.0 * $su, ...array_map(static fn (LabelLines $label): float => $label->width + 5.0 * $su, $events));
                $pill = max(3.0 * $su, $date->height + 0.9 * $su);
                $text = array_sum(array_map(static fn (LabelLines $label): float => $label->height, $events)) + (\count($events) - 1) * 1.6 * $su;
                $periods[] = ['date' => $date, 'events' => $events, 'width' => $width, 'pill' => $pill, 'height' => max(8.4 * $su, 2.7 * $su + $pill + $text + 0.4 * $su)];
            }
            $lanes[] = $periods;
            $laneWidth = max($laneWidth, array_sum(array_column($periods, 'width')) + (\count($periods) - 1) * self::PERIOD_GAP_UNITS * $su);
        }

        // A timeline without named sections has nothing to print in the gutter.
        $leftGutter = 0.0 === $sectionTitleWidth ? 3.0 * $su : max(16.0 * $su, $sectionTitleWidth + 5.0 * $su);
        // The cards keep 1.5 units from the lane's right end.
        $width = max(
            $margin * 2.0 + $leftGutter + $laneWidth + 1.5 * $su,
            null === $diagram->title ? 0.0 : $this->titles->measure($diagram->title, $theme)->width + 2.0 * $margin,
        );

        /** @var list<NodeInterface> $nodes */
        $nodes = [];
        $axisStyle = ShapeStyle::stroked($theme->mutedTextColor, max(1.0, 0.9 * $theme->strokeWidth));
        $laneStyle = new ShapeStyle($theme->nodeFillColor, null, opacity: 0.24);
        $cardStyle = new ShapeStyle($theme->nodeFillColor, $theme->nodeStrokeColor, $theme->strokeWidth);
        $ruleStyle = new ShapeStyle(null, $theme->nodeStrokeColor, 0.5 * $theme->strokeWidth, opacity: 0.5);

        $laneStartX = $margin + $leftGutter;
        $axisGap = self::AXIS_GAP_UNITS * $su;
        $laneTop = $margin + $this->titles->blockHeight($diagram->title, $theme);
        // As in Mermaid, a timeline without sections gives each period a color of its own, sections one each.
        $multicolor = [] === array_filter($sectionTitles);
        $colors = SeriesColors::of($theme, $multicolor ? array_sum(array_map(\count(...), $lanes)) : \count($lanes));
        $colorIndex = 0;
        foreach ($lanes as $sectionIndex => $periods) {
            // Periods alternate above and below the axis, each side as deep as its deepest card.
            [$above, $below] = [0.0, 0.0];
            foreach ($periods as $index => $period) {
                0 === $index % 2 ? $above = max($above, $period['height']) : $below = max($below, $period['height']);
            }
            // The cards, and the section title centred on the axis, keep 1.2 units inside the lane.
            $title = $sectionTitles[$sectionIndex];
            $halfTitle = null === $title ? 0.0 : $title->height / 2.0;
            $axisY = $laneTop + 2.4 * $su + max($above + $axisGap, $halfTitle);
            $laneHeight = $axisY - $laneTop + max($axisGap + $below, $halfTitle) + 2.4 * $su;

            $nodes[] = new RectNode($margin, $laneTop + 1.2 * $su, $width - 2.0 * $margin, $laneHeight - 2.4 * $su, $laneStyle, 7.0);
            $nodes[] = new LineNode($laneStartX, $axisY, $width - $margin, $axisY, $axisStyle);

            if (null !== $title) {
                $nodes = [...$nodes, ...$title->nodes($laneStartX - 2.0 * $su, $axisY - $title->height / 2.0, $sectionStyle)];
            }

            $cardX = $laneStartX;
            foreach ($periods as $index => $period) {
                $accent = $colors[$multicolor ? $colorIndex++ : $sectionIndex];
                $dateStyle = new TextStyle($theme->fontFamily, $dateSize, FontWeight::Bold, TextAnchor::Middle, $theme->inkOn($accent));
                $x = $cardX + $period['width'] / 2.0;
                $cardY = 0 === $index % 2 ? $axisY - $axisGap - $period['height'] : $axisY + $axisGap;
                $connectorEndY = 0 === $index % 2 ? $cardY + $period['height'] : $cardY;
                $pillWidth = min($period['width'] - 3.0 * $su, max(8.8 * $su, $period['date']->width + 3.0 * $su));

                $nodes[] = new LineNode($x, min($axisY, $connectorEndY), $x, max($axisY, $connectorEndY), ShapeStyle::stroked($accent, max(1.0, 0.85 * $theme->strokeWidth)));
                $nodes[] = new CircleNode($x, $axisY, 0.8 * $su, new ShapeStyle($theme->backgroundColor, $accent, max(2.0, 1.35 * $theme->strokeWidth)));
                $nodes[] = new RectNode($cardX, $cardY, $period['width'], $period['height'], $cardStyle, 6.0);
                $nodes[] = new RectNode($x - $pillWidth / 2.0, $cardY + 1.1 * $su, $pillWidth, $period['pill'], ShapeStyle::filled($accent), 999.0);
                $nodes = [...$nodes, ...$period['date']->nodes($x, $cardY + 1.1 * $su + ($period['pill'] - $period['date']->height) / 2.0, $dateStyle)];

                // The events of one period stack under its date, a faint rule between two.
                $y = $cardY + 2.7 * $su + $period['pill'];
                foreach ($period['events'] as $eventIndex => $label) {
                    if ($eventIndex > 0) {
                        $nodes[] = new LineNode($cardX + 1.5 * $su, $y - 0.8 * $su, $cardX + $period['width'] - 1.5 * $su, $y - 0.8 * $su, $ruleStyle);
                    }
                    $nodes = [...$nodes, ...$label->nodes($x, $y, $labelStyle)];
                    $y += $label->height + 1.6 * $su;
                }
                $cardX += $period['width'] + self::PERIOD_GAP_UNITS * $su;
            }
            $laneTop += $laneHeight;
        }

        if (null !== $diagram->title) {
            $nodes = [$this->titles->node($diagram->title, $theme, $width / 2.0, $margin), ...$nodes];
        }

        return new Scene($width, $laneTop + $margin, $theme->backgroundColor, $nodes, title: $diagram->title?->text);
    }
}
