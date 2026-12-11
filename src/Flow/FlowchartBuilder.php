<?php

declare(strict_types=1);

namespace Atelier\Diagram\Flow;

use Atelier\Diagram\Diagram;
use Atelier\Diagram\Exception\InvalidArgumentException;
use Atelier\Diagram\Model\ArrowHead;
use Atelier\Diagram\Model\Direction;
use Atelier\Diagram\Model\Label;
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
        $this->touch($id);

        return $this;
    }

    /**
     * Connects two nodes; an endpoint that was never declared becomes a
     * rectangle labelled with its id.
     */
    public function edge(string $from, string $to, ?string $label = null, FlowLine $line = FlowLine::Solid, ArrowHead $head = ArrowHead::Arrow): self
    {
        foreach ([$from, $to] as $id) {
            if (isset($this->nodes[$id])) {
                $this->touch($id);
            } else {
                $this->node($id);
            }
        }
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
     * Builds the model and wraps it, ready to render: `->diagram()->toSvg()`.
     */
    public function diagram(): Diagram
    {
        return Diagram::of($this->build());
    }

    public function build(): Flowchart
    {
        if ([] === $this->nodes) {
            throw new InvalidArgumentException('Flowchart must contain at least one node.');
        }

        return new Flowchart($this->direction, array_values($this->nodes), $this->edges, $this->title, $this->subgraphs);
    }

    private function touch(string $id): void
    {
        foreach ($this->open as $subgraphId => $_) {
            $this->open[$subgraphId][$id] = true;
        }
    }
}
