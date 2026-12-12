<?php

declare(strict_types=1);

namespace Atelier\Diagram\Layout\C4;

use Atelier\Diagram\C4\C4Boundary;
use Atelier\Diagram\C4\C4Diagram;
use Atelier\Diagram\C4\C4Element;
use Atelier\Diagram\C4\C4ElementKind;
use Atelier\Diagram\C4\C4Relationship;
use Atelier\Diagram\Layout\Graph\Graph;
use Atelier\Diagram\Layout\Graph\GraphClusters;
use Atelier\Diagram\Layout\Graph\GraphLayout;
use Atelier\Diagram\Layout\Support\ArrowHeadFactory;
use Atelier\Diagram\Layout\Support\ConnectionLabelArtist;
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
use Atelier\Diagram\Scene\Style\StrokeLineJoin;
use Atelier\Diagram\Scene\Style\TextAnchor;
use Atelier\Diagram\Scene\Style\TextStyle;
use Atelier\Diagram\Scene\TextNode;
use Atelier\Diagram\Theme\Theme;
use Atelier\Layout\Connection\OrthogonalConnection;
use Atelier\Layout\Geometry\Rect;
use Atelier\Layout\Geometry\Size;
use Atelier\Layout\Text\FontWeight;
use Atelier\Layout\Text\TextMeasurerInterface;

final class C4LayoutEngine
{
    private readonly GraphLayout $graphs;

    private readonly ArrowHeadFactory $arrowHeads;

    private readonly TitleArtist $titleArtist;

    private readonly ConnectionLabelArtist $connectionLabels;

    public function __construct(
        private readonly TextMeasurerInterface $measurer = new ThemeTextMeasurer(),
    ) {
        $this->graphs = new GraphLayout();
        $this->arrowHeads = new ArrowHeadFactory();
        $this->titleArtist = new TitleArtist($this->measurer);
        $this->connectionLabels = new ConnectionLabelArtist($this->measurer);
    }

    public function layout(C4Diagram $diagram, Theme $theme): Scene
    {
        $su = $theme->spacingUnit;
        $margin = 4.0 * $su;
        $hasRelationshipLabels = [] !== array_filter($diagram->relationships, static fn (C4Relationship $relationship): bool => '' !== $relationship->label->text);
        $nodeHeight = ($hasRelationshipLabels ? 8.5 : 8.0) * $su;
        $titleBlockHeight = $this->titleArtist->blockHeight($diagram->title, $theme);

        $nodeWidths = [];
        foreach ($diagram->elements as $element) {
            $labelWidth = $this->measurer->measureLine($element->label->text, $theme->fontSize, FontWeight::Bold)->width;
            $stereotypeWidth = $this->measurer->measureLine($this->stereotype($element), 0.76 * $theme->fontSize, FontWeight::Bold)->width;
            $descriptionWidth = null === $element->description
                ? 0.0
                : $this->measurer->measureLine($element->description->text, 0.78 * $theme->fontSize)->width;
            $nodeWidths[$element->id] = max(
                22.0 * $su,
                1.12 * $labelWidth + 4.0 * $su,
                1.12 * $stereotypeWidth + 4.0 * $su,
                1.12 * $descriptionWidth + 4.0 * $su,
            );
        }

        // Ranked along the relationships like a graph, persons first so
        // that they head the drawing as in Mermaid; boundaries frame their
        // elements and keep them together.
        $sizes = [];
        foreach ([true, false] as $persons) {
            foreach ($diagram->elements as $element) {
                if ($persons === \in_array($element->kind, [C4ElementKind::Person, C4ElementKind::PersonExternal], true)) {
                    $sizes[$element->id] = new Size($nodeWidths[$element->id], $nodeHeight);
                }
            }
        }
        $edges = [];
        $labelRoom = [];
        $labelStyle = new TextStyle($theme->fontFamily, 0.8 * $theme->fontSize, FontWeight::Normal, TextAnchor::Middle, $theme->textColor);
        foreach ($diagram->relationships as $position => $relationship) {
            $edges[] = [$relationship->from, $relationship->to];
            if ('' !== self::label($relationship)) {
                $labelRoom[$position] = $this->connectionLabels->room(self::label($relationship), $theme, $labelStyle);
            }
        }
        $boundaryStyle = new TextStyle($theme->fontFamily, $theme->fontSize, FontWeight::Bold, TextAnchor::Start, $theme->textColor);
        $clusters = [];
        $titles = [];
        foreach ($diagram->boundaries as $boundary) {
            $members = array_values(array_map(static fn (C4Element $element): string => $element->id, array_filter($diagram->elements, static fn (C4Element $element): bool => $element->boundaryId === $boundary->id)));
            $clusters[] = ['id' => $boundary->id, 'label' => $boundary->label->text, 'parent' => null, 'nodes' => $members];
            // As in Mermaid, the label, then the type under it.
            $metrics = $this->measurer->measureLine($boundary->label->text, $theme->fontSize, FontWeight::Bold);
            $type = $this->measurer->measureLine($boundary->kind->typeLine(), 0.76 * $theme->fontSize);
            $titles[$boundary->id] = new Size(max($metrics->width, $type->width), $metrics->height + 0.25 * $su + $type->height);
        }
        $placed = $this->graphs->arrange(
            new Graph($sizes, $edges, labels: $labelRoom, clusters: GraphClusters::of(array_keys($sizes), $clusters), titles: $titles, nodeGap: 6.0 * $su, rankGap: 8.0 * $su),
            $su,
            $margin,
            $margin + $titleBlockHeight,
            560.0,
            340.0,
        );
        $elementFrames = $placed->frames;
        $width = $placed->width;
        $height = $placed->height;

        /** @var list<NodeInterface> $nodes */
        $nodes = [];
        if (null !== $diagram->title) {
            $nodes[] = $this->titleArtist->node($diagram->title, $theme, $width / 2.0, $margin);
        }

        // Labels keep off the elements, the boundary titles and the other relationships.
        // A label in a boundary takes the boundary's fill.
        $space = LabelSpace::of($elementFrames, 8.0 * $su)->within(new Rect(0.0, 0.0, $width, $height));
        $grounds = [];
        foreach ($diagram->boundaries as $boundary) {
            if (isset($placed->clusters[$boundary->id])) {
                $grounds[] = [$placed->clusters[$boundary->id], $theme->nodeFillColor];
                $nodes = [...$nodes, ...$this->boundaryNodes($placed->clusters[$boundary->id], $placed->clusterTitles[$boundary->id], $boundary, $theme, $boundaryStyle)];
                $space->add($placed->clusterTitles[$boundary->id]);
            }
        }
        foreach ($placed->connections as $position => $connection) {
            $space->addPath($connection->points, $position);
        }

        /** @var list<NodeInterface> $relationshipLabelNodes */
        $relationshipLabelNodes = [];
        foreach ($diagram->relationships as $position => $relationship) {
            $connection = $placed->connections[$position];
            $nodes = [...$nodes, ...$this->relationshipNodes($connection, $theme)];
            if (isset($labelRoom[$position])) {
                $label = $this->connectionLabels->place(self::label($relationship), $connection, $space, $theme, $labelStyle, owner: $position, grounds: $grounds);
                $space->add($label['frame']);
                $relationshipLabelNodes = [...$relationshipLabelNodes, ...$label['nodes']];
            }
        }

        foreach ($diagram->elements as $element) {
            $nodes = [...$nodes, ...$this->elementNodes($element, $elementFrames[$element->id], $theme)];
        }

        return new Scene($width, $height, $theme->backgroundColor, [...$nodes, ...$relationshipLabelNodes], title: $diagram->title?->text);
    }

    /**
     * Description, then technology, as Mermaid writes them.
     */
    private static function label(C4Relationship $relationship): string
    {
        $label = $relationship->label->text;
        if (null !== $relationship->technology) {
            $label .= ' / '.$relationship->technology->text;
        }

        return $label;
    }

    /**
     * A dashed frame with its title on a band across the top.
     *
     * @return list<NodeInterface>
     */
    private function boundaryNodes(Rect $frame, Rect $title, C4Boundary $boundary, Theme $theme, TextStyle $textStyle): array
    {
        $style = new ShapeStyle($theme->nodeFillColor, $this->c4Blue($theme), 1.15 * $theme->strokeWidth, LineStyle::Dashed, opacity: 0.92);
        $headerStyle = new ShapeStyle($this->c4Blue($theme), null, 0.0, opacity: 0.16);
        $separatorStyle = ShapeStyle::stroked($theme->nodeStrokeColor, 0.75 * $theme->strokeWidth);
        $metrics = $this->measurer->measureLine($boundary->label->text, $theme->fontSize, FontWeight::Bold);
        $typeStyle = new TextStyle($theme->fontFamily, 0.76 * $theme->fontSize, FontWeight::Normal, TextAnchor::Start, $theme->mutedTextColor);
        $type = $this->measurer->measureLine($boundary->kind->typeLine(), $typeStyle->fontSize);
        $headerHeight = $title->bottom() - $frame->y + 0.25 * $theme->spacingUnit;

        return [
            new RectNode($frame->x, $frame->y, $frame->width, $frame->height, $style, 2.0),
            new RectNode($frame->x, $frame->y, $frame->width, $headerHeight, $headerStyle, 2.0),
            new LineNode($frame->x, $frame->y + $headerHeight, $frame->right(), $frame->y + $headerHeight, $separatorStyle),
            new TextNode($title->x, $title->y + $metrics->ascent, $boundary->label->text, $textStyle),
            new TextNode($title->x, $title->bottom() - $type->height + $type->ascent, $boundary->kind->typeLine(), $typeStyle),
        ];
    }

    /**
     * @return list<NodeInterface>
     */
    private function elementNodes(C4Element $element, Rect $frame, Theme $theme): array
    {
        [$fill, $stroke, $opacity, $lineStyle] = $this->colorsFor($element->kind, $theme);
        $boxStyle = new ShapeStyle($fill, $stroke, $theme->strokeWidth, $lineStyle, opacity: $opacity);
        $kindStyle = new TextStyle($theme->fontFamily, 0.76 * $theme->fontSize, FontWeight::Bold, TextAnchor::Middle, $theme->mutedTextColor);
        $labelStyle = new TextStyle($theme->fontFamily, $theme->fontSize, FontWeight::Bold, TextAnchor::Middle, $theme->textColor);
        $detailStyle = new TextStyle($theme->fontFamily, 0.78 * $theme->fontSize, FontWeight::Normal, TextAnchor::Middle, $theme->mutedTextColor);
        $centerX = $frame->x + $frame->width / 2.0;

        $textRows = [
            [$this->stereotype($element), $kindStyle, FontWeight::Bold],
            [$element->label->text, $labelStyle, FontWeight::Bold],
        ];
        if (null !== $element->description) {
            $textRows[] = [$element->description->text, $detailStyle, FontWeight::Normal];
        }

        $rowMetrics = [];
        $textHeight = 0.0;
        foreach ($textRows as [$text, $style, $weight]) {
            $metrics = $this->measurer->measureLine($text, $style->fontSize, $weight);
            $rowMetrics[] = $metrics;
            $textHeight += $metrics->height;
        }
        $rowGap = 0.35 * $theme->spacingUnit;
        $textHeight += max(0, \count($textRows) - 1) * $rowGap;
        $top = $frame->y + ($frame->height - $textHeight) / 2.0;

        $nodes = [new RectNode($frame->x, $frame->y, $frame->width, $frame->height, $boxStyle, $this->cornerRadius($element->kind))];
        foreach ($textRows as $index => [$text, $style]) {
            $metrics = $rowMetrics[$index];
            $nodes[] = new TextNode($centerX, $top + $metrics->ascent, $text, $style);
            $top += $metrics->height + $rowGap;
        }

        return $nodes;
    }

    /**
     * @return list<NodeInterface>
     */
    private function relationshipNodes(OrthogonalConnection $connection, Theme $theme): array
    {
        $end = $connection->endPoint();
        $style = new ShapeStyle(stroke: $theme->edgeColor, strokeWidth: $theme->strokeWidth, strokeLineJoin: StrokeLineJoin::Round);

        return [
            new PathNode(PathData::connection($connection), $style),
            $this->arrowHeads->arrow($end->x, $end->y, $connection->tipTangent->x, $connection->tipTangent->y, 1.15 * $theme->spacingUnit, 0.45 * $theme->spacingUnit, $theme->edgeColor),
        ];
    }

    /**
     * @return array{string, string, float, LineStyle}
     */
    private function colorsFor(C4ElementKind $kind, Theme $theme): array
    {
        $blue = $this->c4Blue($theme);
        $database = $this->accentColor($theme, 3);

        return match ($kind) {
            C4ElementKind::Person => [$this->tint($blue, $theme), $blue, 1.0, LineStyle::Solid],
            C4ElementKind::PersonExternal => [$theme->nodeFillColor, $theme->mutedTextColor, 0.98, LineStyle::Dashed],
            C4ElementKind::System => [$this->tint($blue, $theme), $blue, 1.0, LineStyle::Solid],
            C4ElementKind::SystemExternal => [$theme->nodeFillColor, $theme->mutedTextColor, 0.98, LineStyle::Dashed],
            C4ElementKind::Container => [$this->tint($blue, $theme), $blue, 1.0, LineStyle::Solid],
            C4ElementKind::ContainerExternal => [$theme->nodeFillColor, $theme->mutedTextColor, 0.98, LineStyle::Dashed],
            C4ElementKind::ContainerDatabase => [$this->tint($database, $theme), $database, 1.0, LineStyle::Solid],
            C4ElementKind::Component => [$this->tint($blue, $theme), $blue, 1.0, LineStyle::Solid],
            C4ElementKind::ComponentExternal => [$theme->nodeFillColor, $theme->mutedTextColor, 0.98, LineStyle::Dashed],
            C4ElementKind::ComponentDatabase => [$this->tint($database, $theme), $database, 1.0, LineStyle::Solid],
        };
    }

    private function stereotype(C4Element $element): string
    {
        $base = match ($element->kind) {
            C4ElementKind::Person => 'Person',
            C4ElementKind::PersonExternal => 'External Person',
            C4ElementKind::System => 'Software System',
            C4ElementKind::SystemExternal => 'External System',
            C4ElementKind::Container => 'Container',
            C4ElementKind::ContainerExternal => 'External Container',
            C4ElementKind::ContainerDatabase => 'Database',
            C4ElementKind::Component => 'Component',
            C4ElementKind::ComponentExternal => 'External Component',
            C4ElementKind::ComponentDatabase => 'Component DB',
        };

        if (null !== $element->technology && $this->kindCanShowTechnology($element->kind)) {
            $base .= ': '.$element->technology->text;
        }

        return '['.$base.']';
    }

    private function cornerRadius(C4ElementKind $kind): float
    {
        return match ($kind) {
            C4ElementKind::Person, C4ElementKind::PersonExternal => 9.0,
            default => 2.0,
        };
    }

    private function kindCanShowTechnology(C4ElementKind $kind): bool
    {
        return match ($kind) {
            C4ElementKind::Container,
            C4ElementKind::ContainerExternal,
            C4ElementKind::ContainerDatabase,
            C4ElementKind::Component,
            C4ElementKind::ComponentExternal,
            C4ElementKind::ComponentDatabase => true,
            C4ElementKind::Person,
            C4ElementKind::PersonExternal,
            C4ElementKind::System,
            C4ElementKind::SystemExternal => false,
        };
    }

    private function c4Blue(Theme $theme): string
    {
        return $this->accentColor($theme, 0);
    }

    private function accentColor(Theme $theme, int $index): string
    {
        return $theme->accentColors[$index % \count($theme->accentColors)];
    }

    /**
     * A translucent wash of an accent color, so element fills keep their hue
     * on any canvas. Alpha-hex needs a 6-digit hex input; other color
     * notations fall back to the theme node fill.
     */
    private function tint(string $color, Theme $theme): string
    {
        if (1 === preg_match('/^#[0-9a-fA-F]{6}$/', $color)) {
            return $color.'26';
        }

        return $theme->nodeFillColor;
    }
}
