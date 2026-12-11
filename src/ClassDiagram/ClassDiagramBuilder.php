<?php

declare(strict_types=1);

namespace Atelier\Diagram\ClassDiagram;

use Atelier\Diagram\Diagram;
use Atelier\Diagram\Exception\InvalidArgumentException;
use Atelier\Diagram\Model\Label;
use Atelier\Diagram\Model\Title;

final class ClassDiagramBuilder
{
    /**
     * @var array<string, list<ClassMember>>
     */
    private array $members = [];

    /**
     * @var list<string>
     */
    private array $order = [];

    /**
     * @var list<ClassRelation>
     */
    private array $relations = [];

    /**
     * @var array<string, string>
     */
    private array $stereotypes = [];

    private ?Title $title = null;

    public function title(string $title): self
    {
        $this->title = new Title($title);

        return $this;
    }

    /**
     * @param string|null $stereotype annotation shown above the name, e.g. `interface` or `abstract`
     */
    public function class(string $id, ?string $stereotype = null): self
    {
        $this->ensureClass($id);
        if (null !== $stereotype) {
            if ('' === trim($stereotype)) {
                throw new InvalidArgumentException(\sprintf('Stereotype of class "%s" must be non-empty.', $id));
            }
            $this->stereotypes[$id] = $stereotype;
        }

        return $this;
    }

    public function member(string $classId, string $text): self
    {
        $this->ensureClass($classId);
        $this->members[$classId][] = new ClassMember($text);

        return $this;
    }

    /**
     * @param string|null $fromCardinality multiplicity at the source end, e.g. `1`
     * @param string|null $toCardinality   multiplicity at the target end, e.g. `0..*`
     */
    public function relation(string $from, string $to, ?string $label = null, ClassRelationKind $kind = ClassRelationKind::Association, ?string $fromCardinality = null, ?string $toCardinality = null): self
    {
        $this->ensureClass($from);
        $this->ensureClass($to);
        $this->relations[] = new ClassRelation($from, $to, null !== $label ? new Label($label) : null, $kind, $fromCardinality, $toCardinality);

        return $this;
    }

    public function extends(string $child, string $parent): self
    {
        return $this->relation($child, $parent, kind: ClassRelationKind::Inheritance);
    }

    public function implements(string $class, string $interface): self
    {
        return $this->relation($class, $interface, kind: ClassRelationKind::Realization);
    }

    public function build(): ClassDiagram
    {
        $classes = [];
        foreach ($this->order as $id) {
            $classes[] = new ClassBox($id, $this->members[$id] ?? [], $this->stereotypes[$id] ?? null);
        }

        return new ClassDiagram($classes, $this->relations, $this->title);
    }

    /**
     * Builds the model and wraps it, ready to render: `->diagram()->toSvg()`.
     */
    public function diagram(): Diagram
    {
        return Diagram::of($this->build());
    }

    private function ensureClass(string $id): void
    {
        if ('' === trim($id)) {
            throw new InvalidArgumentException('Class id must be non-empty.');
        }

        if (!isset($this->members[$id])) {
            $this->members[$id] = [];
            $this->order[] = $id;
        }
    }
}
