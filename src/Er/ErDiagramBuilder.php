<?php

declare(strict_types=1);

namespace Atelier\Diagram\Er;

use Atelier\Diagram\Diagram;
use Atelier\Diagram\Exception\InvalidArgumentException;
use Atelier\Diagram\Model\Label;
use Atelier\Diagram\Model\Style;
use Atelier\Diagram\Model\StyleSheet;
use Atelier\Diagram\Model\Title;

final class ErDiagramBuilder
{
    /**
     * @var array<string, list<ErAttribute>>
     */
    private array $attributes = [];

    /**
     * @var list<string>
     */
    private array $order = [];

    /**
     * @var list<ErRelationship>
     */
    private array $relationships = [];

    private ?Title $title = null;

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

    public function entity(string $id): self
    {
        $this->ensureEntity($id);

        return $this;
    }

    /**
     * @param list<string> $keys    key markers among PK, FK and UK
     * @param string|null  $comment free text kept with the attribute
     */
    public function attribute(string $entityId, string $type, string $name, array $keys = [], ?string $comment = null): self
    {
        $this->ensureEntity($entityId);
        $this->attributes[$entityId][] = new ErAttribute($type, $name, $keys, $comment);

        return $this;
    }

    /**
     * @param bool $identifying false draws the dashed line of a relationship where neither entity depends on the other
     */
    public function relationship(string $from, string|ErCardinality $fromCardinality, string $to, string|ErCardinality $toCardinality, ?string $label = null, bool $identifying = true): self
    {
        $this->ensureEntity($from);
        $this->ensureEntity($to);
        $this->relationships[] = new ErRelationship(
            $from,
            \is_string($fromCardinality) ? ErCardinality::fromToken($fromCardinality) : $fromCardinality,
            $to,
            \is_string($toCardinality) ? ErCardinality::fromToken($toCardinality) : $toCardinality,
            null !== $label ? new Label($label) : null,
            $identifying,
        );

        return $this;
    }

    public function title(string $title): self
    {
        $this->title = new Title($title);

        return $this;
    }

    /**
     * Defines a class: `classDef('warn', 'fill:#fde68a,stroke:#b45309')`.
     * The class named `default` applies to every entity. Defined again, a
     * class keeps its properties and takes the new ones on top.
     */
    public function classDef(string $name, Style|string $style): self
    {
        $this->classDefs[$name] = self::merge($this->classDefs[$name] ?? null, $style);

        return $this;
    }

    /**
     * Gives a class to entities; an id that names none becomes an entity.
     * The class given last wins, so a class given again moves to the end.
     */
    public function addClass(string $class, string ...$ids): self
    {
        foreach ($ids as $id) {
            $this->ensureEntity($id);
            $this->classes[$id] = [...array_values(array_diff($this->classes[$id] ?? [], [$class])), $class];
        }

        return $this;
    }

    /**
     * Styles one entity, on top of its classes: `style('ORDER', 'fill:#f96')`.
     * Styled again, it keeps its properties and takes the new ones on top.
     */
    public function style(string $id, Style|string $style): self
    {
        $this->ensureEntity($id);
        $this->styles[$id] = self::merge($this->styles[$id] ?? null, $style);

        return $this;
    }

    public function build(): ErDiagram
    {
        $entities = [];
        foreach ($this->order as $id) {
            $entities[] = new ErEntity($id, $this->attributes[$id] ?? []);
        }

        return new ErDiagram($entities, $this->relationships, $this->title, new StyleSheet($this->classDefs, $this->classes, $this->styles));
    }

    /**
     * Builds the model and wraps it, ready to render: `->diagram()->toSvg()`.
     */
    public function diagram(): Diagram
    {
        return Diagram::of($this->build());
    }

    private static function merge(?Style $style, Style|string $more): Style
    {
        $more = \is_string($more) ? Style::fromMermaid($more) : $more;

        return null === $style ? $more : $style->with($more);
    }

    private function ensureEntity(string $id): void
    {
        if ('' === trim($id)) {
            throw new InvalidArgumentException('ER entity id must be non-empty.');
        }

        if (!isset($this->attributes[$id])) {
            $this->attributes[$id] = [];
            $this->order[] = $id;
        }
    }
}
