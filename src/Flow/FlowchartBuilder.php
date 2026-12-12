<?php

declare(strict_types=1);

namespace Atelier\Diagram\Flow;

use Atelier\Diagram\Diagram;
use Atelier\Diagram\Exception\InvalidArgumentException;
use Atelier\Diagram\Model\ArrowHead;
use Atelier\Diagram\Model\Direction;
use Atelier\Diagram\Model\Label;
use Atelier\Diagram\Model\Style;
use Atelier\Diagram\Model\StyleSheet;
use Atelier\Diagram\Model\Title;

/**
 * Fluent builder for flowcharts.
 */
final class FlowchartBuilder
{
    private Direction $direction = Direction::TopToBottom;

    private ?Title $title = null;

    /**
     * @var array<string, FlowNode>
     */
    private array $nodes = [];

    /**
     * @var list<FlowEdge>
     */
    private array $edges = [];

    /**
     * @var list<FlowSubgraph>
     */
    private array $subgraphs = [];

    /**
     * Subgraph closures being run, outermost first: id => set of touched node ids.
     *
     * @var array<string, array<string, true>>
     */
    private array $open = [];

    /**
     * @var array<string, Style>
     */
    private array $classDefs = [];

    /**
     * @var array<string, list<string>>
     */
    private array $classes = [];

    /**
     * @var array<string, Style>
     */
    private array $styles = [];

    /**
     * @var array<int, Style>
     */
    private array $edgeStyles = [];

    private ?Style $defaultEdgeStyle = null;

    /**
     * Ids that became nodes only by being named, which a subgraph of the
     * same id takes back.
     *
     * @var array<string, true>
     */
    private array $implicit = [];

    public function direction(Direction $direction): self
    {
        $this->direction = $direction;

        return $this;
    }

    public function title(string $title): self
    {
        $this->title = new Title($title);

        return $this;
    }

    public function node(string $id, ?string $label = null, FlowShape $shape = FlowShape::Rectangle): self
    {
        $this->nodes[$id] = new FlowNode($id, $label ?? $id, $shape);
        unset($this->implicit[$id]);
        $this->touch($id);

        return $this;
    }

    /**
     * Connects two nodes; an endpoint that was never declared becomes a
     * rectangle labelled with its id, unless it names a subgraph, which the
     * edge then meets at its frame, as in Mermaid.
     */
    public function edge(string $from, string $to, ?string $label = null, FlowLine $line = FlowLine::Solid, ArrowHead $head = ArrowHead::Arrow): self
    {
        $this->declare($from);
        $this->declare($to);
        $this->edges[] = new FlowEdge($from, $to, null !== $label ? new Label($label) : null, $line, $head);

        return $this;
    }

    /**
     * Groups nodes into a labelled cluster.
     *
     * Pass a closure to declare the content in place: every node and edge
     * endpoint it touches joins the cluster, and a subgraph() call inside it
     * nests. The list form takes node ids that already exist.
     *
     * @param non-empty-list<string>|\Closure(self): mixed $nodes
     */
    public function subgraph(string $id, string $label, array|\Closure $nodes, ?string $parentId = null, int $depth = 0): self
    {
        if (\is_array($nodes)) {
            // Inside a closure, the list form nests in the subgraph being built.
            if (null === $parentId && [] !== $this->open) {
                $parentId = array_key_last($this->open);
                $depth = \count($this->open);
                array_walk($nodes, $this->touch(...));
            }
            $this->subgraphs[] = new FlowSubgraph($id, $label, $nodes, $parentId, $depth);

            return $this;
        }

        $parent = array_key_last($this->open);
        $this->open[$id] = [];
        try {
            $nodes($this);
            $touched = array_keys($this->open[$id]);
        } finally {
            unset($this->open[$id]);
        }

        if ([] === $touched) {
            throw new InvalidArgumentException(\sprintf('Flow subgraph "%s" must contain at least one node.', $id));
        }

        $this->subgraphs[] = new FlowSubgraph($id, $label, $touched, $parent, \count($this->open));

        return $this;
    }

    /**
     * Defines a class: `classDef('warn', 'fill:#fde68a,stroke:#b45309')`.
     * The class named `default` applies to every node. Defined again, a
     * class keeps its properties and takes the new ones on top.
     */
    public function classDef(string $name, Style|string $style): self
    {
        $this->classDefs[$name] = self::merge($this->classDefs[$name] ?? null, $style);

        return $this;
    }

    /**
     * Gives a class to nodes or subgraphs; an id that names neither becomes
     * a rectangle labelled with it. The class given last wins, so a class
     * given again moves to the end.
     */
    public function addClass(string $class, string ...$ids): self
    {
        foreach ($ids as $id) {
            $this->declare($id);
            $this->classes[$id] = [...array_values(array_diff($this->classes[$id] ?? [], [$class])), $class];
        }

        return $this;
    }

    /**
     * Styles one node or subgraph, on top of its classes:
     * `style('A', 'fill:#f96')`. Styled again, it keeps its properties and
     * takes the new ones on top.
     */
    public function style(string $id, Style|string $style): self
    {
        $this->declare($id);
        $this->styles[$id] = self::merge($this->styles[$id] ?? null, $style);

        return $this;
    }

    /**
     * Styles the edge at $index, counted from 0 in the order the edges were
     * added, as Mermaid's `linkStyle` counts them.
     */
    public function edgeStyle(int $index, Style|string $style): self
    {
        if ($index < 0 || $index >= \count($this->edges)) {
            throw new InvalidArgumentException(\sprintf('Edge style index %d is out of range: %d edges so far.', $index, \count($this->edges)));
        }
        $this->edgeStyles[$index] = \is_string($style) ? Style::fromMermaid($style) : $style;

        return $this;
    }

    /**
     * Styles every edge, under the style of each edge.
     */
    public function defaultEdgeStyle(Style|string $style): self
    {
        $this->defaultEdgeStyle = \is_string($style) ? Style::fromMermaid($style) : $style;

        return $this;
    }

    /**
     * Builds the model and wraps it, ready to render: `->diagram()->toSvg()`.
     */
    public function diagram(): Diagram
    {
        return Diagram::of($this->build());
    }

    public function build(): Flowchart
    {
        // A subgraph named before it was declared is no node.
        $phantoms = array_intersect_key($this->implicit, array_flip(array_map(static fn (FlowSubgraph $subgraph): string => $subgraph->id, $this->subgraphs)));
        $nodes = array_diff_key($this->nodes, $phantoms);
        if ([] === $nodes) {
            throw new InvalidArgumentException('Flowchart must contain at least one node.');
        }
        $subgraphs = array_map(static function (FlowSubgraph $subgraph) use ($phantoms): FlowSubgraph {
            $nodeIds = array_values(array_filter($subgraph->nodeIds, static fn (string $id): bool => !isset($phantoms[$id])));
            if ([] === $nodeIds) {
                throw new InvalidArgumentException(\sprintf('Flow subgraph "%s" must contain at least one node.', $subgraph->id));
            }

            return $nodeIds === $subgraph->nodeIds ? $subgraph : new FlowSubgraph($subgraph->id, $subgraph->label, $nodeIds, $subgraph->parentId, $subgraph->depth);
        }, $this->subgraphs);

        return new Flowchart(
            $this->direction,
            array_values($nodes),
            $this->edges,
            $this->title,
            $subgraphs,
            new StyleSheet($this->classDefs, $this->classes, $this->styles, $this->edgeStyles, $this->defaultEdgeStyle),
        );
    }

    /**
     * A styled id names a node, or a subgraph already added or open.
     */
    private function declare(string $id): void
    {
        if (isset($this->nodes[$id])) {
            $this->touch($id);
        } elseif (!isset($this->open[$id]) && [] === array_filter($this->subgraphs, static fn (FlowSubgraph $subgraph): bool => $subgraph->id === $id)) {
            $this->node($id);
            $this->implicit[$id] = true;
        }
    }

    private static function merge(?Style $style, Style|string $more): Style
    {
        $more = \is_string($more) ? Style::fromMermaid($more) : $more;

        return null === $style ? $more : $style->with($more);
    }

    private function touch(string $id): void
    {
        foreach ($this->open as $subgraphId => $_) {
            $this->open[$subgraphId][$id] = true;
        }
    }
}
