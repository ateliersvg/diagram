<?php

declare(strict_types=1);

namespace Atelier\Diagram\Layout\Requirement;

use Atelier\Diagram\Layout\Graph\Graph;
use Atelier\Diagram\Layout\Graph\GraphLayout;
use Atelier\Diagram\Layout\Support\ArrowHeadFactory;
use Atelier\Diagram\Layout\Support\ConnectionLabelArtist;
use Atelier\Diagram\Layout\Support\LabelSpace;
use Atelier\Diagram\Layout\Support\PathData;
use Atelier\Diagram\Layout\Support\ThemeTextMeasurer;
use Atelier\Diagram\Layout\Support\TitleArtist;
use Atelier\Diagram\Model\LineStyle;
use Atelier\Diagram\Requirement\RequirementDiagram;
use Atelier\Diagram\Requirement\RequirementNode;
use Atelier\Diagram\Requirement\RequirementNodeKind;
use Atelier\Diagram\Requirement\RequirementRelationship;
use Atelier\Diagram\Requirement\RequirementRelationshipKind;
use Atelier\Diagram\Scene\CircleNode;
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
use Atelier\Layout\Connection\OrthogonalConnection;
use Atelier\Layout\Element\TextBlock;
use Atelier\Layout\Geometry\Rect;
use Atelier\Layout\Geometry\Size;
use Atelier\Layout\LayoutContext;
use Atelier\Layout\Text\FontWeight;
use Atelier\Layout\Text\TextMeasurerInterface;

final class RequirementLayoutEngine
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
        $this->connectionLabels = new ConnectionLabelArtist($this->measurer);
        $this->titles = new TitleArtist($this->measurer);
    }

    public function layout(RequirementDiagram $diagram, Theme $theme): Scene
    {
        $su = $theme->spacingUnit;
        $margin = 4.0 * $su;
        $headerHeight = 5.0 * $su;
        $rowHeight = 2.8 * $su;
        $paddingX = 1.5 * $su;

        $sizes = [];
        foreach ($diagram->nodes as $node) {
            $sizes[$node->id] = $this->nodeSize($node, $theme, $headerHeight, $rowHeight, $paddingX);
        }

        // Ranked from each relationship's source to its target, as in
        // Mermaid, with the kind as a <<label>>.
        $edges = [];
        $labelRoom = [];
        $labelStyle = new TextStyle($theme->fontFamily, 0.8 * $theme->fontSize, FontWeight::Normal, TextAnchor::Middle, $theme->textColor);
        foreach ($diagram->relationships as $position => $relationship) {
            $edges[] = [$relationship->from, $relationship->to];
            $labelRoom[$position] = $this->connectionLabels->room(self::label($relationship), $theme, $labelStyle);
        }
        $placed = $this->graphs->arrange(
            new Graph(array_map(static fn (array $size): Size => new Size($size['w'], $size['h']), $sizes), $edges, labels: $labelRoom, nodeGap: 6.0 * $su, rankGap: 8.0 * $su, portPitch: 3.0),
            $su,
            $margin,
            $margin + $this->titles->blockHeight($diagram->title, $theme),
            520.0,
            260.0,
        );
        $frames = $placed->frames;

        /** @var list<NodeInterface> $nodes */
        $nodes = [];
        $space = LabelSpace::of($frames, 8.0 * $su)->within(new Rect(0.0, 0.0, $placed->width, $placed->height));
        foreach ($placed->connections as $position => $connection) {
            $space->addPath($connection->points, $position);
        }
        /** @var list<NodeInterface> $relationshipLabelNodes */
        $relationshipLabelNodes = [];
        foreach ($diagram->relationships as $position => $relationship) {
            $connection = $placed->connections[$position];
            $label = $this->connectionLabels->place(self::label($relationship), $connection, $space, $theme, $labelStyle, owner: $position, offBends: RequirementRelationshipKind::Contains !== $relationship->kind);
            // A dashed line cut at its label keeps its bend in sight, past the arrowhead.
            if (RequirementRelationshipKind::Contains !== $relationship->kind) {
                $connection = PathData::jogBeside($connection, $label['frame'], 2.5 * $su, 2.0 * $su);
            }
            $nodes = [...$nodes, ...$this->relationshipNodes($relationship, $connection, $theme, $label['frame'])];
            $space->add($label['frame']);
            $relationshipLabelNodes = [...$relationshipLabelNodes, ...$label['nodes']];
        }

        foreach ($diagram->nodes as $node) {
            $nodes = [...$nodes, ...$this->nodeNodes($node, $frames[$node->id], $theme, $headerHeight, $rowHeight, $paddingX)];
        }

        $width = $placed->width;
        if (null !== $diagram->title) {
            $width = max($width, $this->titles->measure($diagram->title, $theme)->width + 2.0 * $margin);
            $nodes[] = $this->titles->node($diagram->title, $theme, $width / 2.0, $margin);
        }

        return new Scene($width, $placed->height, $theme->backgroundColor, [...$nodes, ...$relationshipLabelNodes], title: $diagram->title?->text);
    }

    /**
     * @return array{w: float, h: float}
     */
    private function nodeSize(RequirementNode $node, Theme $theme, float $headerHeight, float $rowHeight, float $paddingX): array
    {
        $width = min(
            38.0 * $theme->spacingUnit,
            max(
                20.0 * $theme->spacingUnit,
                $this->measurer->measureLine($node->id, $theme->fontSize, FontWeight::Bold)->width + 2.0 * $paddingX,
                $this->fieldPreferredWidth($node, $theme, $paddingX),
            ),
        );

        $height = $headerHeight;
        foreach ($this->fieldRows($node, $theme, $width, $rowHeight, $paddingX) as $row) {
            $height += $row['height'];
        }

        return [
            'w' => $width,
            'h' => $height,
        ];
    }

    /**
     * @return list<NodeInterface>
     */
    private function nodeNodes(RequirementNode $node, Rect $frame, Theme $theme, float $headerHeight, float $rowHeight, float $paddingX): array
    {
        $accent = RequirementNodeKind::Requirement === $node->kind ? $theme->accentColors[4 % \count($theme->accentColors)] : $theme->accentColors[2 % \count($theme->accentColors)];
        $boxStyle = new ShapeStyle($theme->nodeFillColor, $theme->nodeStrokeColor, $theme->strokeWidth);
        $headerStyle = ShapeStyle::filled($accent);
        $separatorStyle = ShapeStyle::stroked($theme->nodeStrokeColor, $theme->strokeWidth);
        $titleStyle = new TextStyle($theme->fontFamily, $theme->fontSize, FontWeight::Bold, TextAnchor::Middle, $theme->inkOn($accent));
        $kindStyle = new TextStyle($theme->fontFamily, 0.72 * $theme->fontSize, FontWeight::Normal, TextAnchor::Middle, $theme->inkOn($accent));
        $fieldStyle = new TextStyle($theme->fontFamily, 0.85 * $theme->fontSize, FontWeight::Normal, TextAnchor::Start, $theme->textColor);
        $fieldNameStyle = new TextStyle($theme->fontFamily, 0.85 * $theme->fontSize, FontWeight::Bold, TextAnchor::Start, $theme->textColor);

        $nodes = [
            new RectNode($frame->x, $frame->y, $frame->width, $frame->height, $boxStyle, 5.0),
            new RectNode($frame->x, $frame->y, $frame->width, $headerHeight, $headerStyle, 5.0),
            new LineNode($frame->x, $frame->y + $headerHeight, $frame->right(), $frame->y + $headerHeight, $separatorStyle),
        ];

        $titleMetrics = $this->measurer->measureLine($node->id, $theme->fontSize, FontWeight::Bold);
        $kindMetrics = $this->measurer->measureLine($node->kind->value, $kindStyle->fontSize);
        $titleBaseline = $frame->y + 0.8 * $theme->spacingUnit + $titleMetrics->ascent;
        $kindBaseline = $titleBaseline + $titleMetrics->height + 0.1 * $theme->spacingUnit;
        $nodes[] = new TextNode($frame->x + $frame->width / 2.0, $titleBaseline, $node->id, $titleStyle);
        $nodes[] = new TextNode($frame->x + $frame->width / 2.0, $kindBaseline + $kindMetrics->ascent - $kindMetrics->height, $node->kind->value, $kindStyle);

        $rowTop = $frame->y + $headerHeight;
        foreach ($this->fieldRows($node, $theme, $frame->width, $rowHeight, $paddingX) as $row) {
            $name = $row['name'];
            $value = $row['value'];
            $metrics = $this->measurer->measureLine($name, $fieldNameStyle->fontSize, FontWeight::Bold);
            $baseline = $rowTop + 0.55 * $theme->spacingUnit + $metrics->ascent;
            $nodes[] = new TextNode($frame->x + $paddingX, $baseline, $name.':', $fieldNameStyle);
            $valueX = $frame->x + $paddingX + $row['nameWidth'] + 0.75 * $theme->spacingUnit;
            $layout = TextBlock::of('requirement.'.$node->id.'.'.$name, $value, $fieldStyle->fontSize)
                ->lineHeight(1.18)
                ->breakWords()
                ->layout(
                    new LayoutContext(textMeasurer: $this->measurer),
                    new Rect($valueX, $rowTop + 0.55 * $theme->spacingUnit, $row['valueWidth'], $row['valueHeight']),
                );
            foreach ($layout->lines as $line) {
                $nodes[] = new TextNode($line->frame->x, $line->baseline, $line->text, $fieldStyle);
            }
            $rowTop += $row['height'];
        }

        return $nodes;
    }

    private function fieldPreferredWidth(RequirementNode $node, Theme $theme, float $paddingX): float
    {
        $width = 0.0;
        $nameColumnWidth = $this->fieldNameColumnWidth($node, $theme);
        foreach ($node->fields as $name => $value) {
            $valueWidth = min(20.0 * $theme->spacingUnit, 1.15 * $this->measurer->measureLine($value, 0.85 * $theme->fontSize)->width);
            $width = max($width, $nameColumnWidth + 1.5 * $theme->spacingUnit + $valueWidth + 2.0 * $paddingX);
        }

        return $width;
    }

    /**
     * @return list<array{name: string, value: string, nameWidth: float, valueWidth: float, valueHeight: float, height: float}>
     */
    private function fieldRows(RequirementNode $node, Theme $theme, float $width, float $rowHeight, float $paddingX): array
    {
        if ([] === $node->fields) {
            return [[
                'name' => 'type',
                'value' => $node->kind->value,
                'nameWidth' => $this->measurer->measureLine('type', 0.85 * $theme->fontSize, FontWeight::Bold)->width,
                'valueWidth' => max(1.0, $width - 2.0 * $paddingX),
                'valueHeight' => $rowHeight,
                'height' => $rowHeight,
            ]];
        }

        $rows = [];
        $nameColumnWidth = $this->fieldNameColumnWidth($node, $theme);
        foreach ($node->fields as $name => $value) {
            $nameWidth = $nameColumnWidth;
            $valueWidth = max(4.0 * $theme->spacingUnit, $width - 2.0 * $paddingX - $nameWidth - 1.5 * $theme->spacingUnit);
            $block = $this->measurer->wrap($value, $valueWidth, 0.85 * $theme->fontSize, 1.18, true);
            $valueHeight = max($rowHeight - 1.1 * $theme->spacingUnit, $block->height);
            $rows[] = [
                'name' => $name,
                'value' => $value,
                'nameWidth' => $nameWidth,
                'valueWidth' => $valueWidth,
                'valueHeight' => $valueHeight,
                'height' => max($rowHeight, $valueHeight + 1.1 * $theme->spacingUnit),
            ];
        }

        return $rows;
    }

    private function fieldNameColumnWidth(RequirementNode $node, Theme $theme): float
    {
        $width = 0.0;
        foreach (array_keys($node->fields) as $name) {
            $width = max(
                $width,
                // Browser fonts run a little wider than the estimate.
                1.1 * $this->measurer->measureLine($name.':', 0.85 * $theme->fontSize, FontWeight::Bold)->width,
            );
        }

        return $width;
    }

    /**
     * The kind between double angle brackets, `<<satisfies>>`, as Mermaid
     * labels a relationship.
     */
    private static function label(RequirementRelationship $relationship): string
    {
        return '<<'.$relationship->kind->value.'>>';
    }

    /**
     * The line and its marker, as Mermaid draws them: a containment is a
     * solid line from a circled cross on the container; any other kind is
     * dashed, with an open arrowhead on its target.
     *
     * @return list<NodeInterface>
     */
    private function relationshipNodes(RequirementRelationship $relationship, OrthogonalConnection $connection, Theme $theme, Rect $halo): array
    {
        $su = $theme->spacingUnit;
        $contains = RequirementRelationshipKind::Contains === $relationship->kind;
        $style = new ShapeStyle(
            stroke: $theme->edgeColor,
            strokeWidth: $theme->strokeWidth,
            lineStyle: $contains ? LineStyle::Solid : LineStyle::Dashed,
            strokeLineCap: StrokeLineCap::Round,
            strokeLineJoin: StrokeLineJoin::Round,
        );
        // A dashed line stops at its label, so no cut dash shows beside it.
        $nodes = array_map(static fn (string $path): PathNode => new PathNode($path, $style), PathData::around($connection, $contains ? null : $halo, $style->lineStyle->dashes($style->strokeWidth)));

        if (!$contains) {
            $end = $connection->endPoint();
            $nodes[] = $this->arrowHeads->open($end->x, $end->y, $connection->tipTangent->x, $connection->tipTangent->y, 1.25 * $su, 0.6 * $su, $theme->edgeColor, $theme->strokeWidth);

            return $nodes;
        }

        // A circle on the container's side, the line meeting it, a cross in it.
        $start = $connection->startPoint();
        $first = $connection->firstSegment();
        $length = max(1e-9, hypot($first->end->x - $first->start->x, $first->end->y - $first->start->y));
        $ux = ($first->end->x - $first->start->x) / $length;
        $uy = ($first->end->y - $first->start->y) / $length;
        $radius = 0.9 * $su;
        $cx = $start->x + $ux * $radius;
        $cy = $start->y + $uy * $radius;
        $marker = new ShapeStyle($theme->backgroundColor, $theme->edgeColor, $theme->strokeWidth);
        $nodes[] = new CircleNode($cx, $cy, $radius, $marker);
        $nodes[] = new LineNode($cx - $radius, $cy, $cx + $radius, $cy, ShapeStyle::stroked($theme->edgeColor, $theme->strokeWidth));
        $nodes[] = new LineNode($cx, $cy - $radius, $cx, $cy + $radius, ShapeStyle::stroked($theme->edgeColor, $theme->strokeWidth));

        return $nodes;
    }
}
