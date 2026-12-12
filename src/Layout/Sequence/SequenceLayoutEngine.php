<?php

declare(strict_types=1);

namespace Atelier\Diagram\Layout\Sequence;

use Atelier\Diagram\Layout\Support\ArrowHeadFactory;
use Atelier\Diagram\Layout\Support\LabelLines;
use Atelier\Diagram\Layout\Support\PathData;
use Atelier\Diagram\Layout\Support\ThemeTextMeasurer;
use Atelier\Diagram\Layout\Support\TitleArtist;
use Atelier\Diagram\Model\ArrowHead;
use Atelier\Diagram\Model\LineStyle;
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
use Atelier\Diagram\Sequence\NotePlacement;
use Atelier\Diagram\Sequence\Participant;
use Atelier\Diagram\Sequence\SequenceBlock;
use Atelier\Diagram\Sequence\SequenceBlockKind;
use Atelier\Diagram\Sequence\SequenceDiagram;
use Atelier\Diagram\Support\Decimal;
use Atelier\Diagram\Theme\Theme;
use Atelier\Layout\Alignment;
use Atelier\Layout\Constraint\BoxConstraints;
use Atelier\Layout\Element\Frame;
use Atelier\Layout\Element\Grid;
use Atelier\Layout\Element\TextBlock;
use Atelier\Layout\Geometry\Rect;
use Atelier\Layout\Grid\TrackSize;
use Atelier\Layout\LayoutContext;
use Atelier\Layout\LayoutSolver;
use Atelier\Layout\Text\FontWeight;
use Atelier\Layout\Text\TextLayout;
use Atelier\Layout\Text\TextMeasurerInterface;

/**
 * Lays out a sequence diagram as participant tracks and message rows.
 *
 * Participant columns are solved through atelier/layout Grid tracks. The
 * diagram engine then consumes those solved frames to place lifelines,
 * message lines, labels and arrowheads. This deliberately exercises the
 * shared layout package without making it responsible for SVG-specific
 * routing yet.
 */
final class SequenceLayoutEngine
{
    private readonly TitleArtist $titles;

    private readonly ArrowHeadFactory $arrowHeads;

    public function __construct(
        private readonly TextMeasurerInterface $measurer = new ThemeTextMeasurer(),
    ) {
        $this->titles = new TitleArtist($this->measurer);
        $this->arrowHeads = new ArrowHeadFactory();
    }

    public function layout(SequenceDiagram $diagram, Theme $theme): Scene
    {
        $su = $theme->spacingUnit;
        $fontSize = $theme->fontSize;
        $participantCount = \count($diagram->participants);
        $rowCount = max(1, \count($diagram->messages));
        $margin = 4.0 * $su;
        $gap = 4.0 * $su;
        $headerHeight = $this->headerHeight($diagram->participants, $theme);
        $messageTopGap = 3.0 * $su;
        $messageBottomGap = 2.5 * $su;
        $titleHeight = $this->titles->blockHeight($diagram->title, $theme);
        $minTrackWidth = $this->minTrackWidth($diagram->participants, $theme);
        $messageLabelWidth = 24.0 * $su;
        $messageTextStyle = new TextStyle($theme->fontFamily, 0.88 * $fontSize, FontWeight::Normal, TextAnchor::Middle, $theme->textColor);
        $context = new LayoutContext(textMeasurer: $this->measurer);

        // Fragment and branch labels occupy a header band before the first
        // message in their range. Without that reserve, labels such as
        // "loop status polling" and "Show status" are painted on top of one
        // another even though their individual text metrics are correct.
        // Nested fragments stack: each one opens below the fragments that
        // contain it and closes above them.
        $messageRowHeaderReserves = array_fill(0, $rowCount, 0.0);
        $messageRowFooterReserves = array_fill(0, $rowCount, 0.0);
        $branchReserves = array_fill(0, $rowCount, 0.0);
        // A title broken with `<br>` takes a line more for each break.
        $titleLine = LabelLines::LINE_HEIGHT * 0.82 * $fontSize;
        /** @var array<int, array{depth: int, top: float, bottom: float}> $blockSlots */
        $blockSlots = [];
        foreach ($diagram->blocks as $block) {
            foreach ($block->branches as $branch) {
                if ($branch->firstMessageIndex !== $block->firstMessageIndex) {
                    $branchReserves[$branch->firstMessageIndex] = 2.5 * $su + substr_count($branch->label, "\n") * $titleLine;
                }
            }
        }
        foreach ($diagram->blocks as $order => $block) {
            $slot = ['depth' => 0, 'top' => 0.0, 'bottom' => 0.0];
            foreach ($diagram->blocks as $otherOrder => $other) {
                $contains = $otherOrder !== $order
                    && $other->firstMessageIndex <= $block->firstMessageIndex
                    && $other->lastMessageIndex >= $block->lastMessageIndex
                    && ($otherOrder > $order || $other->firstMessageIndex !== $block->firstMessageIndex || $other->lastMessageIndex !== $block->lastMessageIndex);
                if (!$contains) {
                    continue;
                }
                ++$slot['depth'];
                if ($other->firstMessageIndex === $block->firstMessageIndex) {
                    $slot['top'] += $this->blockHeaderHeight($other, $su, $titleLine);
                }
                if ($other->lastMessageIndex === $block->lastMessageIndex) {
                    $slot['bottom'] += 0.9 * $su;
                }
            }
            $blockSlots[$order] = $slot;
            $first = $block->firstMessageIndex;
            $messageRowHeaderReserves[$first] = max($messageRowHeaderReserves[$first] ?? 0.0, $slot['top'] + $this->blockHeaderHeight($block, $su, $titleLine));
            $messageRowFooterReserves[$block->lastMessageIndex] = max($messageRowFooterReserves[$block->lastMessageIndex] ?? 0.0, $slot['bottom'] + 2.2 * $su);
        }
        foreach ($branchReserves as $index => $reserve) {
            $messageRowHeaderReserves[$index] = ($messageRowHeaderReserves[$index] ?? 0.0) + $reserve;
        }

        // Notes sit below the message they follow and lengthen its row. A
        // note written after fragment boundaries sits by the next message
        // instead: above its row when only `end` lines come before it, so
        // outside the frames they close, otherwise below the row's headers
        // and separators, inside the fragment it opens.
        $noteTextStyle = new TextStyle($theme->fontFamily, 0.82 * $fontSize, FontWeight::Normal, TextAnchor::Middle, $theme->textColor);
        $endsAfter = [];
        foreach ($diagram->blocks as $block) {
            $endsAfter[$block->lastMessageIndex] = ($endsAfter[$block->lastMessageIndex] ?? 0) + 1;
        }
        /** @var array<int, array{w: float, h: float}> $noteBoxes */
        $noteBoxes = [];
        /** @var array<int, array{0: string, 1: int}> $noteSlots note index => slot (trail, pre, lead, post), row */
        $noteSlots = [];
        /** @var array<string, array<int, float>> $noteReserves slot => row => height */
        $noteReserves = ['trail' => [], 'pre' => [], 'lead' => [], 'post' => []];
        $lastRow = \count($diagram->messages) - 1;
        foreach ($diagram->notes as $index => $note) {
            $noteLayout = $this->wrappedTextLayout('sequence.note.'.$index, $note->text, 22.0 * $su, $noteTextStyle->fontSize, FontWeight::Normal, 1.2, $context);
            $noteBoxes[$index] = ['w' => $noteLayout->contentWidth + 2.0 * $su, 'h' => $noteLayout->contentHeight + 1.4 * $su];
            $row = $note->afterMessageIndex;
            $slot = 'trail';
            if ($note->boundaries > 0 && $row < $lastRow) {
                $slot = $note->boundaries <= ($endsAfter[$row] ?? 0) ? 'pre' : 'lead';
                ++$row;
            } elseif ($note->boundaries > 0) {
                // After the closing `end` lines of the last message.
                $slot = 'post';
            }
            $noteSlots[$index] = [$slot, $row];
            $noteReserves[$slot][$row] = ($noteReserves[$slot][$row] ?? 0.0) + $noteBoxes[$index]['h'] + $su;
        }
        $noteTrailers = $noteReserves['trail'];
        $messageTopGap += $noteTrailers[-1] ?? 0.0;
        $messageBottomGap += array_sum($noteReserves['post']);

        $messageLabelReserve = $this->messageLabelReserve($diagram, $theme, $messageLabelWidth, $context);

        // A note beside the first or the last lifeline needs room outside
        // it, and inside the frames of the fragments it is in.
        $sideRoom = [0.0, 0.0];
        $outer = [array_key_first($diagram->participants), array_key_last($diagram->participants)];
        foreach ($diagram->notes as $index => $note) {
            [$slot, $row] = $noteSlots[$index];
            $depth = 0;
            foreach ($diagram->blocks as $block) {
                // Above its row, a note is outside the frames that open there.
                $opened = 'pre' === $slot ? $block->firstMessageIndex < $row : $block->firstMessageIndex <= $row;
                $depth += (int) ('post' !== $slot && $opened && $row <= $block->lastMessageIndex);
            }
            $frames = $depth > 0 ? $su + 0.8 * $su * ($depth - 1) + 0.5 * $su : 0.0;
            foreach ([[NotePlacement::LeftOf, 0], [NotePlacement::RightOf, 1]] as [$placement, $side]) {
                if ($placement === $note->placement && $note->participants[0] === $diagram->participants[$outer[$side]]->id) {
                    $sideRoom[$side] = max($sideRoom[$side], $noteBoxes[$index]['w'] + 1.5 * $su - $minTrackWidth / 2.0 + $frames);
                }
            }
        }

        $width = max(
            360.0,
            $margin * 2.0 + $sideRoom[0] + $sideRoom[1] + $participantCount * $minTrackWidth + max(0, $participantCount - 1) * $gap,
            $margin * 2.0 + $messageLabelReserve,
            $margin * 2.0 + ([] === $noteBoxes ? 0.0 : max(array_column($noteBoxes, 'w'))),
        );

        // A message label wraps to the lifelines it spans, so it stays clear
        // of the lanes beside them; a self-message's to one lane.
        $lane = array_flip(array_map(static fn (Participant $participant): string => $participant->id, $diagram->participants));
        $lanePitch = ($width - $margin * 2.0 - $sideRoom[0] - $sideRoom[1] + $gap) / max(1, $participantCount);
        /** @var array<int, float> $messageWrapWidths */
        $messageWrapWidths = [];
        $messageBandHeights = [];
        /** @var array<int, float> $messageDrops how far the arrow sits below its band's centre, under a label of several lines */
        $messageDrops = [];
        foreach ($diagram->messages as $index => $message) {
            $span = max(1, abs(($lane[$message->to] ?? 0) - ($lane[$message->from] ?? 0)));
            $messageWrapWidths[$index] = min($messageLabelWidth, $span * $lanePitch - 2.0 * $su);
            $labelLayout = $this->wrappedTextLayout('sequence.message.'.$index, $message->label, $messageWrapWidths[$index], $messageTextStyle->fontSize, FontWeight::Normal, 1.16, $context);
            $messageBandHeights[$index] = max(4.4 * $su, $labelLayout->contentHeight + 2.8 * $su);
            $messageDrops[$index] = max(0.0, $labelLayout->contentHeight - 1.16 * $messageTextStyle->fontSize) / 2.0;
        }
        $messageRowHeights = [];
        for ($index = 0; $index < $rowCount; ++$index) {
            $messageBandHeights[$index] ??= 4.4 * $su;
            $messageRowHeights[$index] = $messageBandHeights[$index]
                + $messageRowHeaderReserves[$index]
                + $messageRowFooterReserves[$index]
                + ($noteTrailers[$index] ?? 0.0)
                + ($noteReserves['pre'][$index] ?? 0.0)
                + ($noteReserves['lead'][$index] ?? 0.0);
        }
        $messageRowsHeight = array_sum($messageRowHeights);
        $height = $margin + $titleHeight + $headerHeight + $messageTopGap + $messageRowsHeight + $messageBottomGap + $margin;

        $contentTop = $margin + $titleHeight;
        $grid = Grid::tracks('participants', array_fill(0, $participantCount, TrackSize::fr()))
            ->gap($gap)
            ->align(Alignment::Stretch, Alignment::Stretch);
        foreach ($diagram->participants as $participant) {
            $grid = $grid->add(new Frame('participant.'.$participant->id, new BoxConstraints(minWidth: $minTrackWidth, minHeight: $headerHeight)));
        }

        $layout = (new LayoutSolver(new LayoutContext(snapStep: 0.5)))->solve(
            $grid,
            new Rect($margin + $sideRoom[0], $contentTop, $width - $margin * 2.0 - $sideRoom[0] - $sideRoom[1], $headerHeight),
        );

        /** @var list<NodeInterface> $nodes */
        $nodes = [];
        if (null !== $diagram->title) {
            $nodes[] = $this->titles->node($diagram->title, $theme, $width / 2.0, $margin);
        }

        $textStyle = new TextStyle($theme->fontFamily, $fontSize, FontWeight::Normal, TextAnchor::Middle, $theme->textColor);
        $headerStyle = new ShapeStyle($theme->nodeFillColor, $theme->nodeStrokeColor, $theme->strokeWidth);
        $lifelineStyle = new ShapeStyle(null, $theme->mutedTextColor, $theme->strokeWidth, LineStyle::Dotted, 0.75);
        $messageStyle = new ShapeStyle(null, $theme->edgeColor, $theme->strokeWidth);

        /** @var array<string, float> $laneCenters */
        $laneCenters = [];
        $lifelineTop = $contentTop + $headerHeight;
        $lifelineBottom = $height - $margin;
        $messageCenters = [];
        $messageTopEdges = [];
        $messageBottomEdges = [];
        $messageCursor = $lifelineTop + $messageTopGap;
        $noteTopEdges = ['trail' => [-1 => $lifelineTop + 3.0 * $su], 'pre' => [], 'lead' => [], 'post' => []];
        for ($index = 0; $index < $rowCount; ++$index) {
            $rowHeight = $messageRowHeights[$index];
            $headerReserve = $messageRowHeaderReserves[$index];
            $noteTopEdges['pre'][$index] = $messageCursor;
            $top = $messageCursor + ($noteReserves['pre'][$index] ?? 0.0);
            $messageTopEdges[$index] = $top;
            $noteTopEdges['lead'][$index] = $top + $headerReserve;
            $band = $top + $headerReserve + ($noteReserves['lead'][$index] ?? 0.0);
            $messageCenters[$index] = $band + $messageBandHeights[$index] / 2.0 + ($messageDrops[$index] ?? 0.0);
            $noteTopEdges['trail'][$index] = $band + $messageBandHeights[$index];
            $messageBottomEdges[$index] = $messageCursor + $rowHeight;
            $messageCursor += $rowHeight;
        }
        $noteTopEdges['post'][$lastRow] = $messageCursor + $su;

        foreach ($diagram->blocks as $order => $block) {
            if (SequenceBlockKind::Rect !== $block->kind) {
                continue;
            }
            [$blockX, $blockTop, $blockWidth, $blockHeight] = $this->blockFrame($block, $blockSlots[$order], $messageTopEdges, $messageBottomEdges, $branchReserves, $margin, $width, $su);
            $nodes[] = new RectNode($blockX, $blockTop, $blockWidth, $blockHeight, new ShapeStyle($block->label, opacity: 0.35), 6.0);
        }

        // The grid holds one frame per participant, in participant order.
        foreach (array_values($diagram->participants) as $index => $participant) {
            $frame = $layout->root->children[$index]->frame;
            $cx = $frame->x + $frame->width / 2.0;
            $laneCenters[$participant->id] = $cx;
            $label = LabelLines::of($this->measurer, $participant->label, $textStyle);
            if ($participant->actor) {
                $figure = ShapeStyle::stroked($theme->nodeStrokeColor, $theme->strokeWidth);
                $top = $frame->y + $frame->height - $label->height - 5.0 * $su;
                $nodes[] = new CircleNode($cx, $top + 0.8 * $su, 0.8 * $su, new ShapeStyle($theme->nodeFillColor, $theme->nodeStrokeColor, $theme->strokeWidth));
                $nodes[] = new PathNode(\sprintf(
                    'M %1$s %2$s V %3$s M %4$s %5$s H %6$s M %4$s %7$s L %1$s %3$s L %6$s %7$s',
                    PathData::number($cx),
                    PathData::number($top + 1.6 * $su),
                    PathData::number($top + 3.2 * $su),
                    PathData::number($cx - 1.2 * $su),
                    PathData::number($top + 2.2 * $su),
                    PathData::number($cx + 1.2 * $su),
                    PathData::number($top + 4.5 * $su),
                ), $figure);
                $nodes = [...$nodes, ...$label->nodes($cx, $frame->y + $frame->height - $label->height, $textStyle)];
            } else {
                $nodes[] = new RectNode($frame->x, $frame->y, $frame->width, $frame->height, $headerStyle, 4.0);
                $nodes = [...$nodes, ...$label->nodes($cx, $frame->y + ($frame->height - $label->height) / 2.0, $textStyle)];
            }
            $nodes[] = new LineNode($cx, $lifelineTop, $cx, $lifelineBottom, $lifelineStyle);
        }

        // Block frames are outlines only: an opaque fill would cover lifelines
        // and clash with any theme whose canvas is not light.
        $blockStyle = new ShapeStyle(null, $theme->mutedTextColor, $theme->strokeWidth, opacity: 0.85);
        $blockTextStyle = new TextStyle($theme->fontFamily, 0.82 * $fontSize, FontWeight::Bold, TextAnchor::Start, $theme->mutedTextColor);
        foreach ($diagram->blocks as $order => $block) {
            if (SequenceBlockKind::Rect === $block->kind) {
                continue;
            }
            [$blockX, $top, $blockWidth, $blockHeight] = $this->blockFrame($block, $blockSlots[$order], $messageTopEdges, $messageBottomEdges, $branchReserves, $margin, $width, $su);
            $nodes[] = new RectNode($blockX, $top, $blockWidth, $blockHeight, $blockStyle, 6.0);
            // The title stands on a halo, as a branch title does, so no lifeline runs through it.
            $titleLines = LabelLines::of($this->measurer, $block->kind->value.' '.$block->label, $blockTextStyle);
            $nodes[] = new RectNode($blockX + 0.6 * $su, $top + 0.6 * $su, $titleLines->width + 0.8 * $su, $titleLines->height, ShapeStyle::filled($theme->backgroundColor));
            array_push($nodes, ...$titleLines->nodes($blockX + $su, $top + 0.6 * $su, $blockTextStyle));

            foreach ($block->branches as $branch) {
                if ($branch->firstMessageIndex === $block->firstMessageIndex) {
                    continue;
                }
                $separatorY = ($messageTopEdges[$branch->firstMessageIndex] ?? $top) + 0.9 * $su;
                $nodes[] = new LineNode(
                    $blockX + 0.5 * $su,
                    $separatorY,
                    $blockX + $blockWidth - 0.5 * $su,
                    $separatorY,
                    new ShapeStyle(null, $theme->mutedTextColor, max(1.0, 0.75 * $theme->strokeWidth), LineStyle::Dashed),
                );
                // The first line sits on the separator, the others below it.
                $branchLines = LabelLines::of($this->measurer, $branch->label, $blockTextStyle);
                $branchTop = $separatorY - ($branchLines->height - (\count($branchLines->lines) - 1) * $titleLine) / 2.0;
                $nodes[] = new RectNode(
                    $blockX + $su - 0.4 * $su,
                    $branchTop,
                    $branchLines->width + 0.8 * $su,
                    $branchLines->height,
                    ShapeStyle::filled($theme->backgroundColor),
                );
                array_push($nodes, ...$branchLines->nodes($blockX + $su, $branchTop, $blockTextStyle));
            }
        }

        foreach ($diagram->activations as $activation) {
            // SequenceDiagram rejects an activation of an unknown participant,
            // and every participant has a lane.
            $x = $laneCenters[$activation->participant];
            $top = ($messageCenters[$activation->firstMessageIndex] ?? $lifelineTop + $messageTopGap) + 0.75 * $su;
            $bottom = ($messageCenters[$activation->lastMessageIndex] ?? $top) + 2.0 * $su;
            $nodes[] = new RectNode(
                $x - 0.45 * $su,
                $top,
                0.9 * $su,
                max(1.25 * $su, $bottom - $top),
                new ShapeStyle($theme->nodeFillColor, $theme->nodeStrokeColor, max(1.0, 0.75 * $theme->strokeWidth)),
                2.0,
            );
        }

        $noteStyle = new ShapeStyle($theme->nodeFillColor, $theme->mutedTextColor, max(1.0, 0.75 * $theme->strokeWidth));
        $noteCursors = $noteTopEdges;
        foreach ($diagram->notes as $index => $note) {
            $box = $noteBoxes[$index];
            $lanes = array_map(static fn (string $id): float => $laneCenters[$id] ?? $margin, $note->participants);
            $boxWidth = NotePlacement::Over === $note->placement && \count($lanes) > 1
                ? max($box['w'], max($lanes) - min($lanes) + 4.0 * $su)
                : $box['w'];
            $x = match ($note->placement) {
                NotePlacement::Over => (min($lanes) + max($lanes)) / 2.0 - $boxWidth / 2.0,
                NotePlacement::LeftOf => $lanes[0] - 1.5 * $su - $boxWidth,
                NotePlacement::RightOf => $lanes[0] + 1.5 * $su,
            };
            $x = max($margin, min($x, $width - $margin - $boxWidth));
            [$slot, $row] = $noteSlots[$index];
            $y = $noteCursors[$slot][$row];
            $noteCursors[$slot][$row] = $y + $box['h'] + $su;

            $nodes[] = new RectNode($x, $y, $boxWidth, $box['h'], $noteStyle, 2.0);
            $rendered = $this->wrappedTextLayout('sequence.note.'.$index.'.rendered', $note->text, $boxWidth - 2.0 * $su, $noteTextStyle->fontSize, FontWeight::Normal, 1.2, $context, $x + $su, $y + 0.7 * $su);
            foreach ($rendered->lines as $line) {
                $nodes[] = new TextNode($x + $boxWidth / 2.0, $line->baseline, $line->text, $noteTextStyle);
            }
        }

        $numberStyle = new TextStyle($theme->fontFamily, 0.7 * $fontSize, FontWeight::Bold, TextAnchor::Middle, $theme->inkOn($theme->edgeColor));
        $numbers = self::messageNumbers($diagram);
        foreach ($diagram->messages as $index => $message) {
            $y = $messageCenters[$index] ?? $lifelineTop + $messageTopGap;
            $style = $message->arrow->isDashed()
                ? new ShapeStyle(null, $theme->edgeColor, $theme->strokeWidth, LineStyle::Dashed)
                : $messageStyle;

            $fromX = $laneCenters[$message->from] ?? $margin;
            $toX = $laneCenters[$message->to] ?? $width - $margin;

            if ($fromX === $toX) {
                $nodes = [...$nodes, ...$this->selfMessage($fromX, $y, $su, $style, $theme, $message->arrow->head())];
                $labelX = min($width - $margin, $fromX + 3.0 * $su);
            } else {
                $nodes[] = new LineNode($fromX, $y, $toX, $y, $style);
                $head = $this->messageHead($message->arrow->head(), $toX, $y, $toX > $fromX ? 1.0 : -1.0, $theme);
                if (null !== $head) {
                    $nodes[] = $head;
                }
                $labelX = ($fromX + $toX) / 2.0;
            }

            if (null !== $number = $numbers[$index]) {
                $numberMetrics = $this->measurer->measureLine($number, $numberStyle->fontSize, FontWeight::Bold);
                // A self-message carries its number on the far side of its loop, clear of the label.
                [$numberX, $numberY] = $fromX === $toX ? [$fromX + 4.0 * $su, $y + 0.8 * $su] : [$fromX, $y];
                $nodes[] = new CircleNode($numberX, $numberY, 0.95 * $su, ShapeStyle::filled($theme->edgeColor));
                $nodes[] = new TextNode($numberX, $numberY - $numberMetrics->height / 2.0 + $numberMetrics->ascent, $number, $numberStyle);
            }

            $nodes = [...$nodes, ...$this->messageLabelNodes($index, $message->label, $labelX, $y, $messageWrapWidths[$index], $theme, $messageTextStyle, $context)];
        }

        return new Scene($width, $height, $theme->backgroundColor, $nodes, title: $diagram->title?->text);
    }

    /**
     * @param list<Participant> $participants
     */
    private function headerHeight(array $participants, Theme $theme): float
    {
        $height = 0.0;
        $actors = false;
        foreach ($participants as $participant) {
            $height = max($height, $this->participantLabel($participant, $theme)->height);
            $actors = $actors || $participant->actor;
        }

        // An actor is a figure with its name underneath, taller than a box.
        return $height + ($actors ? 5.0 : 3.0) * $theme->spacingUnit;
    }

    private function participantLabel(Participant $participant, Theme $theme): LabelLines
    {
        return LabelLines::of($this->measurer, $participant->label, new TextStyle($theme->fontFamily, $theme->fontSize));
    }

    private function blockHeaderHeight(SequenceBlock $block, float $su, float $titleLine): float
    {
        return SequenceBlockKind::Rect === $block->kind ? $su : 2.75 * $su + substr_count($block->label, "\n") * $titleLine;
    }

    /**
     * @param array{depth: int, top: float, bottom: float} $slot
     * @param array<int, float>                            $topEdges
     * @param array<int, float>                            $bottomEdges
     * @param array<int, float>                            $branchReserves
     *
     * @return array{0: float, 1: float, 2: float, 3: float} x, y, width, height
     */
    private function blockFrame(SequenceBlock $block, array $slot, array $topEdges, array $bottomEdges, array $branchReserves, float $margin, float $width, float $su): array
    {
        $inset = $margin + $su + 0.8 * $su * $slot['depth'];
        $top = ($topEdges[$block->firstMessageIndex] ?? 0.0) + $slot['top'];
        if ($slot['depth'] > 0) {
            $top += $branchReserves[$block->firstMessageIndex] ?? 0.0;
        }
        $bottom = ($bottomEdges[$block->lastMessageIndex] ?? $top + 4.4 * $su) - $su - $slot['bottom'];

        return [$inset, $top, $width - 2.0 * $inset, $bottom - $top];
    }

    /**
     * @param list<Participant> $participants
     */
    private function minTrackWidth(array $participants, Theme $theme): float
    {
        $width = 10.0 * $theme->spacingUnit;
        foreach ($participants as $participant) {
            $width = max($width, $this->participantLabel($participant, $theme)->width + 4.0 * $theme->spacingUnit);
        }

        return $width;
    }

    private function messageLabelReserve(SequenceDiagram $diagram, Theme $theme, float $maxWidth, LayoutContext $context): float
    {
        $width = 0.0;
        foreach ($diagram->messages as $message) {
            $layout = $this->wrappedTextLayout('sequence.message.reserve', $message->label, $maxWidth, 0.88 * $theme->fontSize, FontWeight::Normal, 1.16, $context);
            $width = max($width, $layout->contentWidth + 2.0 * $theme->spacingUnit);
        }

        return $width;
    }

    /**
     * @return list<NodeInterface>
     */
    private function messageLabelNodes(int $index, string $text, float $centerX, float $arrowY, float $maxWidth, Theme $theme, TextStyle $style, LayoutContext $context): array
    {
        $su = $theme->spacingUnit;
        $layout = $this->wrappedTextLayout('sequence.message.'.$index.'.label', $text, $maxWidth, $style->fontSize, $style->fontWeight, 1.16, $context);
        $x = $centerX - $layout->contentWidth / 2.0;
        $y = $arrowY - $layout->contentHeight - 0.65 * $su;
        $rendered = $this->wrappedTextLayout('sequence.message.'.$index.'.rendered', $text, $layout->contentWidth, $style->fontSize, $style->fontWeight, 1.16, $context, $x, $y);
        $nodes = [
            new RectNode(
                $x - 0.65 * $su,
                $y - 0.3 * $su,
                $layout->contentWidth + 1.3 * $su,
                $layout->contentHeight + 0.6 * $su,
                ShapeStyle::filled($theme->backgroundColor),
                0.35 * $su,
            ),
        ];
        foreach ($rendered->lines as $line) {
            $nodes[] = new TextNode($line->frame->x + $line->frame->width / 2.0, $line->baseline, $line->text, $style);
        }

        return $nodes;
    }

    private function wrappedTextLayout(string $id, string $text, float $width, float $fontSize, FontWeight $weight, float $lineHeight, LayoutContext $context, float $x = 0.0, float $y = 0.0): TextLayout
    {
        return TextBlock::of($id, $text, $fontSize)
            ->weight($weight)
            ->lineHeight($lineHeight)
            ->breakWords()
            ->align(Alignment::Center, Alignment::Start)
            ->layout($context, new Rect($x, $y, $width, 1_000_000.0));
    }

    /**
     * @return list<NodeInterface>
     */
    private function selfMessage(float $x, float $y, float $su, ShapeStyle $style, Theme $theme, ArrowHead $head): array
    {
        $loopWidth = 4.0 * $su;
        $loopHeight = 1.6 * $su;
        $path = \sprintf(
            'M %s %s H %s V %s H %s',
            PathData::number($x),
            PathData::number($y),
            PathData::number($x + $loopWidth),
            PathData::number($y + $loopHeight),
            PathData::number($x),
        );

        return array_values(array_filter([
            new PathNode($path, $style),
            $this->messageHead($head, $x, $y + $loopHeight, -1.0, $theme),
        ]));
    }

    private function messageHead(ArrowHead $head, float $x, float $y, float $direction, Theme $theme): ?PathNode
    {
        if (ArrowHead::Arrow === $head) {
            return $this->arrowHead($x, $y, $direction, $theme);
        }

        return $this->arrowHeads->node($head, $x, $y, $direction, 0.0, 1.15 * $theme->spacingUnit, 0.45 * $theme->spacingUnit, $theme->edgeColor, $theme->strokeWidth);
    }

    private function arrowHead(float $x, float $y, float $direction, Theme $theme): PathNode
    {
        $length = 1.15 * $theme->spacingUnit;
        $half = 0.45 * $theme->spacingUnit;
        $backX = $x - $direction * $length;
        $path = \sprintf(
            'M %s %s L %s %s L %s %s Z',
            PathData::number($x),
            PathData::number($y),
            PathData::number($backX),
            PathData::number($y - $half),
            PathData::number($backX),
            PathData::number($y + $half),
        );

        return new PathNode($path, ShapeStyle::filled($theme->edgeColor));
    }

    /**
     * The number shown on each message, or null, counted as Mermaid counts
     * them: every message adds the step, shown or not; a start sets the
     * step too, to 1 unless written; a start or step of zero keeps the
     * current one.
     *
     * @return list<string|null>
     */
    private static function messageNumbers(SequenceDiagram $diagram): array
    {
        $changes = [];
        foreach ($diagram->numbering as $change) {
            $changes[$change->beforeMessage][] = $change;
        }
        $numbers = [];
        [$current, $step, $visible] = [1.0, 1.0, false];
        foreach (array_keys($diagram->messages) as $index) {
            foreach ($changes[$index] ?? [] as $change) {
                // A start comes with a step, 1 unless written.
                if (null !== $change->start) {
                    $current = 0.0 !== $change->start ? $change->start : $current;
                    $step = 0.0 !== ($change->step ?? 1.0) ? $change->step ?? 1.0 : $step;
                }
                $visible = $change->visible;
            }
            $numbers[] = $visible ? rtrim(rtrim(\sprintf('%.2F', $current), '0'), '.') : null;
            $current = Decimal::round($current + $step);
        }

        return $numbers;
    }
}
