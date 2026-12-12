<?php

declare(strict_types=1);

namespace Atelier\Diagram\Layout\Er;

use Atelier\Diagram\Er\ErCardinality;
use Atelier\Diagram\Er\ErDiagram;
use Atelier\Diagram\Er\ErRelationship;
use Atelier\Diagram\Layout\Graph\Graph;
use Atelier\Diagram\Layout\Graph\GraphLayout;
use Atelier\Diagram\Layout\Graph\GraphRouter;
use Atelier\Diagram\Layout\Support\ConnectionLabelArtist;
use Atelier\Diagram\Layout\Support\ElementStyle;
use Atelier\Diagram\Layout\Support\LabelSpace;
use Atelier\Diagram\Layout\Support\PathData;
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
use Atelier\Diagram\Scene\Style\StrokeLineJoin;
use Atelier\Diagram\Scene\Style\TextAnchor;
use Atelier\Diagram\Scene\Style\TextStyle;
use Atelier\Diagram\Scene\TextNode;
use Atelier\Diagram\Theme\Theme;
use Atelier\Layout\Connection\ConnectionLabelPlacement;
use Atelier\Layout\Connection\OrthogonalConnection;
use Atelier\Layout\Geometry\Point;
use Atelier\Layout\Geometry\Rect;
use Atelier\Layout\Geometry\Size;
use Atelier\Layout\Text\FontWeight;
use Atelier\Layout\Text\TextMeasurerInterface;

final class ErLayoutEngine
{
    private readonly GraphLayout $graphs;

    private readonly ConnectionLabelArtist $connectionLabels;

    private readonly TitleArtist $titles;

    public function __construct(
        private readonly TextMeasurerInterface $measurer = new ThemeTextMeasurer(),
    ) {
        $this->graphs = new GraphLayout();
        $this->connectionLabels = new ConnectionLabelArtist($this->measurer);
        $this->titles = new TitleArtist($this->measurer);
    }

    public function layout(ErDiagram $diagram, Theme $theme): Scene
    {
        $su = $theme->spacingUnit;
        $margin = 4.0 * $su;
        $hasRelationshipLabels = [] !== array_filter($diagram->relationships, static fn (ErRelationship $relationship): bool => null !== $relationship->label);
        $headerHeight = 3.25 * $su;
        $rowHeight = 2.7 * $su;
        $paddingX = 1.5 * $su;
        $columnGap = 1.5 * $su;

        // As in Mermaid, the attributes are a table: type, name, keys and
        // comment, each column as wide as its widest cell. An entity with
        // no attribute is its header alone.
        $sizes = [];
        $columns = [];
        // The ends of an entity's self-relationships spread along its side,
        // a marker's width and a little apart: a short entity grows to
        // hold them.
        $loops = [];
        foreach ($diagram->relationships as $relationship) {
            if ($relationship->from === $relationship->to) {
                $loops[$relationship->from] = ($loops[$relationship->from] ?? 0) + 1;
            }
        }
        foreach ($diagram->entities as $entity) {
            $styled = $diagram->styles->forElement($entity->id);
            $cells = [[], [], [], []];
            foreach ($entity->attributes as $attribute) {
                $cells[0][] = $this->measurer->measureLine($attribute->type, 0.82 * $theme->fontSize, ElementStyle::weight($styled))->width;
                $cells[1][] = $this->measurer->measureLine($attribute->name, 0.9 * $theme->fontSize, ElementStyle::weight($styled))->width;
                $cells[2][] = [] === $attribute->keys ? 0.0 : $this->measurer->measureLine(implode(',', $attribute->keys), 0.72 * $theme->fontSize, FontWeight::Bold)->width;
                $cells[3][] = null === $attribute->comment ? 0.0 : $this->measurer->measureLine($attribute->comment, 0.78 * $theme->fontSize, ElementStyle::weight($styled))->width;
            }
            // Browser fonts run a little wider than the estimate.
            $columns[$entity->id] = array_map(static fn (array $widths): float => 1.1 * max([0.0, ...$widths]), $cells);
            $table = array_sum(array_map(static fn (float $column): float => $column > 0.0 ? $column + $columnGap : 0.0, $columns[$entity->id])) - $columnGap;
            $sizes[$entity->id] = [
                'w' => max(15.0 * $su, $this->measurer->measureLine($entity->id, $theme->fontSize, ElementStyle::weight($styled, FontWeight::Bold))->width + 2.0 * $paddingX, $table + 2.0 * $paddingX),
                'h' => max($headerHeight + \count($entity->attributes) * $rowHeight, isset($loops[$entity->id]) ? 22.0 * $su / 8.0 * (2 * $loops[$entity->id] - 1) / GraphRouter::LOOP_SPAN : 0.0),
            ];
        }

        // Ranked from each relationship's first entity to its second, as in
        // Mermaid; the cardinalities take room at each end.
        $edges = [];
        $labelRoom = [];
        $labelStyle = new TextStyle($theme->fontFamily, 0.85 * $theme->fontSize, FontWeight::Normal, TextAnchor::Middle, $theme->textColor);
        foreach ($diagram->relationships as $position => $relationship) {
            $edges[] = [$relationship->from, $relationship->to];
            if (null !== $relationship->label) {
                $labelRoom[$position] = $this->connectionLabels->room($relationship->label->text, $theme, $labelStyle);
            }
        }
        $titleHeight = $this->titles->blockHeight($diagram->title, $theme);
        $placed = $this->graphs->arrange(
            new Graph(array_map(static fn (array $size): Size => new Size($size['w'], $size['h']), $sizes), $edges, labels: $labelRoom, nodeGap: ($hasRelationshipLabels ? 6.0 : 5.0) * $su, rankGap: 10.0 * $su, portPitch: 4.5, stub: 40.0 * $su / 8.0),
            $su,
            $margin,
            $margin + $titleHeight,
            420.0,
            240.0,
        );
        $frames = $placed->frames;
        $width = $placed->width;
        $height = $placed->height;
        $connections = $placed->connections;

        /** @var list<NodeInterface> $nodes */
        $nodes = [];
        $labelSpace = LabelSpace::of($frames, 8.0 * $su)->within(new Rect(0.0, 0.0, $placed->width, $placed->height));
        // Labels keep off the lines and the markers at their ends.
        $reach = 36.0 * $su / 8.0;
        foreach ($connections as $position => $connection) {
            $labelSpace->addPath($connection->points, $position);
            foreach ([[$connection->startPoint(), $connection->points[1]], [$connection->endPoint(), $connection->points[\count($connection->points) - 2]]] as [$end, $next]) {
                $length = max(1e-9, hypot($next->x - $end->x, $next->y - $end->y));
                $far = new Point($end->x + $reach * ($next->x - $end->x) / $length, $end->y + $reach * ($next->y - $end->y) / $length);
                $labelSpace->add(new Rect(min($end->x, $far->x) - 1.25 * $su, min($end->y, $far->y) - 1.25 * $su, abs($far->x - $end->x) + 2.5 * $su, abs($far->y - $end->y) + 2.5 * $su));
            }
        }
        /** @var list<NodeInterface> $relationshipLabelNodes */
        $relationshipLabelNodes = [];

        foreach ($diagram->relationships as $position => $relationship) {
            $halo = null;
            if (null !== $relationship->label) {
                $label = $this->connectionLabels->place($relationship->label->text, $connections[$position], $labelSpace, $theme, $labelStyle, $relationship->from === $relationship->to ? ConnectionLabelPlacement::Below : ConnectionLabelPlacement::Centered, $position, offBends: !$relationship->identifying);
                $labelSpace->add($label['frame']);
                $relationshipLabelNodes = [...$relationshipLabelNodes, ...$label['nodes']];
                $halo = $label['frame'];
            }
            // A dashed line cut at its label keeps its bend in sight, past the markers.
            $connection = null === $halo || $relationship->identifying ? $connections[$position] : PathData::jogBeside($connections[$position], $halo, $reach, 2.0 * $su);
            $nodes = [...$nodes, ...$this->relationshipNodes($relationship, $connection, $theme, $halo)];
        }

        $boxStyle = ShapeStyle::stroked($theme->nodeStrokeColor, $theme->strokeWidth);
        $headerStyle = ShapeStyle::filled($theme->accentColors[0]);
        $separatorStyle = ShapeStyle::stroked($theme->nodeStrokeColor, $theme->strokeWidth);
        $titleStyle = new TextStyle($theme->fontFamily, $theme->fontSize, FontWeight::Bold, TextAnchor::Middle, $theme->inkOn($theme->accentColors[0]));
        $attributeStyle = new TextStyle($theme->fontFamily, 0.9 * $theme->fontSize, FontWeight::Normal, TextAnchor::Start, $theme->textColor);
        $typeStyle = new TextStyle($theme->fontFamily, 0.82 * $theme->fontSize, FontWeight::Normal, TextAnchor::Start, $theme->mutedTextColor);
        $commentStyle = new TextStyle($theme->fontFamily, 0.78 * $theme->fontSize, FontWeight::Normal, TextAnchor::Start, $theme->mutedTextColor);

        foreach ($diagram->entities as $entity) {
            $frame = $frames[$entity->id];
            // The theme, then the entity's classes and style on top. As in
            // Mermaid, under the header the rows alternate, odd ones on the
            // background and even ones on the node fill; a style fill fills
            // the whole box, and its text takes the fill's ink.
            $styled = $diagram->styles->forElement($entity->id);
            $fill = $styled?->fill();
            $ownTitle = ElementStyle::text($styled, $titleStyle, $theme);
            $ownAttribute = ElementStyle::text($styled, $attributeStyle, $theme);
            $ownType = ElementStyle::text($styled, $typeStyle, $theme);
            $ownKeys = ElementStyle::text($styled, new TextStyle($theme->fontFamily, 0.72 * $theme->fontSize, FontWeight::Bold, TextAnchor::Start, $theme->mutedTextColor), $theme);
            $ownComment = ElementStyle::text($styled, $commentStyle, $theme);
            $nodes[] = new RectNode($frame->x, $frame->y, $frame->width, $frame->height, ShapeStyle::filled($fill ?? $theme->backgroundColor), 5.0);
            // An entity with no attribute is all header.
            $header = [] === $entity->attributes ? $frame->height : $headerHeight;
            $nodes[] = new RectNode($frame->x, $frame->y, $frame->width, $header, null === $fill ? $headerStyle : ShapeStyle::filled($fill), 5.0);
            foreach ($entity->attributes as $index => $attribute) {
                if (null === $fill && 1 === $index % 2) {
                    $nodes[] = new RectNode($frame->x, $frame->y + $headerHeight + $index * $rowHeight, $frame->width, $rowHeight, ShapeStyle::filled($theme->nodeFillColor));
                }
            }
            $outline = ElementStyle::shape($styled, $boxStyle);
            $nodes[] = new RectNode($frame->x, $frame->y, $frame->width, $frame->height, new ShapeStyle(null, $outline->stroke, $outline->strokeWidth, $outline->lineStyle), 5.0);
            if ([] !== $entity->attributes) {
                $nodes[] = new LineNode($frame->x, $frame->y + $headerHeight, $frame->right(), $frame->y + $headerHeight, ElementStyle::shape($styled, $separatorStyle));
            }

            $titleMetrics = $this->measurer->measureLine($entity->id, $theme->fontSize, $ownTitle->fontWeight);
            $nodes[] = new TextNode($frame->x + $frame->width / 2.0, $frame->y + ($header - $titleMetrics->height) / 2.0 + $titleMetrics->ascent, $entity->id, $ownTitle);

            // Each column starts where the one before it ends.
            $starts = [];
            $x = $frame->x + $paddingX;
            foreach ($columns[$entity->id] as $column => $columnWidth) {
                $starts[$column] = $x;
                $x += $columnWidth > 0.0 ? $columnWidth + $columnGap : 0.0;
            }
            foreach ($entity->attributes as $index => $attribute) {
                $rowTop = $frame->y + $headerHeight + $index * $rowHeight;
                $metrics = $this->measurer->measureLine($attribute->name, $attributeStyle->fontSize, $ownAttribute->fontWeight);
                $baseline = $rowTop + ($rowHeight - $metrics->height) / 2.0 + $metrics->ascent;
                $nodes[] = new TextNode($starts[0], $baseline, $attribute->type, $ownType);
                $nodes[] = new TextNode($starts[1], $baseline, $attribute->name, $ownAttribute);
                if ([] !== $attribute->keys) {
                    $nodes[] = new TextNode($starts[2], $baseline, implode(',', $attribute->keys), $ownKeys);
                }
                if (null !== $attribute->comment) {
                    $nodes[] = new TextNode($starts[3], $baseline, $attribute->comment, $ownComment);
                }
            }
        }

        if (null !== $diagram->title) {
            $nodes[] = $this->titles->node($diagram->title, $theme, $width / 2.0, $margin);
        }

        return new Scene($width, $height, $theme->backgroundColor, [...$nodes, ...$relationshipLabelNodes], title: $diagram->title?->text);
    }

    /**
     * The line, then the crow's-foot marker of each end, as Mermaid draws
     * them.
     *
     * @return list<NodeInterface>
     */
    private function relationshipNodes(ErRelationship $relationship, OrthogonalConnection $connection, Theme $theme, ?Rect $halo): array
    {
        $style = new ShapeStyle(
            stroke: $theme->edgeColor,
            strokeWidth: $theme->strokeWidth,
            lineStyle: $relationship->identifying ? LineStyle::Solid : LineStyle::Dashed,
            strokeLineJoin: StrokeLineJoin::Round,
        );
        $first = $connection->firstSegment();
        $last = $connection->lastSegment();

        // A dashed line stops at its label, so no cut dash shows beside it.
        return [
            ...array_map(static fn (string $path): PathNode => new PathNode($path, $style), PathData::around($connection, $relationship->identifying ? null : $halo, $style->lineStyle->dashes($style->strokeWidth))),
            ...self::marker($relationship->fromCardinality, $connection->startPoint(), $first->end->x - $first->start->x, $first->end->y - $first->start->y, $theme),
            ...self::marker($relationship->toCardinality, $connection->endPoint(), $last->start->x - $last->end->x, $last->start->y - $last->end->y, $theme),
        ];
    }

    /**
     * A cardinality at the end of a line, measured from the entity border
     * along the line, Mermaid's 18 px marker scaled to the spacing unit:
     * a bar for one, a circle for zero, a crow's foot for many, with the
     * least and most of the range in that order out from the entity. The
     * crow's foot is Mermaid's curved lens, `M0,18 Q18,0 36,18 Q18,36 0,18`
     * with its middle on the border.
     *
     * @return list<NodeInterface>
     */
    private static function marker(ErCardinality $cardinality, Point $end, float $dx, float $dy, Theme $theme): array
    {
        $px = $theme->spacingUnit / 8.0;
        $length = max(1e-9, hypot($dx, $dy));
        [$ux, $uy] = [$dx / $length, $dy / $length];
        $at = static fn (float $along, float $across): string => PathData::number($end->x + $along * $px * $ux - $across * $px * $uy).' '.PathData::number($end->y + $along * $px * $uy + $across * $px * $ux);
        $bar = static fn (float $along): string => 'M '.$at($along, -9.0).' L '.$at($along, 9.0);
        // Mermaid's lens, centred on the border: the half outside it, two
        // curves from 9 px either side of the line to the line 18 px out.
        $foot = 'M '.$at(0.0, -9.0).' Q '.$at(9.0, -9.0).' '.$at(18.0, 0.0).' Q '.$at(9.0, 9.0).' '.$at(0.0, 9.0);
        [$strokes, $circle] = match ($cardinality) {
            ErCardinality::ExactlyOne => [$bar(9.0).' '.$bar(15.0), null],
            ErCardinality::ZeroOrOne => [$bar(9.0), 21.0],
            ErCardinality::OneOrMore => [$foot.' '.$bar(24.0), null],
            ErCardinality::ZeroOrMore => [$foot, 30.0],
        };
        $nodes = [new PathNode($strokes, new ShapeStyle(stroke: $theme->edgeColor, strokeWidth: $theme->strokeWidth, strokeLineJoin: StrokeLineJoin::Round))];
        if (null !== $circle) {
            $nodes[] = new CircleNode($end->x + $circle * $px * $ux, $end->y + $circle * $px * $uy, 6.0 * $px, new ShapeStyle($theme->backgroundColor, $theme->edgeColor, $theme->strokeWidth));
        }

        return $nodes;
    }
}
