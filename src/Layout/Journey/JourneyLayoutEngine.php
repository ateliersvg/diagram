<?php

declare(strict_types=1);

namespace Atelier\Diagram\Layout\Journey;

use Atelier\Diagram\Journey\JourneyActor;
use Atelier\Diagram\Journey\JourneyDiagram;
use Atelier\Diagram\Layout\Support\LabelLines;
use Atelier\Diagram\Layout\Support\PathData;
use Atelier\Diagram\Layout\Support\SeriesColors;
use Atelier\Diagram\Layout\Support\ThemeTextMeasurer;
use Atelier\Diagram\Layout\Support\TitleArtist;
use Atelier\Diagram\Model\LineStyle;
use Atelier\Diagram\Scene\CircleNode;
use Atelier\Diagram\Scene\LineNode;
use Atelier\Diagram\Scene\NodeInterface;
use Atelier\Diagram\Scene\PathNode;
use Atelier\Diagram\Scene\RectNode;
use Atelier\Diagram\Scene\Scene;
use Atelier\Diagram\Scene\Style\ShapeStyle;
use Atelier\Diagram\Scene\Style\StrokeLineCap;
use Atelier\Diagram\Scene\Style\TextAnchor;
use Atelier\Diagram\Scene\Style\TextStyle;
use Atelier\Diagram\Scene\TextNode;
use Atelier\Diagram\Theme\Contrast;
use Atelier\Diagram\Theme\Theme;
use Atelier\Layout\Text\FontWeight;
use Atelier\Layout\Text\TextMeasurerInterface;

/**
 * Journey layout, after Mermaid's: the tasks of every section on one row
 * of equal cards, left to right, under a header per section in its accent
 * color. Below the row, each task has a face on a dashed line, as high as
 * its score: smiling above 3, neutral at 3, sad below, so the faces trace
 * how the journey feels. A card holds the task text, its score on a badge
 * and its actors, and is as tall as the fullest card needs.
 */
final class JourneyLayoutEngine
{
    /** Card width and the gap between two cards, in spacing units. */
    private const float CARD_UNITS = 22.0;
    private const float GAP_UNITS = 2.0;

    /** Face radius, and the height between two scores, in spacing units. */
    private const float FACE_UNITS = 1.9;
    private const float SCORE_STEP_UNITS = 3.0;

    /** Opacity of the section color washing its task cards. */
    private const float CARD_WASH = 0.12;

    private readonly TitleArtist $titles;

    public function __construct(
        private readonly TextMeasurerInterface $measurer = new ThemeTextMeasurer(),
    ) {
        $this->titles = new TitleArtist($this->measurer);
    }

    public function layout(JourneyDiagram $diagram, Theme $theme): Scene
    {
        $su = $theme->spacingUnit;
        $margin = 4.0 * $su;
        $cardWidth = self::CARD_UNITS * $su;
        $gap = self::GAP_UNITS * $su;
        $taskStyle = new TextStyle($theme->fontFamily, 0.98 * $theme->fontSize, FontWeight::Bold, TextAnchor::Start, $theme->textColor);
        $actorStyle = new TextStyle($theme->fontFamily, 0.82 * $theme->fontSize, FontWeight::Normal, TextAnchor::Start, $theme->mutedTextColor);
        $sectionSize = 1.05 * $theme->fontSize;

        // Every text measured first: the cards are as tall as the fullest one.
        /** @var list<array{section: int, task: LabelLines, actors: LabelLines, score: int}> $tasks */
        $tasks = [];
        foreach ($diagram->sections as $sectionIndex => $section) {
            foreach ($section->tasks as $task) {
                $tasks[] = [
                    'section' => $sectionIndex,
                    'task' => LabelLines::of($this->measurer, $task->text, $taskStyle, $cardWidth - 6.0 * $su),
                    'actors' => LabelLines::of($this->measurer, implode(' + ', array_map(static fn (JourneyActor $actor): string => $actor->name, $task->actors)), $actorStyle, $cardWidth - 2.5 * $su),
                    'score' => $task->score,
                ];
            }
        }
        $cardHeight = 0.0;
        foreach ($tasks as $task) {
            $cardHeight = max($cardHeight, 1.35 * $su + max($task['task']->height, 2.5 * $su) + $su + $task['actors']->height + 1.25 * $su);
        }

        $count = \count($tasks);
        $rowWidth = $count * $cardWidth + ($count - 1) * $gap;
        $width = max(2.0 * $margin + $rowWidth, null === $diagram->title ? 0.0 : $this->titles->measure($diagram->title, $theme)->width + 2.0 * $margin);
        $left = ($width - $rowWidth) / 2.0;
        $top = $margin + $this->titles->blockHeight($diagram->title, $theme);

        // A section header spans its tasks; its title wraps to that span.
        $headers = [];
        $headerHeight = 3.5 * $su;
        $first = 0;
        $colors = SeriesColors::of($theme, \count($diagram->sections));
        foreach ($diagram->sections as $sectionIndex => $section) {
            $span = \count($section->tasks) * $cardWidth + (\count($section->tasks) - 1) * $gap;
            $accent = $colors[$sectionIndex];
            $style = new TextStyle($theme->fontFamily, $sectionSize, FontWeight::Bold, TextAnchor::Middle, $theme->inkOn($accent));
            $lines = LabelLines::of($this->measurer, $section->title, $style, $span - 2.0 * $su);
            $headers[] = [$left + $first * ($cardWidth + $gap), $span, $accent, $style, $lines];
            $headerHeight = max($headerHeight, $lines->height + 1.5 * $su);
            $first += \count($section->tasks);
        }

        /** @var list<NodeInterface> $nodes */
        $nodes = [];
        if (null !== $diagram->title) {
            $nodes[] = $this->titles->node($diagram->title, $theme, $width / 2.0, $margin);
        }
        foreach ($headers as [$x, $span, $accent, $style, $lines]) {
            $nodes[] = new RectNode($x, $top, $span, $headerHeight, ShapeStyle::filled($accent), 5.0);
            $nodes = [...$nodes, ...$lines->nodes($x + $span / 2.0, $top + ($headerHeight - $lines->height) / 2.0, $style)];
        }

        $cardTop = $top + $headerHeight + $su;
        $faceRadius = self::FACE_UNITS * $su;
        $step = self::SCORE_STEP_UNITS * $su;
        // The face of a 5 sits highest, a 1 lowest.
        $highest = $cardTop + $cardHeight + 2.0 * $su + $faceRadius;
        foreach ($tasks as $index => $task) {
            $x = $left + $index * ($cardWidth + $gap);
            $center = $x + $cardWidth / 2.0;
            $accent = $headers[$task['section']][2];
            $faceY = $highest + (5 - max(1, min(5, $task['score']))) * $step;

            $nodes[] = new LineNode($center, $cardTop + $cardHeight, $center, $highest + 4.0 * $step + $faceRadius, new ShapeStyle(null, $theme->mutedTextColor, 1.0, LineStyle::Dashed));
            $nodes = [...$nodes, ...$this->face($center, $faceY, $faceRadius, $task['score'], $theme)];
            $nodes[] = new RectNode($x, $cardTop, $cardWidth, $cardHeight, new ShapeStyle(Contrast::over($accent, self::CARD_WASH, $theme->backgroundColor), $accent, max(1.0, $theme->strokeWidth)), 5.0);
            $nodes[] = new RectNode($x + $cardWidth - 4.0 * $su, $cardTop + $su, 3.0 * $su, 2.5 * $su, ShapeStyle::filled($accent), 999.0);
            $scoreStyle = new TextStyle($theme->fontFamily, 0.9 * $theme->fontSize, FontWeight::Bold, TextAnchor::Middle, $theme->inkOn($accent));
            $scoreMetrics = $this->measurer->measureLine((string) $task['score'], $scoreStyle->fontSize, FontWeight::Bold);
            $nodes[] = new TextNode($x + $cardWidth - 2.5 * $su, $cardTop + $su + (2.5 * $su - $scoreMetrics->height) / 2.0 + $scoreMetrics->ascent, (string) $task['score'], $scoreStyle);
            $nodes = [...$nodes, ...$task['task']->nodes($x + 1.25 * $su, $cardTop + 1.35 * $su, $taskStyle)];
            $nodes = [...$nodes, ...$task['actors']->nodes($x + 1.25 * $su, $cardTop + $cardHeight - 1.25 * $su - $task['actors']->height, $actorStyle)];
        }

        $height = $highest + 4.0 * $step + $faceRadius + $margin;

        return new Scene($width, $height, $theme->backgroundColor, $nodes, title: $diagram->title?->text);
    }

    /**
     * A face as Mermaid draws it: two eyes, and a mouth that smiles above
     * 3, frowns below 3 and is straight at 3.
     *
     * @return list<NodeInterface>
     */
    private function face(float $x, float $y, float $radius, int $score, Theme $theme): array
    {
        $ink = $theme->textColor;
        $n = PathData::number(...);
        $eye = 0.1 * $radius;
        $nodes = [
            new CircleNode($x, $y, $radius, new ShapeStyle($theme->nodeFillColor, $theme->nodeStrokeColor, max(1.0, $theme->strokeWidth))),
            new CircleNode($x - $radius / 3.0, $y - $radius / 3.0, $eye, ShapeStyle::filled($ink)),
            new CircleNode($x + $radius / 3.0, $y - $radius / 3.0, $eye, ShapeStyle::filled($ink)),
        ];
        $mouth = new ShapeStyle(null, $ink, 0.12 * $radius, strokeLineCap: StrokeLineCap::Round);
        $half = 0.45 * $radius;
        if (3 === $score) {
            $nodes[] = new LineNode($x - $half, $y + 0.4 * $radius, $x + $half, $y + 0.4 * $radius, $mouth);

            return $nodes;
        }
        // The same arc, bent down into a smile or up into a frown.
        [$mouthY, $sweep] = $score > 3 ? [$y + 0.2 * $radius, 0] : [$y + 0.6 * $radius, 1];
        $nodes[] = new PathNode(\sprintf('M %s %s A %s %s 0 0 %d %s %s', $n($x - $half), $n($mouthY), $n(0.6 * $radius), $n(0.6 * $radius), $sweep, $n($x + $half), $n($mouthY)), $mouth);

        return $nodes;
    }
}
