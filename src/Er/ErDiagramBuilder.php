<?php

declare(strict_types=1);

namespace Atelier\Diagram\Er;

use Atelier\Diagram\Diagram;
use Atelier\Diagram\Exception\InvalidArgumentException;
use Atelier\Diagram\Model\Label;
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

    public function build(): ErDiagram
    {
        $entities = [];
        foreach ($this->order as $id) {
            $entities[] = new ErEntity($id, $this->attributes[$id] ?? []);
        }

        return new ErDiagram($entities, $this->relationships, $this->title);
    }

    /**
     * Builds the model and wraps it, ready to render: `->diagram()->toSvg()`.
     */
    public function diagram(): Diagram
    {
        return Diagram::of($this->build());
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
