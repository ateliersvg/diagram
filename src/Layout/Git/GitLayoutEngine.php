<?php

declare(strict_types=1);

namespace Atelier\Diagram\Layout\Git;

use Atelier\Diagram\Exception\InvalidDiagramException;
use Atelier\Diagram\Git\Branch;
use Atelier\Diagram\Git\Commit;
use Atelier\Diagram\Git\CommitType;
use Atelier\Diagram\Git\GitGraph;
use Atelier\Diagram\Layout\Support\LegendArtist;
use Atelier\Diagram\Layout\Support\PathData;
use Atelier\Diagram\Layout\Support\SeriesColors;
use Atelier\Diagram\Layout\Support\ThemeTextMeasurer;
use Atelier\Diagram\Layout\Support\TitleArtist;
use Atelier\Diagram\Model\Direction;
use Atelier\Diagram\Model\Legend;
use Atelier\Diagram\Model\LegendEntry;
use Atelier\Diagram\Scene\CircleNode;
use Atelier\Diagram\Scene\LineNode;
use Atelier\Diagram\Scene\NodeInterface;
use Atelier\Diagram\Scene\PathNode;
use Atelier\Diagram\Scene\RectNode;
use Atelier\Diagram\Scene\Scene;
use Atelier\Diagram\Scene\Style\ShapeStyle;
use Atelier\Diagram\Scene\Style\TextAnchor;
use Atelier\Diagram\Scene\Style\TextStyle;
use Atelier\Diagram\Scene\TextNode;
use Atelier\Diagram\Theme\Contrast;
use Atelier\Diagram\Theme\Theme;
use Atelier\Layout\Text\FontWeight;
use Atelier\Layout\Text\TextMeasurerInterface;

/**
 * Lays out a GitGraph as branch lanes.
 *
 * One lane per branch, sorted by Mermaid's `order` (rows left to right,
 * columns top to bottom or bottom to top); commits sit on the axis in
 * operation order, one column each. A column is at least 7 spacing units
 * from the one before, and further when the ids or tags of two commits of
 * one lane would touch.
 *
 * A line within a lane is straight. A line across lanes, as Mermaid draws
 * it, runs along the parent's lane, crosses over in the gap between two
 * columns, then runs along the child's lane: right after the parent when
 * a branch starts, right before the commit for the merged branch of a
 * merge. The crossing keeps clear of the dots, ids and tags it passes, so
 * it never seems to come out of another commit. Regular commits are
 * filled dots in their lane colour, merge commits hollow ones; ids are
 * muted captions beside the dots, tags small badges.
 */
final class GitLayoutEngine
{
    /** Lane strands and merge-dot outlines, slightly heavier than the base stroke. */
    private const float EDGE_WIDTH_FACTOR = 4.0 / 3.0;
    private const float SMALL_FONT_FACTOR = 0.75;
    private const float TURN_RADIUS_FACTOR = 1.25;

    /** Least gap between two branch names side by side, in spacing units. */
    private const float NAME_GAP_UNITS = 3.0;

    private readonly TitleArtist $titles;
    private readonly LegendArtist $legends;

    public function __construct(
        private readonly TextMeasurerInterface $textMeasurer = new ThemeTextMeasurer(),
    ) {
        $this->titles = new TitleArtist($this->textMeasurer);
        $this->legends = new LegendArtist($this->textMeasurer);
    }

    public function layout(GitGraph $graph, Theme $theme): Scene
    {
        $ltr = Direction::LeftToRight === $graph->direction;
        $reversed = Direction::BottomToTop === $graph->direction;
        $unit = $theme->spacingUnit;
        $margin = 3.0 * $unit;
        $dotRadius = 0.875 * $unit;
        $edgeWidth = self::EDGE_WIDTH_FACTOR * $theme->strokeWidth;
        $smallFontSize = self::SMALL_FONT_FACTOR * $theme->fontSize;
        $badgePadX = 0.75 * $unit;
        $badgePadY = 0.25 * $unit;
        $badgeHeight = 1.4 * $smallFontSize + 2.0 * $badgePadY;

        $branches = $this->lanes($graph->branches);
        $laneOf = array_flip(array_map(static fn (Branch $branch): string => $branch->name, $branches));
        // A color per lane, as Mermaid's eight git colors, past the theme's accents.
        $laneColors = SeriesColors::of($theme, max(1, \count($branches)));
        /** @var array<string, int> $indexOf */
        $indexOf = [];
        foreach ($graph->commits as $index => $commit) {
            if (!isset($laneOf[$commit->branch])) {
                throw new InvalidDiagramException(\sprintf('Commit "%s" references unknown branch "%s".', $commit->id, $commit->branch));
            }
            $indexOf[$commit->id] = $index;
        }

        // What each commit carries, and how far it reaches along the axis.
        $idHeight = $this->textMeasurer->measureLine('0', $smallFontSize)->height;
        $ids = [];
        $badges = [];
        foreach ($graph->commits as $index => $commit) {
            $ids[$index] = $graph->showCommitLabels ? $this->textMeasurer->measureLine($commit->id, $smallFontSize)->width : 0.0;
            $badge = $commit->badge();
            $badges[$index] = null === $badge ? 0.0 : $this->textMeasurer->measureLine($badge, $smallFontSize)->width + 2.0 * $badgePadX;
        }
        $idReach = fn (int $index): float => $graph->showCommitLabels ? ($ltr ? $ids[$index] : $idHeight) / 2.0 : 0.0;
        $badgeReach = fn (int $index): float => $badges[$index] > 0.0 ? ($ltr ? $badges[$index] : $badgeHeight) / 2.0 : 0.0;

        $labelWidths = [];
        foreach ($branches as $lane => $branch) {
            $labelWidths[$lane] = $graph->showBranches ? $this->textMeasurer->measureLine($branch->name, $theme->fontSize, FontWeight::Bold)->width : 0.0;
        }
        $labelMaxWidth = max([0.0, ...$labelWidths]);
        $labelLineHeight = $graph->showBranches ? 1.4 * $theme->fontSize : 0.0;

        // Lanes keep the ids of one lane clear of the tags of the next.
        $hasBadges = max([0.0, ...$badges]) > 0.0;
        $shownIdHeight = $graph->showCommitLabels ? $idHeight + 0.5 * $unit : 0.0;
        /** @var list<float> $laneAt where each lane runs, from the first */
        $laneAt = [0.0];
        if ($ltr) {
            $lowerBadges = array_filter(array_keys($badges), static fn (int $index): bool => $badges[$index] > 0.0 && $laneOf[$graph->commits[$index]->branch] > 0);
            $laneSpacing = max(7.0 * $unit, [] === $lowerBadges ? 0.0 : 2.0 * $dotRadius + 0.5 * $unit + $shownIdHeight + $badgeHeight + $unit);
            for ($lane = 1; $lane < \count($branches); ++$lane) {
                $laneAt[] = $lane * $laneSpacing;
            }
        } else {
            // Ids sit right of their dots, tags left: each gap holds the ids
            // of the lane before it and the tags of the lane after it, and
            // the halves of the two branch names over it and a gap between
            // them, as Mermaid sizes each branch's step by its own name.
            $idWidths = array_fill(0, \count($branches), 0.0);
            $badgeWidths = array_fill(0, \count($branches), 0.0);
            foreach ($graph->commits as $index => $commit) {
                $lane = $laneOf[$commit->branch];
                $idWidths[$lane] = max($idWidths[$lane], $graph->showCommitLabels ? $ids[$index] + 0.75 * $unit : 0.0);
                $badgeWidths[$lane] = max($badgeWidths[$lane], $badges[$index] > 0.0 ? $badges[$index] + 0.5 * $unit : 0.0);
            }
            for ($lane = 1; $lane < \count($branches); ++$lane) {
                $laneAt[] = $laneAt[$lane - 1] + max(
                    7.0 * $unit,
                    ($labelWidths[$lane - 1] + $labelWidths[$lane]) / 2.0 + self::NAME_GAP_UNITS * $unit,
                    2.0 * $dotRadius + $idWidths[$lane - 1] + $unit + $badgeWidths[$lane],
                );
            }
        }

        // Every line across lanes, with the gap it crosses in and the lanes it spans.
        /** @var list<array{int, int, int, int, bool}> $crossings commit index, parent index, gap, from lane, merged branch */
        $crossings = [];
        /** @var array<int, array{int, int, int}> $gaps lowest lane, highest lane and number of crossings, per gap */
        $gaps = [];
        foreach ($graph->commits as $index => $commit) {
            // A cherry-pick is joined to the commit it copies as a merge to the branch it takes in, as in Mermaid.
            $sources = array_map(static fn (string $parentId, int $order): array => [$parentId, $commit->isMerge() && $order > 0], $commit->parents, array_keys($commit->parents));
            if (null !== $commit->cherryPickOf) {
                $sources[] = [$commit->cherryPickOf, true];
            }
            foreach ($sources as [$parentId, $merged]) {
                $parent = $indexOf[$parentId] ?? throw new InvalidDiagramException(\sprintf('Commit "%s" references unknown parent "%s".', $commit->id, $parentId));
                $from = $laneOf[$graph->commits[$parent]->branch];
                $to = $laneOf[$commit->branch];
                if ($from === $to) {
                    continue;
                }
                $gap = $merged ? $index : $parent + 1;
                $crossings[] = [$index, $parent, $gap, $from, $merged];
                [$low, $high, $count] = $gaps[$gap] ?? [$from, $from, 0];
                $gaps[$gap] = [min($low, $from, $to), max($high, $from, $to), $count + 1];
            }
        }

        // How far a commit's dot, id and tag reach into a gap whose crossings span lanes $low to $high.
        $reach = function (int $index, int $low, int $high) use ($graph, $laneOf, $dotRadius, $idReach, $badgeReach): float {
            $lane = $laneOf[$graph->commits[$index]->branch];
            if ($lane < $low || $lane > $high) {
                return 0.0;
            }

            return max($dotRadius, $lane < $high ? $idReach($index) : 0.0, $lane > $low ? $badgeReach($index) : 0.0);
        };

        // Columns, from 0 along the axis.
        $columns = [];
        $idEnds = [];
        $badgeEnds = [];
        foreach ($graph->commits as $index => $commit) {
            $lane = $laneOf[$commit->branch];
            $column = 0 === $index ? 0.0 : $columns[$index - 1] + 7.0 * $unit;
            if (isset($idEnds[$lane]) && $graph->showCommitLabels) {
                $column = max($column, $idEnds[$lane] + $unit + $idReach($index));
            }
            if (isset($badgeEnds[$lane]) && $badges[$index] > 0.0) {
                $column = max($column, $badgeEnds[$lane] + $unit + $badgeReach($index));
            }
            if (isset($gaps[$index])) {
                [$low, $high, $count] = $gaps[$index];
                $column = max($column, $columns[$index - 1] + $reach($index - 1, $low, $high) + $reach($index, $low, $high) + ($count + 1) * $unit);
            }
            $columns[$index] = $column;
            $idEnds[$lane] = $column + $idReach($index);
            if ($badges[$index] > 0.0) {
                $badgeEnds[$lane] = $column + $badgeReach($index);
            }
        }
        $axisLength = [] === $columns ? 0.0 : max($columns);

        // Room before the first column for what reaches past it: past the
        // last one when the axis runs upwards, as that one comes first.
        $before = $dotRadius;
        foreach ($columns as $index => $column) {
            $extent = max($dotRadius, $idReach($index), $badgeReach($index));
            $before = max($before, $reversed ? $column + $extent - $axisLength : $extent - $column);
        }

        $titleBlock = $this->titles->blockHeight($graph->title, $theme);
        if ($ltr) {
            $axisOrigin = $margin + ($graph->showBranches ? $labelMaxWidth + 1.5 * $unit : 0.0) + max(1.5 * $unit, $before);
            $laneTopRoom = max($dotRadius, $labelLineHeight / 2.0);
            $hasTopBadges = [] !== array_filter(array_keys($badges), static fn (int $index): bool => $badges[$index] > 0.0 && 0 === $laneOf[$graph->commits[$index]->branch]);
            if ($hasTopBadges) {
                $laneTopRoom = max($laneTopRoom, $dotRadius + 0.5 * $unit + $badgeHeight);
            }
            $laneOrigin = $margin + $titleBlock + $laneTopRoom;
        } else {
            $axisOrigin = $margin + $titleBlock + ($reversed ? 0.0 : ($graph->showBranches ? $labelLineHeight + $unit : 0.0)) + max($unit, $before);
            $laneLeftRoom = max($dotRadius, ($labelWidths[0] ?? 0.0) / 2.0);
            if ($hasBadges) {
                $laneLeftRoom = max($laneLeftRoom, $dotRadius + 0.5 * $unit + max($badges));
            }
            $laneOrigin = $margin + $laneLeftRoom;
        }

        // Where an axis distance and a lane land on the canvas.
        $at = static function (float $axis, int $lane) use ($ltr, $reversed, $axisOrigin, $axisLength, $laneOrigin, $laneAt): array {
            $axis = $axisOrigin + ($reversed ? $axisLength - $axis : $axis);
            $cross = $laneOrigin + $laneAt[$lane];

            return $ltr ? [$axis, $cross] : [$cross, $axis];
        };
        /** @var array<string, array{float, float, int}> $positions */
        $positions = [];
        foreach ($graph->commits as $index => $commit) {
            $lane = $laneOf[$commit->branch];
            $positions[$commit->id] = [...$at($columns[$index], $lane), $lane];
        }

        $maxX = 0.0;
        $maxY = 0.0;
        $extend = static function (float $x, float $y) use (&$maxX, &$maxY): void {
            $maxX = max($maxX, $x);
            $maxY = max($maxY, $y);
        };

        // Lines first so dots paint over them: straight within a lane.
        /** @var list<NodeInterface> $edges */
        $edges = [];
        foreach ($graph->commits as $commit) {
            [$cx, $cy, $cLane] = $positions[$commit->id];
            foreach ($commit->parents as $parentId) {
                [$px, $py, $pLane] = $positions[$parentId];
                if ($pLane === $cLane) {
                    $edges[] = new LineNode($px, $py, $cx, $cy, ShapeStyle::stroked($laneColors[$cLane], $edgeWidth));
                }
            }
        }

        // Then across lanes, each crossing spread over the free part of its gap.
        $placed = [];
        foreach ($crossings as [$index, $parent, $gap, $from, $merged]) {
            [$low, $high, $count] = $gaps[$gap];
            $start = $columns[$gap - 1] + $reach($gap - 1, $low, $high);
            $free = $columns[$gap] - $reach($gap, $low, $high) - $start;
            $placed[$gap] = ($placed[$gap] ?? 0) + 1;
            $anchor = $at($start + $placed[$gap] * $free / ($count + 1), 0)[$ltr ? 0 : 1];

            [$px, $py] = $positions[$graph->commits[$parent]->id];
            [$cx, $cy, $cLane] = $positions[$graph->commits[$index]->id];
            // Coloured as Mermaid colours it: after the branch that starts, or the branch merged.
            $color = $laneColors[$merged ? $from : $cLane];
            $edges[] = new PathNode($this->crossLanePath($ltr, $px, $py, $cx, $cy, $anchor, self::TURN_RADIUS_FACTOR * $unit), ShapeStyle::stroked($color, $edgeWidth));
        }

        // Dots, then ids and tag badges.
        /** @var list<NodeInterface> $dots */
        $dots = [];
        /** @var list<NodeInterface> $decorations */
        $decorations = [];
        foreach ($graph->commits as $commit) {
            [$x, $y, $lane] = $positions[$commit->id];
            $color = $laneColors[$lane];
            $dots = [...$dots, ...$this->dot($commit, $x, $y, $dotRadius, $color, $edgeWidth, $theme)];
            $extend($x + $dotRadius, $y + $dotRadius);

            if ($graph->showCommitLabels) {
                $idMetrics = $this->textMeasurer->measureLine($commit->id, $smallFontSize);
                $idStyle = new TextStyle($theme->fontFamily, $smallFontSize, FontWeight::Normal, $ltr ? TextAnchor::Middle : TextAnchor::Start, $theme->mutedTextColor);
                if ($ltr) {
                    $idBaseline = $y + $dotRadius + 0.5 * $unit + $idMetrics->ascent;
                    $decorations[] = new TextNode($x, $idBaseline, $commit->id, $idStyle);
                    $extend($x + $idMetrics->width / 2.0, $idBaseline + $idMetrics->height - $idMetrics->ascent);
                } else {
                    $idStart = $x + $dotRadius + 0.75 * $unit;
                    $idBaseline = $y + $idMetrics->ascent - $idMetrics->height / 2.0;
                    $decorations[] = new TextNode($idStart, $idBaseline, $commit->id, $idStyle);
                    $extend($idStart + $idMetrics->width, $idBaseline + $idMetrics->height - $idMetrics->ascent);
                }
            }

            if (null !== $badge = $commit->badge()) {
                $tagMetrics = $this->textMeasurer->measureLine($badge, $smallFontSize);
                $badgeWidth = $tagMetrics->width + 2.0 * $badgePadX;
                [$badgeX, $badgeY] = $ltr
                    ? [$x - $badgeWidth / 2.0, $y - $dotRadius - 0.5 * $unit - $badgeHeight]
                    : [$x - $dotRadius - 0.5 * $unit - $badgeWidth, $y - $badgeHeight / 2.0];
                $decorations[] = new RectNode($badgeX, $badgeY, $badgeWidth, $badgeHeight, new ShapeStyle(fill: $theme->nodeFillColor, stroke: $theme->nodeStrokeColor), cornerRadius: 0.375 * $unit);
                $decorations[] = new TextNode($badgeX + $badgeWidth / 2.0, $badgeY + $badgePadY + $tagMetrics->ascent, $badge, new TextStyle($theme->fontFamily, $smallFontSize, FontWeight::Normal, TextAnchor::Middle, $theme->textColor));
                $extend($badgeX + $badgeWidth, $badgeY + $badgeHeight);
            }
        }

        // Branch names at the start of their lanes: left, top, or bottom when the axis runs upwards.
        if ($graph->showBranches) {
            $bottomLabels = $maxY + $unit;
            foreach ($branches as $lane => $branch) {
                $metrics = $this->textMeasurer->measureLine($branch->name, $theme->fontSize, FontWeight::Bold);
                $style = new TextStyle($theme->fontFamily, $theme->fontSize, FontWeight::Bold, $ltr ? TextAnchor::End : TextAnchor::Middle, self::branchNameColor($theme, $laneColors[$lane]));
                $cross = $laneOrigin + $laneAt[$lane];
                if ($ltr) {
                    $baseline = $cross + $metrics->ascent - $metrics->height / 2.0;
                    $decorations[] = new TextNode($margin + $labelMaxWidth, $baseline, $branch->name, $style);
                } else {
                    $baseline = ($reversed ? $bottomLabels : $margin + $titleBlock) + $metrics->ascent;
                    $decorations[] = new TextNode($cross, $baseline, $branch->name, $style);
                    $extend($cross + $metrics->width / 2.0, $baseline);
                }
                $extend($ltr ? $margin + $labelMaxWidth : $cross, $baseline + $metrics->height - $metrics->ascent);
            }
        }

        // A branch -> color legend at the bottom left, when asked for.
        if ($graph->showLegend && [] !== $branches) {
            $legend = new Legend(array_map(fn (int $lane, Branch $branch): LegendEntry => new LegendEntry($branch->name, $laneColors[$lane]), array_keys($branches), $branches));
            [$legendWidth, $legendHeight] = $this->legends->measure($legend, $theme);
            $legendTop = $maxY + 3.0 * $unit;
            $decorations = [...$decorations, ...$this->legends->nodes($legend, $theme, $margin, $legendTop)];
            $extend($margin + $legendWidth, $legendTop + $legendHeight);
        }

        $width = max($maxX + $margin, 2.0 * $margin);
        $height = max($maxY + $margin, 2.0 * $margin);

        // Title last: centered, so it needs the final width.
        if (null !== $graph->title) {
            $width = max($width, $this->titles->measure($graph->title, $theme)->width + 2.0 * $margin);
            $decorations[] = $this->titles->node($graph->title, $theme, $width / 2.0, $margin);
        }

        return new Scene($width, $height, $theme->backgroundColor, [...$edges, ...$dots, ...$decorations], title: $graph->title?->text);
    }

    /**
     * The branches in lane order, as Mermaid sorts them: by `order`, a
     * branch without one, or with `order: 0`, taking "0.<its index>", the
     * first one 0.
     *
     * @param list<Branch> $branches
     *
     * @return list<Branch>
     */
    private function lanes(array $branches): array
    {
        $keys = [];
        foreach ($branches as $index => $branch) {
            // Mermaid reads `order: 0` as no order at all: such a branch ties with the unordered ones.
            $order = 0 === $branch->order && 0 !== $index ? null : $branch->order;
            $keys[$index] = (float) ($order ?? (0 === $index ? 0 : '0.'.$index));
        }
        $indexes = array_keys($branches);
        usort($indexes, static fn (int $a, int $b): int => [$keys[$a], $a] <=> [$keys[$b], $b]);

        return array_map(static fn (int $index): Branch => $branches[$index], $indexes);
    }

    /**
     * A highlighted commit is a square, a reverted one a crossed dot, a
     * cherry-pick a dot with a hollow core, and a merge a ring.
     *
     * @return list<NodeInterface>
     */
    private function dot(Commit $commit, float $x, float $y, float $radius, string $color, float $edgeWidth, Theme $theme): array
    {
        $style = $commit->isMerge()
            ? new ShapeStyle(fill: $theme->backgroundColor, stroke: $color, strokeWidth: $edgeWidth)
            : ShapeStyle::filled($color);
        $nodes = [CommitType::Highlight === $commit->type
            ? new RectNode($x - $radius, $y - $radius, 2.0 * $radius, 2.0 * $radius, $style, cornerRadius: 0.25 * $radius)
            : new CircleNode($x, $y, $radius, $style)];
        if (CommitType::Reverse === $commit->type) {
            $arm = 0.45 * $radius;
            $crossStyle = new ShapeStyle(stroke: $commit->isMerge() ? $color : $theme->backgroundColor, strokeWidth: $edgeWidth);
            $nodes[] = new LineNode($x - $arm, $y - $arm, $x + $arm, $y + $arm, $crossStyle);
            $nodes[] = new LineNode($x - $arm, $y + $arm, $x + $arm, $y - $arm, $crossStyle);
        }
        if (null !== $commit->cherryPickOf) {
            $nodes[] = new CircleNode($x, $y, 0.4 * $radius, ShapeStyle::filled($theme->backgroundColor));
        }

        return $nodes;
    }

    /**
     * The lane colour when it reads as text on the background (4.5:1),
     * otherwise the text colour: the lane line beside it still names it.
     */
    private static function branchNameColor(Theme $theme, string $color): string
    {
        return (Contrast::ratio($color, $theme->backgroundColor) ?? 0.0) >= 4.5 ? $color : $theme->textColor;
    }

    /**
     * Along the parent's lane to $anchor on the axis, across to the
     * child's lane there, then along it to the child, with rounded turns.
     */
    private function crossLanePath(bool $ltr, float $px, float $py, float $cx, float $cy, float $anchor, float $maxRadius): string
    {
        // Worked out left to right, then swapped for a vertical axis.
        [$pa, $pl, $ca, $cl] = $ltr ? [$px, $py, $cx, $cy] : [$py, $px, $cy, $cx];
        $radius = $this->cornerRadius($maxRadius, abs($anchor - $pa), abs($ca - $anchor), abs($cl - $pl) / 2.0);
        $across = $cl >= $pl ? 1.0 : -1.0;
        $first = $anchor >= $pa ? 1.0 : -1.0;
        $second = $ca >= $anchor ? 1.0 : -1.0;
        $points = [
            [$pa, $pl],
            [$anchor - $first * $radius, $pl], [$anchor, $pl], [$anchor, $pl + $across * $radius],
            [$anchor, $cl - $across * $radius], [$anchor, $cl], [$anchor + $second * $radius, $cl],
            [$ca, $cl],
        ];

        return 'M '.implode(' ', array_map(
            static fn (string $command, array $point): string => $command.($ltr
                ? PathData::number($point[0]).' '.PathData::number($point[1])
                : PathData::number($point[1]).' '.PathData::number($point[0])),
            ['', 'L ', 'Q ', '', 'L ', 'Q ', '', 'L '],
            $points,
        ));
    }

    private function cornerRadius(float $maxRadius, float ...$segments): float
    {
        return min($maxRadius, ...array_filter($segments, static fn (float $segment): bool => $segment > 0.0));
    }
}
