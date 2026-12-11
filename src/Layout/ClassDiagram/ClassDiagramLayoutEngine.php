<?php

declare(strict_types=1);

namespace Atelier\Diagram\Layout\ClassDiagram;

use Atelier\Diagram\ClassDiagram\ClassBox;
use Atelier\Diagram\ClassDiagram\ClassDiagram;
use Atelier\Diagram\ClassDiagram\ClassRelation;
use Atelier\Diagram\ClassDiagram\ClassRelationKind;
use Atelier\Diagram\Layout\Support\ArrowHeadFactory;
use Atelier\Diagram\Layout\Support\ConnectionLabelArtist;
use Atelier\Diagram\Layout\Support\ElementStyle;
use Atelier\Diagram\Layout\Support\LayeredGraph;
use Atelier\Diagram\Layout\Support\PathData;
use Atelier\Diagram\Layout\Support\RankRouter;
use Atelier\Diagram\Layout\Support\TitleArtist;
use Atelier\Diagram\Model\Direction;
use Atelier\Diagram\Model\LineStyle;
use Atelier\Diagram\Scene\LineNode;
use Atelier\Diagram\Scene\NodeInterface;
use Atelier\Diagram\Scene\PathNode;
use Atelier\Diagram\Scene\RectNode;
use Atelier\Diagram\Scene\Scene;
use Atelier\Diagram\Scene\Style\ShapeStyle;
use Atelier\Diagram\Scene\Style\StrokeLineCap;
use Atelier\Diagram\Scene\Style\StrokeLineJoin;
use Atelier\Diagram\Scene\Style\TextAnchor;
use Atelier\Diagram\Scene\Style\TextStyle;
use Atelier\Diagram\Scene\TextNode;
use Atelier\Diagram\Theme\Theme;
use Atelier\Layout\Alignment;
use Atelier\Layout\Connection\OrthogonalConnection;
use Atelier\Layout\Element\Frame;
use Atelier\Layout\Element\Grid;
use Atelier\Layout\Element\TextBlock;
use Atelier\Layout\Geometry\Rect;
use Atelier\Layout\Geometry\RectIndex;
use Atelier\Layout\LayoutContext;
use Atelier\Layout\LayoutSolver;
use Atelier\Layout\Text\CharWidthTextMeasurer;
use Atelier\Layout\Text\FontWeight;
use Atelier\Layout\Text\TextLayout;
use Atelier\Layout\Text\TextMeasurerInterface;

final class ClassDiagramLayoutEngine
{
    private readonly RankRouter $router;

    private readonly ArrowHeadFactory $arrowHeads;

    private readonly ConnectionLabelArtist $connectionLabels;

    private readonly TitleArtist $titles;

    public function __construct(
        private readonly TextMeasurerInterface $measurer = new CharWidthTextMeasurer(heightFactor: 1.4, ascentFactor: 0.92),
    ) {
        $this->router = new RankRouter();
        $this->arrowHeads = new ArrowHeadFactory();
        $this->titles = new TitleArtist($this->measurer);
        $this->connectionLabels = new ConnectionLabelArtist($this->measurer);
    }

    public function layout(ClassDiagram $diagram, Theme $theme): Scene
    {
        $su = $theme->spacingUnit;
        $margin = 4.0 * $su;
        $hasRelationLabels = [] !== array_filter($diagram->relations, static fn (ClassRelation $relation): bool => null !== $relation->label);
        $gap = ($hasRelationLabels ? 14.0 : 5.0) * $su;
        $paddingX = 1.5 * $su;
        $context = new LayoutContext(textMeasurer: $this->measurer);

        $sizes = [];
        $stereotypeHeights = [];
        $headerHeights = [];
        $memberHeights = [];
        foreach ($diagram->classes as $class) {
            $styled = $diagram->styles->forElementInDefinitionOrder($class->id);
            $titleWeight = ElementStyle::weight($styled, FontWeight::Bold);
            $memberWeight = ElementStyle::weight($styled);
            $naturalWidth = $this->measurer->measureLine($class->id, $theme->fontSize, $titleWeight)->width + 2.0 * $paddingX;
            $stereotypeHeight = 0.0;
            if (null !== $class->stereotype) {
                $stereotypeMetrics = $this->measurer->measureLine('«'.$class->stereotype.'»', 0.8 * $theme->fontSize);
                $naturalWidth = max($naturalWidth, $stereotypeMetrics->width + 2.0 * $paddingX);
                $stereotypeHeight = $stereotypeMetrics->height;
            }
            $stereotypeHeights[$class->id] = $stereotypeHeight;
            foreach ($class->members as $member) {
                $naturalWidth = max($naturalWidth, $this->measurer->measureLine($member->text, 0.9 * $theme->fontSize, $memberWeight)->width + 2.0 * $paddingX);
            }
            $width = min(max(16.0 * $su, $naturalWidth), 30.0 * $su);
            $titleLayout = $this->textLayout('class.'.$class->id.'.title', $class->id, $width - 2.0 * $paddingX, $theme->fontSize, $titleWeight, 1.12, $context);
            $headerHeights[$class->id] = max(3.2 * $su, $titleLayout->contentHeight + 1.35 * $su) + $stereotypeHeight;

            $height = $headerHeights[$class->id];
            $memberHeights[$class->id] = [];
            foreach ($class->members as $index => $member) {
                $memberLayout = $this->textLayout('class.'.$class->id.'.member.'.$index, $member->text, $width - 2.0 * $paddingX, 0.9 * $theme->fontSize, $memberWeight, 1.16, $context);
                $memberHeight = max(3.2 * $su, $memberLayout->contentHeight + 2.0 * $su);
                $memberHeights[$class->id][$index] = $memberHeight;
                $height += $memberHeight;
            }
            if ([] === $class->members) {
                $height += 2.7 * $su;
            }
            $sizes[$class->id] = [
                'w' => $width,
                'h' => $height,
            ];
        }

        // A parent sits above its children, a whole above its parts; classes
        // joined by plain associations only share one row.
        $ids = array_map(static fn (ClassBox $class): string => $class->id, $diagram->classes);
        $index = array_flip($ids);
        $hierarchy = [];
        foreach ($diagram->relations as $relation) {
            if ($relation->kind->isHierarchical() && $relation->from !== $relation->to) {
                $hierarchy[] = [$index[$relation->to], $index[$relation->from]];
            }
        }
        $rows = LayeredGraph::of(\count($ids), $hierarchy)->layers;

        $rowGap = 8.0 * $su;
        $rowWidths = [];
        $rowHeights = [];
        foreach ($rows as $row => $vertices) {
            $rowWidths[$row] = max(0, \count($vertices) - 1) * $gap;
            $rowHeights[$row] = 0.0;
            foreach ($vertices as $vertex) {
                $rowWidths[$row] += $sizes[$ids[$vertex]]['w'];
                $rowHeights[$row] = max($rowHeights[$row], $sizes[$ids[$vertex]]['h']);
            }
        }
        $contentWidth = [] === $rowWidths ? 0.0 : max($rowWidths);
        $contentHeight = array_sum($rowHeights) + (\count($rows) - 1) * $rowGap;
        $titleHeight = $this->titles->blockHeight($diagram->title, $theme);
        $width = max(360.0, $contentWidth + 2.0 * $margin);
        $height = max(220.0, $contentHeight + 2.0 * $margin + $titleHeight);

        $frames = [];
        /** @var array<string, int> $rowOf */
        $rowOf = [];
        $solver = new LayoutSolver(new LayoutContext(snapStep: 0.5));
        $rowTop = $margin + $titleHeight + ($height - 2.0 * $margin - $titleHeight - $contentHeight) / 2.0;
        foreach ($rows as $row => $vertices) {
            $grid = Grid::columns('classes.'.$row, \count($vertices))
                ->gap($gap)
                ->align(Alignment::Center, Alignment::Center);
            foreach ($vertices as $vertex) {
                $grid = $grid->add(Frame::preferred('class.'.$ids[$vertex], $sizes[$ids[$vertex]]['w'], $sizes[$ids[$vertex]]['h']));
            }

            $result = $solver->solve($grid, new Rect($margin, $rowTop, $width - 2.0 * $margin, $rowHeights[$row]));
            foreach ($vertices as $vertex) {
                $rowOf[$ids[$vertex]] = $row;
                $frame = $result->frameOf('class.'.$ids[$vertex]);
                if (null !== $frame) {
                    $frames[$ids[$vertex]] = $frame;
                }
            }
            $rowTop += $rowHeights[$row] + $rowGap;
        }

        /** @var list<NodeInterface> $nodes */
        $nodes = [];
        $labelAvoidIndex = RectIndex::from($frames);
        /** @var list<NodeInterface> $relationLabelNodes */
        $relationLabelNodes = [];
        $lanes = 0;
        $connections = [];
        $edges = [];
        foreach ($diagram->relations as $relation) {
            // An edge climbing to a parent row is routed as an upward flow, so
            // it leaves the top of the child and meets the underside of the
            // parent. Within a row, a detour runs below it, where the canvas grows.
            $direction = $rowOf[$relation->to] < $rowOf[$relation->from] ? Direction::BottomToTop : Direction::TopToBottom;
            $connections[] = $this->router->connect($relation->from, $relation->to, $frames, $su, $direction, $lanes);
            $edges[] = [$relation->from, $relation->to];
        }

        // Relations that meet one side of a class each get their own port, so
        // their markers and multiplicities stay apart.
        foreach ($this->router->spread($connections, $edges, $frames) as $index => $connection) {
            $relation = $diagram->relations[$index];
            foreach ($connection->points as $point) {
                $width = max($width, $point->x + $margin);
                $height = max($height, $point->y + $margin);
            }
            $nodes = [...$nodes, ...$this->relationNodes($relation, $connection, $labelAvoidIndex, $theme, false)];
            $relationLabelNodes = [
                ...$relationLabelNodes,
                ...$this->relationNodes($relation, $connection, $labelAvoidIndex, $theme, true),
            ];
        }

        // Centred once the relations have settled the width.
        if (null !== $diagram->title) {
            array_unshift($nodes, $this->titles->node($diagram->title, $theme, $width / 2.0, $margin));
        }

        $boxStyle = new ShapeStyle($theme->nodeFillColor, $theme->nodeStrokeColor, $theme->strokeWidth);
        $separatorStyle = ShapeStyle::stroked($theme->nodeStrokeColor, $theme->strokeWidth);
        $titleStyle = new TextStyle($theme->fontFamily, $theme->fontSize, FontWeight::Bold, TextAnchor::Middle, $theme->textColor);
        $memberStyle = new TextStyle($theme->fontFamily, 0.9 * $theme->fontSize, FontWeight::Normal, TextAnchor::Start, $theme->textColor);
        foreach ($diagram->classes as $class) {
            $frame = $frames[$class->id];
            $headerHeight = $headerHeights[$class->id];
            // The theme, then the class's classes and style on top.
            $styled = $diagram->styles->forElementInDefinitionOrder($class->id);
            $ownTitle = ElementStyle::text($styled, $titleStyle);
            $ownMember = ElementStyle::text($styled, $memberStyle);
            $nodes[] = new RectNode($frame->x, $frame->y, $frame->width, $frame->height, ElementStyle::shape($styled, $boxStyle), 4.0);
            $nodes[] = new LineNode($frame->x, $frame->y + $headerHeight, $frame->right(), $frame->y + $headerHeight, ElementStyle::shape($styled, $separatorStyle));
            $stereotypeHeight = $stereotypeHeights[$class->id];
            if (null !== $class->stereotype) {
                $stereotype = '«'.$class->stereotype.'»';
                $stereotypeMetrics = $this->measurer->measureLine($stereotype, 0.8 * $theme->fontSize);
                $nodes[] = new TextNode($frame->x + $frame->width / 2.0, $frame->y + 0.5 * $su + $stereotypeMetrics->ascent, $stereotype, new TextStyle($theme->fontFamily, 0.8 * $theme->fontSize, FontWeight::Normal, TextAnchor::Middle, $theme->mutedTextColor));
            }
            $titleLayout = $this->textLayout('class.'.$class->id.'.title', $class->id, $frame->width - 2.0 * $paddingX, $theme->fontSize, $ownTitle->fontWeight, 1.12, $context, $frame->x + $paddingX, $frame->y + $stereotypeHeight + ($headerHeight - $stereotypeHeight - $this->textLayout('class.'.$class->id.'.title.measure', $class->id, $frame->width - 2.0 * $paddingX, $theme->fontSize, $ownTitle->fontWeight, 1.12, $context)->contentHeight) / 2.0);
            foreach ($titleLayout->lines as $line) {
                $nodes[] = new TextNode($frame->x + $frame->width / 2.0, $line->baseline, $line->text, $ownTitle);
            }

            $rowTop = $frame->y + $headerHeight;
            foreach ($class->members as $index => $member) {
                $rowHeight = $memberHeights[$class->id][$index];
                $measureLayout = $this->textLayout('class.'.$class->id.'.member.'.$index.'.measure', $member->text, $frame->width - 2.0 * $paddingX, $memberStyle->fontSize, $ownMember->fontWeight, 1.16, $context);
                $memberLayout = $this->textLayout('class.'.$class->id.'.member.'.$index, $member->text, $frame->width - 2.0 * $paddingX, $memberStyle->fontSize, $ownMember->fontWeight, 1.16, $context, $frame->x + $paddingX, $rowTop + ($rowHeight - $measureLayout->contentHeight) / 2.0);
                foreach ($memberLayout->lines as $line) {
                    $nodes[] = new TextNode($line->frame->x, $line->baseline, $line->text, $ownMember);
                }
                $rowTop += $rowHeight;
            }
        }

        return new Scene($width, $height, $theme->backgroundColor, [...$nodes, ...$relationLabelNodes], title: $diagram->title?->text);
    }

    /**
     * @return list<NodeInterface>
     */
    private function relationNodes(ClassRelation $relation, OrthogonalConnection $connection, RectIndex $labelAvoidIndex, Theme $theme, bool $labelsOnly): array
    {
        $start = $connection->startPoint();
        $end = $connection->endPoint();
        $su = $theme->spacingUnit;
        $style = new ShapeStyle(
            stroke: $theme->nodeStrokeColor,
            strokeWidth: $theme->strokeWidth,
            lineStyle: $relation->kind->isDashed() ? LineStyle::Dashed : LineStyle::Solid,
            strokeLineCap: StrokeLineCap::Round,
            strokeLineJoin: StrokeLineJoin::Round,
        );
        $nodes = [];

        if ($labelsOnly) {
            $labelStyle = new TextStyle($theme->fontFamily, 0.85 * $theme->fontSize, FontWeight::Normal, TextAnchor::Middle, $theme->textColor);
            $nodes = null === $relation->label
                ? []
                : $this->connectionLabels->nodes($relation->label->text, $connection, $labelAvoidIndex, $theme, $labelStyle);

            // Multiplicities sit beside each end, clear of the line and the marker.
            $first = $connection->firstSegment();
            $last = $connection->lastSegment();
            foreach ([
                [$relation->fromCardinality, $start, $first->end->x - $first->start->x, $first->end->y - $first->start->y, 1.6],
                [$relation->toCardinality, $end, $last->start->x - $last->end->x, $last->start->y - $last->end->y, 2.8],
            ] as [$text, $anchor, $dx, $dy, $offset]) {
                if (null === $text) {
                    continue;
                }
                $norm = max(1e-9, hypot($dx, $dy));
                $metrics = $this->measurer->measureLine($text, $labelStyle->fontSize);
                $cx = $anchor->x + $offset * $su * $dx / $norm - 1.3 * $su * $dy / $norm;
                $cy = $anchor->y + $offset * $su * $dy / $norm - 1.3 * $su * abs($dx) / $norm;
                $nodes[] = new TextNode($cx, $cy - $metrics->height / 2.0 + $metrics->ascent, $text, $labelStyle);
            }

            return $nodes;
        }

        if ($connection->isStraight()) {
            $nodes[] = new LineNode($start->x, $start->y, $end->x, $end->y, $style);
        } else {
            $nodes[] = new PathNode(PathData::connection($connection), $style);
        }

        $tx = $connection->tipTangent->x;
        $ty = $connection->tipTangent->y;
        $hollow = new ShapeStyle($theme->backgroundColor, $theme->nodeStrokeColor, $theme->strokeWidth, strokeLineJoin: StrokeLineJoin::Round);
        $marker = match ($relation->kind) {
            ClassRelationKind::Association => $this->arrowHeads->arrow($end->x, $end->y, $tx, $ty, 1.15 * $su, 0.45 * $su, $theme->nodeStrokeColor),
            ClassRelationKind::Dependency => $this->arrowHeads->open($end->x, $end->y, $tx, $ty, 1.15 * $su, 0.5 * $su, $theme->nodeStrokeColor, $theme->strokeWidth),
            ClassRelationKind::Inheritance, ClassRelationKind::Realization => new PathNode($this->arrowHeads->arrow($end->x, $end->y, $tx, $ty, 1.5 * $su, 0.75 * $su, $theme->nodeStrokeColor)->data, $hollow),
            ClassRelationKind::Composition => $this->diamond($end->x, $end->y, $tx, $ty, $su, ShapeStyle::filled($theme->nodeStrokeColor)),
            ClassRelationKind::Aggregation => $this->diamond($end->x, $end->y, $tx, $ty, $su, $hollow),
            ClassRelationKind::Link, ClassRelationKind::DashedLink => null,
        };
        if (null !== $marker) {
            $nodes[] = $marker;
        }

        return $nodes;
    }

    /**
     * Diamond with one tip on the class edge, lying along the incoming line.
     */
    private function diamond(float $tipX, float $tipY, float $dx, float $dy, float $su, ShapeStyle $style): PathNode
    {
        $norm = max(1e-9, hypot($dx, $dy));
        $ux = $dx / $norm;
        $uy = $dy / $norm;
        $half = 0.55 * $su;
        $length = 2.0 * $su;
        $midX = $tipX - $ux * $length / 2.0;
        $midY = $tipY - $uy * $length / 2.0;

        return new PathNode(\sprintf(
            'M %s %s L %s %s L %s %s L %s %s Z',
            PathData::number($tipX), PathData::number($tipY),
            PathData::number($midX - $uy * $half), PathData::number($midY + $ux * $half),
            PathData::number($tipX - $ux * $length), PathData::number($tipY - $uy * $length),
            PathData::number($midX + $uy * $half), PathData::number($midY - $ux * $half),
        ), $style);
    }

    private function textLayout(string $id, string $text, float $width, float $fontSize, FontWeight $weight, float $lineHeight, LayoutContext $context, float $x = 0.0, float $y = 0.0): TextLayout
    {
        return TextBlock::of($id, $text, $fontSize)
            ->weight($weight)
            ->lineHeight($lineHeight)
            ->breakWords()
            ->align(Alignment::Center, Alignment::Start)
            ->layout($context, new Rect($x, $y, $width, 1_000_000.0));
    }
}
