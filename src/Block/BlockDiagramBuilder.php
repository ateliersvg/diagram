<?php

declare(strict_types=1);

namespace Atelier\Diagram\Block;

use Atelier\Diagram\Diagram;
use Atelier\Diagram\Exception\InvalidArgumentException;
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
     * @var array<string, array{label: string, nodeIds: list<string>}>
     */
    private array $groups = [];

    /**
     * @var list<BlockRelationship>
     */
    private array $relationships = [];

    private ?string $currentGroupId = null;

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

    public function block(string $id, ?string $label = null): self
    {
        if (isset($this->nodes[$id])) {
            throw new InvalidArgumentException(\sprintf('Duplicate block id "%s".', $id));
        }
        $this->nodes[$id] = new BlockNode($id, $label ?? $id, $this->currentGroupId);

        if (null !== $this->currentGroupId) {
            $this->groups[$this->currentGroupId]['nodeIds'][] = $id;
        }

        return $this;
    }

    public function beginGroup(string $id, ?string $label = null): self
    {
        if (null !== $this->currentGroupId) {
            throw new InvalidArgumentException('Nested block groups are not supported yet.');
        }
        if (isset($this->groups[$id])) {
            throw new InvalidArgumentException(\sprintf('Duplicate block group id "%s".', $id));
        }

        $this->groups[$id] = ['label' => $label ?? $id, 'nodeIds' => []];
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

    public function relationship(string $from, string $to, ?string $label = null): self
    {
        if (!isset($this->nodes[$from])) {
            $this->block($from);
        }
        if (!isset($this->nodes[$to])) {
            $this->block($to);
        }

        $this->relationships[] = new BlockRelationship($from, $to, null !== $label ? new Label($label) : null);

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
            $groups[] = new BlockGroup($id, $group['label'], $this->nonEmptyNodeIds($id, $group['nodeIds']));
        }

        return new BlockDiagram($this->nonEmptyNodes(), $groups, $this->relationships, $this->title, new StyleSheet($this->classDefs, $this->classes, $this->styles));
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
