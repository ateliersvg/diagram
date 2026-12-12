<?php

declare(strict_types=1);

namespace Atelier\Diagram\Block;

use Atelier\Diagram\Diagram;
use Atelier\Diagram\Exception\InvalidArgumentException;
use Atelier\Diagram\Flow\FlowLine;
use Atelier\Diagram\Model\ArrowHead;
use Atelier\Diagram\Model\Label;
use Atelier\Diagram\Model\Style;
use Atelier\Diagram\Model\StyleSheet;
use Atelier\Diagram\Model\Title;

final class BlockDiagramBuilder
{
    private ?Title $title = null;

    /**
     * @var array<string, BlockNode>
     */
    private array $nodes = [];

    /**
     * @var array<string, array{label: string, nodeIds: list<string>, width: int, columns: int|null, order: list<string|int>}>
     */
    private array $groups = [];

    private ?int $columns = null;

    /**
     * @var list<string|int> the root's blocks, groups and spaces
     */
    private array $order = [];

    /**
     * @var list<BlockRelationship>
     */
    private array $relationships = [];

    private ?string $currentGroupId = null;

    /**
     * @var array<string, true> the blocks a relationship declared, which a group of the same id replaces
     */
    private array $implicit = [];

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

    public function title(string $text): self
    {
        $this->title = new Title($text);

        return $this;
    }

    /**
     * Adds a block to the current row, in the current group if one is open.
     *
     * @param int $width the columns it spans, as Mermaid's `id:2`
     */
    public function block(string $id, ?string $label = null, int $width = 1): self
    {
        if (isset($this->nodes[$id]) || isset($this->groups[$id])) {
            throw new InvalidArgumentException(\sprintf('Duplicate block id "%s".', $id));
        }
        $this->nodes[$id] = new BlockNode($id, $label ?? $id, $this->currentGroupId, $width);

        if (null !== $this->currentGroupId) {
            $group = $this->groups[$this->currentGroupId];
            $group['nodeIds'][] = $id;
            $group['order'][] = $id;
            $this->groups[$this->currentGroupId] = $group;
        } else {
            $this->order[] = $id;
        }

        return $this;
    }

    /**
     * Leaves cells empty, as Mermaid's `space` and `space:2`.
     */
    public function space(int $width = 1): self
    {
        if ($width < 1) {
            throw new InvalidArgumentException(\sprintf('A space spans at least one column, got %d.', $width));
        }
        if (null !== $this->currentGroupId) {
            $group = $this->groups[$this->currentGroupId];
            $group['order'][] = $width;
            $this->groups[$this->currentGroupId] = $group;
        } else {
            $this->order[] = $width;
        }

        return $this;
    }

    /**
     * Sets the columns of the grid, or of the open group's: Mermaid's
     * `columns 3`. Without it, the blocks sit on one row, as in Mermaid.
     */
    public function columns(int $columns): self
    {
        if ($columns < 1) {
            throw new InvalidArgumentException(\sprintf('A block grid has at least one column, got %d.', $columns));
        }
        if (null !== $this->currentGroupId) {
            $group = $this->groups[$this->currentGroupId];
            $group['columns'] = $columns;
            $this->groups[$this->currentGroupId] = $group;
        } else {
            $this->columns = $columns;
        }

        return $this;
    }

    /**
     * Opens a group, as Mermaid's `block:id["Label"]:2`.
     *
     * @param int $width the columns it spans
     */
    public function beginGroup(string $id, ?string $label = null, int $width = 1): self
    {
        if (null !== $this->currentGroupId) {
            throw new InvalidArgumentException('Nested block groups are not supported yet.');
        }
        // A link written before the group made a block of its id: the group takes its place, as in Mermaid.
        if (isset($this->implicit[$id]) && null === $this->nodes[$id]->groupId) {
            unset($this->nodes[$id], $this->implicit[$id]);
            $this->order = array_values(array_filter($this->order, static fn (string|int $item): bool => $item !== $id));
        }
        if (isset($this->groups[$id]) || isset($this->nodes[$id])) {
            throw new InvalidArgumentException(\sprintf('Duplicate block group id "%s".', $id));
        }

        if ($width < 1) {
            throw new InvalidArgumentException(\sprintf('Block group "%s" must span at least one column, got %d.', $id, $width));
        }

        $this->groups[$id] = ['label' => $label ?? $id, 'nodeIds' => [], 'width' => $width, 'columns' => null, 'order' => []];
        $this->order[] = $id;
        $this->currentGroupId = $id;

        return $this;
    }

    public function endGroup(): self
    {
        if (null === $this->currentGroupId) {
            throw new InvalidArgumentException('Cannot end a block group before starting one.');
        }

        $this->currentGroupId = null;

        return $this;
    }

    public function relationship(string $from, string $to, ?string $label = null, FlowLine $line = FlowLine::Solid, ArrowHead $head = ArrowHead::Arrow): self
    {
        // A link may end at a group, as in Mermaid; any other id becomes a block.
        foreach ([$from, $to] as $id) {
            if (!isset($this->nodes[$id]) && !isset($this->groups[$id])) {
                $this->block($id);
                $this->implicit[$id] = true;
            }
        }

        $this->relationships[] = new BlockRelationship($from, $to, null !== $label ? new Label($label) : null, $line, $head);

        return $this;
    }

    /**
     * Defines a class: `classDef('warn', 'fill:#fde68a,stroke:#b45309')`.
     * Defined again, a class keeps its properties and takes the new ones on
     * top. A block diagram has no `default` class.
     */
    public function classDef(string $name, Style|string $style): self
    {
        $this->classDefs[$name] = self::merge($this->classDefs[$name] ?? null, $style);

        return $this;
    }

    /**
     * Gives a class to blocks; an id that names no block or group becomes a
     * block. The class given last wins, so a class given again moves to the
     * end.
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
     * Styles one block, on top of its classes: `style('A', 'fill:#f96')`.
     * Styled again, it takes the new style in place of the old, as in Mermaid.
     */
    public function style(string $id, Style|string $style): self
    {
        $this->declare($id);
        // Mermaid replaces a block's style, it does not add to it.
        $this->styles[$id] = \is_string($style) ? Style::fromMermaid($style) : $style;

        return $this;
    }

    /**
     * Builds the model and wraps it, ready to render: `->diagram()->toSvg()`.
     */
    public function diagram(): Diagram
    {
        return Diagram::of($this->build());
    }

    public function build(): BlockDiagram
    {
        if (null !== $this->currentGroupId) {
            throw new InvalidArgumentException(\sprintf('Block group "%s" is not closed.', $this->currentGroupId));
        }
        if ([] === $this->nodes) {
            throw new InvalidArgumentException('Block diagram must contain at least one block.');
        }

        $groups = [];
        foreach ($this->groups as $id => $group) {
            $groups[] = new BlockGroup($id, $group['label'], $this->nonEmptyNodeIds($id, $group['nodeIds']), $group['width'], $group['columns'], $group['order']);
        }

        return new BlockDiagram($this->nonEmptyNodes(), $groups, $this->relationships, $this->title, new StyleSheet($this->classDefs, $this->classes, $this->styles), $this->columns, $this->order);
    }

    private function declare(string $id): void
    {
        if (!isset($this->nodes[$id]) && !isset($this->groups[$id])) {
            $this->block($id);
        }
    }

    private static function merge(?Style $style, Style|string $more): Style
    {
        $more = \is_string($more) ? Style::fromMermaid($more) : $more;

        return null === $style ? $more : $style->with($more);
    }

    /**
     * @return non-empty-list<BlockNode>
     */
    private function nonEmptyNodes(): array
    {
        $nodes = array_values($this->nodes);
        if ([] === $nodes) {
            throw new InvalidArgumentException('Block diagram must contain at least one block.');
        }

        return $nodes;
    }

    /**
     * @param list<string> $nodeIds
     *
     * @return non-empty-list<string>
     */
    private function nonEmptyNodeIds(string $groupId, array $nodeIds): array
    {
        if ([] === $nodeIds) {
            throw new InvalidArgumentException(\sprintf('Block group "%s" must contain at least one block.', $groupId));
        }

        return array_values(array_unique($nodeIds));
    }
}
