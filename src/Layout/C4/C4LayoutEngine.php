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
use Atelier\Diagram\Layout\Support\LabelLines;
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
use Atelier\Layout\Geometry\Point;
use Atelier\Layout\Geometry\Rect;
use Atelier\Layout\Geometry\Size;
use Atelier\Layout\Text\FontWeight;
use Atelier\Layout\Text\TextMeasurerInterface;

final class C4LayoutEngine
{
    /** Gap between the stereotype, label and description of an element, in spacing units. */
    private const float ROW_GAP_UNITS = 0.35;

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

        // A text breaks where it holds a line break, as Mermaid breaks it at <br>: the box fits its widest line, and grows to fit them all.
        $nodeSizes = [];
        foreach ($diagram->elements as $element) {
            $rows = $this->textRows($element, $theme);
            $width = 22.0 * $su;
            foreach ($rows as [$lines]) {
                $width = max($width, 1.12 * $lines->width + 4.0 * $su);
            }
            $nodeSizes[$element->id] = new Size($width, max($nodeHeight, self::rowsHeight($rows, $su) + 1.5 * $su));
        }

        // Ranked along the relationships like a graph, persons first so
        // that they head the drawing as in Mermaid; boundaries frame their
        // elements and keep them together.
        $sizes = [];
        foreach ([true, false] as $persons) {
            foreach ($diagram->elements as $element) {
                if ($persons === \in_array($element->kind, [C4ElementKind::Person, C4ElementKind::PersonExternal], true)) {
                    $sizes[$element->id] = $nodeSizes[$element->id];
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
            $label = LabelLines::of($this->measurer, $boundary->label->text, $boundaryStyle);
            $type = $this->measurer->measureLine($boundary->kind->typeLine(), 0.76 * $theme->fontSize);
            // With room to stand clear of an arrow that crosses the band beside it.
            $titles[$boundary->id] = new Size(max($label->width, $type->width) + $su, $label->height + 0.25 * $su + $type->height);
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

        // Labels keep off the elements, the boundary titles and frames, and the other relationships.
        // A label in a boundary takes the boundary's fill.
        $space = LabelSpace::of($elementFrames, 8.0 * $su)->within(new Rect(0.0, 0.0, $width, $height));
        $grounds = [];
        foreach ($diagram->boundaries as $index => $boundary) {
            if (isset($placed->clusters[$boundary->id])) {
                $frame = $placed->clusters[$boundary->id];
                $grounds[] = [$frame, $theme->nodeFillColor];
                $title = $placed->clusterTitles[$boundary->id];
                $gaps = self::headerGaps($frame, $title->bottom() - $frame->y + 0.25 * $su, $placed->connections, $su);
                // A title next to a gap keeps clear of the arrow in it, in
                // the room kept for that beside the text.
                foreach ($gaps as [$low, $high]) {
                    if ($high + 0.75 * $su > $title->x && $low < $title->right() && $high + 0.75 * $su + $title->width - $su <= $frame->right()) {
                        $title = new Rect($high + 0.75 * $su, $title->y, $title->width - $su, $title->height);
                    }
                }
                $nodes = [...$nodes, ...$this->boundaryNodes($frame, $title, $boundary, $theme, $boundaryStyle, $gaps)];
                $space->add($title);
                $space->addPath([new Point($frame->x, $frame->y), new Point($frame->right(), $frame->y), new Point($frame->right(), $frame->bottom()), new Point($frame->x, $frame->bottom()), new Point($frame->x, $frame->y)], -1 - $index, true);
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
     * A dashed frame with its title on a band across the top. The band
     * and the line under it stop beside each relationship that crosses
     * them, so that no arrow seems to point at the title.
     *
     * @param list<array{float, float}> $gaps
     *
     * @return list<NodeInterface>
     */
    private function boundaryNodes(Rect $frame, Rect $title, C4Boundary $boundary, Theme $theme, TextStyle $textStyle, array $gaps): array
    {
        $style = new ShapeStyle($theme->nodeFillColor, $this->c4Blue($theme), 1.15 * $theme->strokeWidth, LineStyle::Dashed, opacity: 0.92);
        $headerStyle = new ShapeStyle($this->c4Blue($theme), null, 0.0, opacity: 0.16);
        $separatorStyle = ShapeStyle::stroked($theme->nodeStrokeColor, 0.75 * $theme->strokeWidth);
        $label = LabelLines::of($this->measurer, $boundary->label->text, $textStyle);
        $typeStyle = new TextStyle($theme->fontFamily, 0.76 * $theme->fontSize, FontWeight::Normal, TextAnchor::Start, $theme->mutedTextColor);
        $type = $this->measurer->measureLine($boundary->kind->typeLine(), $typeStyle->fontSize);
        $headerHeight = $title->bottom() - $frame->y + 0.25 * $theme->spacingUnit;

        $header = [];
        $from = $frame->x;
        foreach ([...$gaps, [$frame->right(), $frame->right()]] as [$low, $high]) {
            $to = min($low, $frame->right());
            if ($to - $from > 0.5) {
                $header[] = new RectNode($from, $frame->y, $to - $from, $headerHeight, $headerStyle, [] === $gaps ? 2.0 : 0.0);
                $header[] = new LineNode($from, $frame->y + $headerHeight, $to, $frame->y + $headerHeight, $separatorStyle);
            }
            $from = max($from, $high);
        }

        return [
            new RectNode($frame->x, $frame->y, $frame->width, $frame->height, $style, 2.0),
            ...$header,
            ...$label->nodes($title->x, $title->y, $textStyle),
            new TextNode($title->x, $title->bottom() - $type->height + $type->ascent, $boundary->kind->typeLine(), $typeStyle),
        ];
    }

    /**
     * Where relationships cross a boundary's header band, from left to
     * right, with room on each side; gaps closer than a sliver of band
     * merge.
     *
     * @param array<int, OrthogonalConnection> $connections
     *
     * @return list<array{float, float}>
     */
    private static function headerGaps(Rect $frame, float $headerHeight, array $connections, float $su): array
    {
        $gaps = [];
        foreach ($connections as $connection) {
            foreach ($connection->segments as $segment) {
                if (min($segment->start->y, $segment->end->y) < $frame->y + $headerHeight && max($segment->start->y, $segment->end->y) > $frame->y
                    && min($segment->start->x, $segment->end->x) < $frame->right() && max($segment->start->x, $segment->end->x) > $frame->x) {
                    $gaps[] = [min($segment->start->x, $segment->end->x) - 0.6 * $su, max($segment->start->x, $segment->end->x) + 0.6 * $su];
                }
            }
        }
        sort($gaps);
        // Gaps that nearly meet make one: no sliver of band between them.
        $merged = [];
        $open = null;
        foreach ($gaps as [$low, $high]) {
            if (null !== $open && $low - $open[1] < 1.5 * $su) {
                $open = [$open[0], max($open[1], $high)];
                continue;
            }
            if (null !== $open) {
                $merged[] = $open;
            }
            $open = [$low, $high];
        }
        if (null !== $open) {
            $merged[] = $open;
        }

        return $merged;
    }

    /**
     * @return list<NodeInterface>
     */
    private function elementNodes(C4Element $element, Rect $frame, Theme $theme): array
    {
        [$fill, $stroke, $opacity, $lineStyle] = $this->colorsFor($element->kind, $theme);
        $boxStyle = new ShapeStyle($fill, $stroke, $theme->strokeWidth, $lineStyle, opacity: $opacity);
        $centerX = $frame->x + $frame->width / 2.0;
        $rows = $this->textRows($element, $theme);
        $top = $frame->y + ($frame->height - self::rowsHeight($rows, $theme->spacingUnit)) / 2.0;

        $nodes = [new RectNode($frame->x, $frame->y, $frame->width, $frame->height, $boxStyle, $this->cornerRadius($element->kind))];
        foreach ($rows as [$lines, $style]) {
            $nodes = [...$nodes, ...$lines->nodes($centerX, $top, $style)];
            $top += $lines->height + self::ROW_GAP_UNITS * $theme->spacingUnit;
        }

        return $nodes;
    }

    /**
     * The stereotype, the label and the description of an element, each
     * set as lines in its style.
     *
     * @return list<array{LabelLines, TextStyle}>
     */
    private function textRows(C4Element $element, Theme $theme): array
    {
        $styles = [
            [$this->stereotype($element), new TextStyle($theme->fontFamily, 0.76 * $theme->fontSize, FontWeight::Bold, TextAnchor::Middle, $theme->mutedTextColor)],
            [$element->label->text, new TextStyle($theme->fontFamily, $theme->fontSize, FontWeight::Bold, TextAnchor::Middle, $theme->textColor)],
        ];
        if (null !== $element->description) {
            $styles[] = [$element->description->text, new TextStyle($theme->fontFamily, 0.78 * $theme->fontSize, FontWeight::Normal, TextAnchor::Middle, $theme->mutedTextColor)];
        }

        return array_map(fn (array $row): array => [LabelLines::of($this->measurer, $row[0], $row[1]), $row[1]], $styles);
    }

    /**
     * @param list<array{LabelLines, TextStyle}> $rows
     */
    private static function rowsHeight(array $rows, float $su): float
    {
        return array_sum(array_map(static fn (array $row): float => $row[0]->height, $rows)) + (\count($rows) - 1) * self::ROW_GAP_UNITS * $su;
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
