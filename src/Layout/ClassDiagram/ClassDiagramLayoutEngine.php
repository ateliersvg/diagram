<?php

declare(strict_types=1);

namespace Atelier\Diagram\Layout\ClassDiagram;

use Atelier\Diagram\ClassDiagram\ClassBox;
use Atelier\Diagram\ClassDiagram\ClassDiagram;
use Atelier\Diagram\ClassDiagram\ClassRelation;
use Atelier\Diagram\ClassDiagram\ClassRelationKind;
use Atelier\Diagram\Layout\Graph\Graph;
use Atelier\Diagram\Layout\Graph\GraphLayout;
use Atelier\Diagram\Layout\Support\ArrowHeadFactory;
use Atelier\Diagram\Layout\Support\ConnectionLabelArtist;
use Atelier\Diagram\Layout\Support\ElementStyle;
use Atelier\Diagram\Layout\Support\LabelSpace;
use Atelier\Diagram\Layout\Support\LayeredGraph;
use Atelier\Diagram\Layout\Support\PathData;
use Atelier\Diagram\Layout\Support\ThemeTextMeasurer;
use Atelier\Diagram\Layout\Support\TitleArtist;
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
use Atelier\Layout\Connection\ConnectionLabelPlacement;
use Atelier\Layout\Connection\OrthogonalConnection;
use Atelier\Layout\Element\TextBlock;
use Atelier\Layout\Geometry\Rect;
use Atelier\Layout\Geometry\Size;
use Atelier\Layout\LayoutContext;
use Atelier\Layout\Text\FontWeight;
use Atelier\Layout\Text\TextLayout;
use Atelier\Layout\Text\TextMeasurerInterface;

final class ClassDiagramLayoutEngine
{
    private readonly GraphLayout $graphs;

    private readonly ArrowHeadFactory $arrowHeads;

    private readonly ConnectionLabelArtist $connectionLabels;

    private readonly TitleArtist $titles;

    public function __construct(
        private readonly TextMeasurerInterface $measurer = new ThemeTextMeasurer(),
    ) {
        $this->graphs = new GraphLayout();
        $this->arrowHeads = new ArrowHeadFactory();
        $this->titles = new TitleArtist($this->measurer);
        $this->connectionLabels = new ConnectionLabelArtist($this->measurer);
    }

    public function layout(ClassDiagram $diagram, Theme $theme): Scene
    {
        $su = $theme->spacingUnit;
        $margin = 4.0 * $su;
        $hasRelationLabels = [] !== array_filter($diagram->relations, static fn (ClassRelation $relation): bool => null !== $relation->label);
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

        // A parent sits above its children and a whole above its parts; any
        // other relation ranks its source above its target, as in Mermaid.
        $ids = array_map(static fn (ClassBox $class): string => $class->id, $diagram->classes);
        $index = array_flip($ids);
        $ranking = [];
        $edges = [];
        $labelStyle = new TextStyle($theme->fontFamily, 0.85 * $theme->fontSize, FontWeight::Normal, TextAnchor::Middle, $theme->textColor);
        $labelRoom = [];
        foreach ($diagram->relations as $position => $relation) {
            $edges[] = [$relation->from, $relation->to];
            if ($relation->from !== $relation->to) {
                $ranking[] = $relation->kind->isHierarchical() ? [$index[$relation->to], $index[$relation->from]] : [$index[$relation->from], $index[$relation->to]];
            }
            if (null !== $relation->label) {
                $labelRoom[$position] = $this->connectionLabels->room($relation->label->text, $theme, $labelStyle);
            }
        }
        $layers = array_map(static fn (array $layer): array => array_map(static fn (int $vertex): string => $ids[$vertex], $layer), array_values(LayeredGraph::of(\count($ids), $ranking)->layers));

        $placed = $this->graphs->arrange(
            new Graph(array_map(static fn (array $size): Size => new Size($size['w'], $size['h']), $sizes), $edges, labels: $labelRoom, layers: $layers, nodeGap: ($hasRelationLabels ? 6.0 : 5.0) * $su, rankGap: 8.0 * $su, portPitch: 3.0),
            $su,
            $margin,
            $margin + $this->titles->blockHeight($diagram->title, $theme),
            360.0,
            220.0,
        );
        $frames = $placed->frames;
        $width = $placed->width;
        $height = $placed->height;

        // Labels keep clear of the boxes, the other relations, the
        // multiplicities and the labels placed before them.
        $space = LabelSpace::of($frames, 8.0 * $su)->within(new Rect(0.0, 0.0, $placed->width, $placed->height));
        /** @var list<NodeInterface> $nodes */
        $nodes = [];
        /** @var list<NodeInterface> $relationLabelNodes */
        $relationLabelNodes = [];
        foreach ($diagram->relations as $position => $relation) {
            $space->addPath($placed->connections[$position]->points, $position);
            $nodes = [...$nodes, ...$this->relationNodes($relation, $placed->connections[$position], $theme)];
            foreach ($this->multiplicities($relation, $placed->connections[$position], $frames, $theme, $labelStyle) as $multiplicity) {
                $relationLabelNodes[] = $multiplicity;
                $metrics = $this->measurer->measureLine($multiplicity->text, $labelStyle->fontSize);
                $space->add(new Rect($multiplicity->x - $metrics->width / 2.0, $multiplicity->y - $metrics->ascent, $metrics->width, $metrics->height));
            }
        }
        foreach ($diagram->relations as $position => $relation) {
            if (null !== $relation->label) {
                $label = $this->connectionLabels->place($relation->label->text, $placed->connections[$position], $space, $theme, $labelStyle, $relation->from === $relation->to ? ConnectionLabelPlacement::Below : ConnectionLabelPlacement::Centered, $position);
                $space->add($label['frame']);
                $relationLabelNodes = [...$relationLabelNodes, ...$label['nodes']];
            }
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
            $ownTitle = ElementStyle::text($styled, $titleStyle, $theme);
            $ownMember = ElementStyle::text($styled, $memberStyle, $theme);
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
     * Multiplicities beside each end, clear of the line and the marker, on
     * the side of the line away from the middle of the box: two relations
     * meeting one side keep theirs apart.
     *
     * @param array<string, Rect> $frames
     *
     * @return list<TextNode>
     */
    private function multiplicities(ClassRelation $relation, OrthogonalConnection $connection, array $frames, Theme $theme, TextStyle $labelStyle): array
    {
        $su = $theme->spacingUnit;
        $nodes = [];
        $first = $connection->firstSegment();
        $last = $connection->lastSegment();
        foreach ([
            [$relation->fromCardinality, $connection->startPoint(), $first->end->x - $first->start->x, $first->end->y - $first->start->y, 1.6, $frames[$relation->from]],
            [$relation->toCardinality, $connection->endPoint(), $last->start->x - $last->end->x, $last->start->y - $last->end->y, 2.8, $frames[$relation->to]],
        ] as [$text, $anchor, $dx, $dy, $offset, $box]) {
            if (null === $text) {
                continue;
            }
            $norm = max(1e-9, hypot($dx, $dy));
            $metrics = $this->measurer->measureLine($text, $labelStyle->fontSize);
            // Across the line: left of a port left of the middle, right otherwise.
            $away = 0.0 === $dx
                ? ($anchor->x < $box->x + $box->width / 2.0 - 0.5 ? -1.0 : 1.0)
                : ($anchor->y < $box->y + $box->height / 2.0 - 0.5 ? -1.0 : 1.0);
            $cx = $anchor->x + $offset * $su * $dx / $norm + $away * (1.3 * $su + (0.0 === $dx ? $metrics->width / 2.0 : 0.0)) * abs($dy) / $norm;
            $cy = $anchor->y + $offset * $su * $dy / $norm + $away * (1.3 * $su + $metrics->height / 2.0) * abs($dx) / $norm;
            $nodes[] = new TextNode($cx, $cy - $metrics->height / 2.0 + $metrics->ascent, $text, $labelStyle);
        }

        return $nodes;
    }

    /**
     * The relation's line and the marker at its end.
     *
     * @return list<NodeInterface>
     */
    private function relationNodes(ClassRelation $relation, OrthogonalConnection $connection, Theme $theme): array
    {
        $start = $connection->startPoint();
        $end = $connection->endPoint();
        $su = $theme->spacingUnit;
        $style = new ShapeStyle(
            stroke: $theme->edgeColor,
            strokeWidth: $theme->strokeWidth,
            lineStyle: $relation->kind->isDashed() ? LineStyle::Dashed : LineStyle::Solid,
            strokeLineCap: StrokeLineCap::Round,
            strokeLineJoin: StrokeLineJoin::Round,
        );
        $nodes = [];

        $nodes[] = new PathNode(PathData::connection($connection), $style);

        $tx = $connection->tipTangent->x;
        $ty = $connection->tipTangent->y;
        $hollow = new ShapeStyle($theme->backgroundColor, $theme->edgeColor, $theme->strokeWidth, strokeLineJoin: StrokeLineJoin::Round);
        $marker = match ($relation->kind) {
            ClassRelationKind::Association => $this->arrowHeads->arrow($end->x, $end->y, $tx, $ty, 1.15 * $su, 0.45 * $su, $theme->edgeColor),
            ClassRelationKind::Dependency => $this->arrowHeads->open($end->x, $end->y, $tx, $ty, 1.15 * $su, 0.5 * $su, $theme->edgeColor, $theme->strokeWidth),
            ClassRelationKind::Inheritance, ClassRelationKind::Realization => new PathNode($this->arrowHeads->arrow($end->x, $end->y, $tx, $ty, 1.5 * $su, 0.75 * $su, $theme->edgeColor)->data, $hollow),
            ClassRelationKind::Composition => $this->diamond($end->x, $end->y, $tx, $ty, $su, ShapeStyle::filled($theme->edgeColor)),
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
