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
     * The nodeIds argument keeps named calls from 0.8 working.
     *
     * @param non-empty-list<string>|(\Closure(self): mixed)|null $nodes
     * @param non-empty-list<string>|null                         $nodeIds
     */
    public function subgraph(
        string $id,
        string $label,
        array|\Closure|null $nodes = null,
        ?string $parentId = null,
        int $depth = 0,
        ?array $nodeIds = null,
    ): self {
        if (null !== $nodes && null !== $nodeIds) {
            throw new InvalidArgumentException('Pass either nodes or nodeIds to subgraph(), not both.');
        }

        $nodes ??= $nodeIds ?? throw new InvalidArgumentException('Pass nodes or nodeIds to subgraph().');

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

        // As in Mermaid, a subgraph listed in another nests in it, unless it
        // sits in a subgraph already, and one listed in itself is no member
        // of it. A subgraph left without members is a box with its title:
        // a node.
        $byId = [];
        $parents = [];
        foreach ($this->subgraphs as $subgraph) {
            $byId[$subgraph->id] = $subgraph;
            $parents[$subgraph->id] = $subgraph->parentId;
        }
        $named = static fn (string $id): bool => isset($byId[$id]) && !isset($nodes[$id]);
        $adopted = [];
        foreach ($this->subgraphs as $subgraph) {
            foreach ($subgraph->nodeIds as $id) {
                if ($named($id) && null === $parents[$id] && !\in_array($id, self::chain($subgraph->id, $parents), true)) {
                    $parents[$id] = $subgraph->id;
                    $adopted[$id] = true;
                }
            }
        }
        $members = [];
        $subgraphs = [];
        foreach ($this->subgraphs as $subgraph) {
            $nodeIds = self::members($subgraph->id, $byId, $adopted, $named, $members);
            if ([] === $nodeIds) {
                $nodes[$subgraph->id] = new FlowNode($subgraph->id, $subgraph->label);
                continue;
            }
            $chain = self::chain($subgraph->id, $parents);
            $depth = [] === array_intersect_key(array_flip($chain), $adopted) ? $subgraph->depth : \count($chain) - 1;
            $subgraphs[] = $nodeIds === $subgraph->nodeIds && $parents[$subgraph->id] === $subgraph->parentId && $depth === $subgraph->depth ? $subgraph : new FlowSubgraph($subgraph->id, $subgraph->label, $nodeIds, $parents[$subgraph->id], $depth);
        }
        if ([] === $nodes) {
            throw new InvalidArgumentException('Flowchart must contain at least one node.');
        }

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
     * The nodes in a subgraph, with those of the subgraphs it took in by
     * listing them.
     *
     * @param array<string, FlowSubgraph> $byId
     * @param array<string, true>         $adopted subgraphs nested by being listed
     * @param \Closure(string): bool      $named   whether an id names a subgraph, not a node
     * @param array<string, list<string>> $members found so far
     *
     * @return list<string>
     */
    private static function members(string $id, array $byId, array $adopted, \Closure $named, array &$members): array
    {
        if (!isset($members[$id])) {
            $members[$id] = [];
            $list = [];
            foreach ($byId[$id]->nodeIds as $member) {
                if (!$named($member)) {
                    $list[] = $member;
                } elseif (isset($adopted[$member])) {
                    $list = [...$list, ...self::members($member, $byId, $adopted, $named, $members)];
                }
            }
            $members[$id] = array_values(array_unique($list));
        }

        return $members[$id];
    }

    /**
     * A subgraph and its parents out to the top, stopping where a parent
     * repeats.
     *
     * @param array<string, ?string> $parents
     *
     * @return non-empty-list<string>
     */
    private static function chain(string $id, array $parents): array
    {
        $chain = [$id];
        for ($up = $parents[$id] ?? null; null !== $up && !\in_array($up, $chain, true); $up = $parents[$up] ?? null) {
            $chain[] = $up;
        }

        return $chain;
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
