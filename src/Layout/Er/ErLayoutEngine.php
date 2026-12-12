<?php

declare(strict_types=1);

namespace Atelier\Diagram\Layout\Er;

use Atelier\Diagram\Er\ErDiagram;
use Atelier\Diagram\Er\ErRelationship;
use Atelier\Diagram\Layout\Graph\Graph;
use Atelier\Diagram\Layout\Graph\GraphLayout;
use Atelier\Diagram\Layout\Support\ConnectionLabelArtist;
use Atelier\Diagram\Layout\Support\ElementStyle;
use Atelier\Diagram\Layout\Support\LabelSpace;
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
use Atelier\Diagram\Scene\Style\TextAnchor;
use Atelier\Diagram\Scene\Style\TextStyle;
use Atelier\Diagram\Scene\TextNode;
use Atelier\Diagram\Theme\Theme;
use Atelier\Layout\Connection\ConnectionLabelPlacement;
use Atelier\Layout\Connection\OrthogonalConnection;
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
        $columnGap = 2.5 * $su;

        $sizes = [];
        foreach ($diagram->entities as $entity) {
            $styled = $diagram->styles->forElement($entity->id);
            $width = max(15.0 * $su, $this->measurer->measureLine($entity->id, $theme->fontSize, ElementStyle::weight($styled, FontWeight::Bold))->width + 2.0 * $paddingX);
            foreach ($entity->attributes as $attribute) {
                // Name sits left, type right; reserve a real gap between them
                // so long names like "trackingNumber" never collide the type.
                $nameWidth = $this->measurer->measureLine($attribute->name, 0.9 * $theme->fontSize, ElementStyle::weight($styled))->width;
                if ([] !== $attribute->keys) {
                    $nameWidth += 0.75 * $su + $this->measurer->measureLine(implode(',', $attribute->keys), 0.72 * $theme->fontSize, FontWeight::Bold)->width;
                }
                $typeWidth = $this->measurer->measureLine($attribute->type, 0.82 * $theme->fontSize)->width;
                // Browser font metrics are wider than the deliberately cheap
                // character-width estimator. Keep a small safety factor so
                // the right-aligned type cannot run back into the name.
                $width = max($width, 1.4 * ($nameWidth + $typeWidth) + $columnGap + 2.0 * $paddingX);
            }
            $sizes[$entity->id] = [
                'w' => $width,
                'h' => $headerHeight + max(1, \count($entity->attributes)) * $rowHeight,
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
            new Graph(array_map(static fn (array $size): Size => new Size($size['w'], $size['h']), $sizes), $edges, labels: $labelRoom, nodeGap: ($hasRelationshipLabels ? 6.0 : 5.0) * $su, rankGap: 8.0 * $su, portPitch: 3.5),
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
        foreach ($connections as $position => $connection) {
            $labelSpace->addPath($connection->points, $position);
        }
        /** @var list<NodeInterface> $relationshipLabelNodes */
        $relationshipLabelNodes = [];
        $relationshipIndex = 0;

        foreach ($diagram->relationships as $position => $relationship) {
            $connection = $connections[$position];
            $nodes = [...$nodes, ...$this->relationshipNodes($relationship, $connection, $labelSpace, $theme, false)];
            $labels = $this->relationshipNodes($relationship, $connection, $labelSpace, $theme, true, $relationshipIndex);
            $relationshipLabelNodes = [...$relationshipLabelNodes, ...$labels];
            foreach ($labels as $labelNode) {
                if ($labelNode instanceof RectNode) {
                    $labelSpace->add(new Rect($labelNode->x, $labelNode->y, $labelNode->width, $labelNode->height));
                }
            }
            ++$relationshipIndex;
        }

        $boxStyle = new ShapeStyle($theme->nodeFillColor, $theme->nodeStrokeColor, $theme->strokeWidth);
        $headerStyle = ShapeStyle::filled($theme->accentColors[0]);
        $separatorStyle = ShapeStyle::stroked($theme->nodeStrokeColor, $theme->strokeWidth);
        $titleStyle = new TextStyle($theme->fontFamily, $theme->fontSize, FontWeight::Bold, TextAnchor::Middle, $theme->inkOn($theme->accentColors[0]));
        $attributeStyle = new TextStyle($theme->fontFamily, 0.9 * $theme->fontSize, FontWeight::Normal, TextAnchor::Start, $theme->textColor);
        $typeStyle = new TextStyle($theme->fontFamily, 0.82 * $theme->fontSize, FontWeight::Normal, TextAnchor::End, $theme->mutedTextColor);

        foreach ($diagram->entities as $entity) {
            $frame = $frames[$entity->id];
            // The theme, then the entity's classes and style on top. A fill
            // fills the header too, which then takes the text colour.
            $styled = $diagram->styles->forElement($entity->id);
            $fill = $styled?->fill();
            $ownTitle = ElementStyle::text($styled, $titleStyle, $theme);
            $ownAttribute = ElementStyle::text($styled, $attributeStyle, $theme);
            $ownType = ElementStyle::text($styled, $typeStyle, $theme);
            $ownKeys = ElementStyle::text($styled, new TextStyle($theme->fontFamily, 0.72 * $theme->fontSize, FontWeight::Bold, TextAnchor::Start, $theme->mutedTextColor), $theme);
            $nodes[] = new RectNode($frame->x, $frame->y, $frame->width, $frame->height, ElementStyle::shape($styled, $boxStyle), 5.0);
            $nodes[] = new RectNode($frame->x, $frame->y, $frame->width, $headerHeight, null === $fill ? $headerStyle : ShapeStyle::filled($fill), 5.0);
            $nodes[] = new LineNode($frame->x, $frame->y + $headerHeight, $frame->right(), $frame->y + $headerHeight, ElementStyle::shape($styled, $separatorStyle));

            $titleMetrics = $this->measurer->measureLine($entity->id, $theme->fontSize, $ownTitle->fontWeight);
            $nodes[] = new TextNode($frame->x + $frame->width / 2.0, $frame->y + ($headerHeight - $titleMetrics->height) / 2.0 + $titleMetrics->ascent, $entity->id, $ownTitle);

            foreach ($entity->attributes as $index => $attribute) {
                $rowTop = $frame->y + $headerHeight + $index * $rowHeight;
                $metrics = $this->measurer->measureLine($attribute->name, $attributeStyle->fontSize, $ownAttribute->fontWeight);
                $typeMetrics = $this->measurer->measureLine($attribute->type, $typeStyle->fontSize);
                $baseline = $rowTop + ($rowHeight - $metrics->height) / 2.0 + $metrics->ascent;
                $nodes[] = new TextNode($frame->x + $paddingX, $baseline, $attribute->name, $ownAttribute);
                if ([] !== $attribute->keys) {
                    // Browser fonts run wider than the estimate, hence the same safety factor as the row width.
                    $nodes[] = new TextNode($frame->x + $paddingX + 1.25 * $metrics->width + 0.75 * $su, $baseline, implode(',', $attribute->keys), $ownKeys);
                }
                $nodes[] = new TextNode($frame->right() - $paddingX, $baseline - ($typeMetrics->ascent - $metrics->ascent), $attribute->type, $ownType);
            }
        }

        if (null !== $diagram->title) {
            $nodes[] = $this->titles->node($diagram->title, $theme, $width / 2.0, $margin);
        }

        return new Scene($width, $height, $theme->backgroundColor, [...$nodes, ...$relationshipLabelNodes], title: $diagram->title?->text);
    }

    /**
     * @return list<NodeInterface>
     */
    private function relationshipNodes(ErRelationship $relationship, OrthogonalConnection $connection, LabelSpace $labelSpace, Theme $theme, bool $labelsOnly, int $relationshipIndex = 0): array
    {
        $start = $connection->startPoint();
        $end = $connection->endPoint();
        $style = $relationship->identifying
            ? ShapeStyle::stroked($theme->edgeColor, $theme->strokeWidth)
            : new ShapeStyle(stroke: $theme->edgeColor, strokeWidth: $theme->strokeWidth, lineStyle: LineStyle::Dashed);
        $nodes = [];

        if ($labelsOnly) {
            $cardinalityStyle = new TextStyle($theme->fontFamily, 0.85 * $theme->fontSize, FontWeight::Bold, TextAnchor::Middle, $theme->edgeColor);
            $fromCardinality = $this->cardinalityPosition($connection, true, $theme);
            $toCardinality = $this->cardinalityPosition($connection, false, $theme);
            $nodes = [
                ...$nodes,
                ...$this->cardinalityNodes($relationship->fromCardinality->left(), $fromCardinality['x'], $fromCardinality['baseline'], $theme, $cardinalityStyle),
                ...$this->cardinalityNodes($relationship->toCardinality->right(), $toCardinality['x'], $toCardinality['baseline'], $theme, $cardinalityStyle),
            ];

            if (null !== $relationship->label) {
                $labelStyle = new TextStyle($theme->fontFamily, 0.85 * $theme->fontSize, FontWeight::Normal, TextAnchor::Middle, $theme->textColor);
                $nodes = [
                    ...$nodes,
                    ...$this->connectionLabels->place($relationship->label->text, $connection, $labelSpace, $theme, $labelStyle, $relationship->from === $relationship->to ? ConnectionLabelPlacement::Below : ConnectionLabelPlacement::Centered, $relationshipIndex)['nodes'],
                ];
            }

            return $nodes;
        }

        if ($connection->isStraight()) {
            $nodes[] = new LineNode($start->x, $start->y, $end->x, $end->y, $style);
        } else {
            $nodes[] = new PathNode(PathData::connection($connection), $style);
        }

        return $nodes;
    }

    /**
     * @return list<NodeInterface>
     */
    private function cardinalityNodes(string $text, float $x, float $baseline, Theme $theme, TextStyle $style): array
    {
        $su = $theme->spacingUnit;
        $metrics = $this->measurer->measureLine($text, $style->fontSize, $style->fontWeight);

        return [
            new RectNode(
                $x - $metrics->width / 2.0 - 0.45 * $su,
                $baseline - $metrics->ascent - 0.2 * $su,
                $metrics->width + 0.9 * $su,
                $metrics->height + 0.4 * $su,
                new ShapeStyle(fill: $theme->backgroundColor, opacity: 0.96),
                0.3 * $su,
            ),
            new TextNode($x, $baseline, $text, $style),
        ];
    }

    /**
     * @return array{x: float, baseline: float}
     */
    private function cardinalityPosition(OrthogonalConnection $connection, bool $start, Theme $theme): array
    {
        $point = $start ? $connection->startPoint() : $connection->endPoint();
        $next = $start ? $connection->points[1] : $connection->points[\count($connection->points) - 2];
        $dx = $start ? $next->x - $point->x : $point->x - $next->x;
        $dy = $start ? $next->y - $point->y : $point->y - $next->y;

        if (abs($dy) > abs($dx)) {
            $direction = $dy >= 0.0 ? 1.0 : -1.0;

            return [
                'x' => $point->x + 1.7 * $theme->spacingUnit,
                'baseline' => $point->y + ($start ? $direction * 1.8 : -$direction * 0.8) * $theme->spacingUnit,
            ];
        }

        $direction = $dx >= 0.0 ? 1.0 : -1.0;

        return [
            'x' => $point->x + ($start ? $direction * 2.4 : -$direction * 2.4) * $theme->spacingUnit,
            'baseline' => $point->y - 0.65 * $theme->spacingUnit,
        ];
    }
}
