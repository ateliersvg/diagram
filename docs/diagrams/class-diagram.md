---
order: 40
title: Class
---
# Class Diagrams

A class diagram is a set of named class boxes, each holding member rows, plus the directed relations between them.

<figure class="diagram-intro">
<picture>
<source media="(prefers-color-scheme: dark)" srcset="../images/class-diagram-dark.svg">
<img src="../images/class-diagram.svg" alt="A class diagram: Circle realizes the Shape interface; Order is composed of one or more OrderLine, which points to Product">
</picture>
<figcaption>The example below: a stereotype, members, a realization, a composition with multiplicities, and an association.</figcaption>
</figure>

- [Overview](#overview)
- [Format](#format)
- [Builder API](#builder-api)
- [Options](#options)
- [Themes](#themes)
- [Parse](#parse)
- [Debug](#debug)

## Overview

The model lives in `Atelier\Diagram\ClassDiagram\`: `ClassDiagram` (the class boxes, the relations, an optional title), `ClassBox` (`id`, its member rows, an optional stereotype), `ClassMember` (a single `text` row), and `ClassRelation` (`from`, `to`, optional label, `kind`, a multiplicity at each end). `ClassRelationKind` is the enum of UML relations. All model classes are immutable.

Reach for it to show the shape of a type model: the classes in a domain, the fields and operations on each, and how they reference one another. Use an [ER diagram](er-diagram.md) instead when you are modeling database entities and their keyed relationships rather than code-level types.

## Format

Class diagrams round-trip through the Mermaid `classDiagram` grammar:

<!-- example: ../examples/class-diagram.mmd -->
```mermaid
---
title: Shapes and orders
---
classDiagram
    class Shape {
        <<interface>>
        +area() float
    }
    class Circle {
        -float radius
        +area() float
    }
    Circle ..|> Shape
    Order "1" *-- "1..*" OrderLine : contains
    OrderLine --> Product
```

| Relation | Syntax | `ClassRelationKind` |
|---|---|---|
| Association | `A --> B` | `Association` |
| Inheritance | `A --\|> B` | `Inheritance` |
| Realization | `A ..\|> B` | `Realization` |
| Composition | `A --* B` | `Composition` |
| Aggregation | `A --o B` | `Aggregation` |
| Dependency | `A ..> B` | `Dependency` |
| Link | `A -- B`, `A .. B` | `Link`, `DashedLink` |

The marker may sit on either side: `Animal <\|-- Dog` and `Dog --\|> Animal` are the same relation, and the canonical output writes the marker on the target. Members come as `Class : member` rows or inside a `class X { }` block. A stereotype is `<<interface>> X`, or a `<<interface>>` line inside the block. Multiplicities are quoted beside each class. Class ids match `[A-Za-z_][A-Za-z0-9_]*`, and classes referenced by members or relations are auto-declared in first-use order. Namespaces, generics and notes are rejected, never skipped. Full grammar: [Mermaid support](../mermaid.md#class-diagram-subset).

## Builder API

`ClassDiagramBuilder` (or `Diagram::classDiagram()`, which returns it) is the one way to build the model:

<!-- example: ../examples/class-diagram.php -->
```php
use Atelier\Diagram\ClassDiagram\ClassRelationKind;
use Atelier\Diagram\Diagram;

$diagram = Diagram::classDiagram()
    ->title('Shapes and orders')
    ->class('Shape', 'interface')
    ->member('Shape', '+area() float')
    ->member('Circle', '-float radius')
    ->member('Circle', '+area() float')
    ->class('Order')
    ->class('OrderLine')
    ->class('Product')
    ->implements('Circle', 'Shape')
    ->relation('OrderLine', 'Order', 'contains', ClassRelationKind::Composition, '1..*', '1')
    ->relation('OrderLine', 'Product')
    ->diagram();
```

`$diagram->toSvg()` returns the SVG of the figure above, `$diagram->toMermaid()` its Mermaid source.

`class()`
: Declares a class. Repeating an id keeps the class and its members; an empty id throws.

  | Argument | Type | Description |
  |---|---|---|
  | `$id` | `string` | Class identifier. |
  | `$stereotype` | `?string` | Annotation shown above the name, e.g. `interface` or `abstract`. |

`member()`
: Appends a member row and auto-declares the class if unseen. Declaration order is the layout tie-breaker.

  | Argument | Type | Description |
  |---|---|---|
  | `$classId` | `string` | Owning class identifier. |
  | `$text` | `string` | Member row text. |

`relation()`
: Adds a relation and auto-declares unknown endpoints. The marker of the kind is drawn at the target.

  | Argument | Type | Description |
  |---|---|---|
  | `$from` | `string` | Source class identifier. |
  | `$to` | `string` | Target class identifier. |
  | `$label` | `?string` | Optional relation label. |
  | `$kind` | `ClassRelationKind` | `Association` by default. |
  | `$fromCardinality` | `?string` | Multiplicity at the source end, e.g. `1`. |
  | `$toCardinality` | `?string` | Multiplicity at the target end, e.g. `0..*`. |

`extends()` / `implements()`
: Shorthand for an `Inheritance` or `Realization` relation from the child to its parent.

  | Argument | Type | Description |
  |---|---|---|
  | `$child` / `$class` | `string` | The class that extends or implements. |
  | `$parent` / `$interface` | `string` | The class or interface it points at. |

`title()`
: Sets a title, serialized as a frontmatter block in Mermaid output.

`classDef()` / `addClass()` / `style()`
: Style classes as Mermaid's `classDef`, `class` and `style` do, on top of the theme. `addClass()` matches `cssClass`. The class defined last wins; the `default` class applies to every class. A style needs a `fill`, `stroke` or `color`, which Mermaid reads first.

  | Argument | Type | Description |
  |---|---|---|
  | `$name` / `$class` | `string` | Class name, a word. |
  | `$style` | `Style\|string` | Properties such as `'fill:#fee2e2,stroke:#b91c1c'`. |
  | `...$ids` / `$id` | `string` | Classes to style; an id that names none declares one. |

`diagram()`
: Builds the model and wraps it in a `Diagram`, ready for `toSvg()`, `saveSvg()` or `toMermaid()`.

`build()`
: Assembles the immutable `ClassDiagram` in declaration order.

## Options

| Setting | Default | Effect |
|---|---|---|
| `member(...)` | none | one row under the class name; a class with none renders as a bare titled box |
| `Theme::minNodeWidth` / `minNodeHeight` | `null` | floor for boxes, which otherwise fit their widest row |

- **Determinism**: layout is source-order based and deterministic; the same model always yields the same SVG.

`Layout\ClassDiagram\ClassDiagramLayoutEngine` ranks class boxes as Mermaid does: a parent sits above its children and a whole above its parts, and any other relation puts its source above its target. `Layout\Graph\GraphLayout` places them and routes relations as orthogonal paths that never cross a box, each on a port of its own; a self-association loops round the far side of its class. Inheritance and realization end in a hollow triangle, composition in a filled diamond, aggregation in a hollow one, dependency in an open arrowhead; realization, dependency and dashed links use a dashed line. Class names and member rows are bounded and wrapped, so long labels do not force unusable boxes. Relation labels are centered on the route, wrapped when needed, and drawn over a background halo so the edge stays readable.

## Themes

Class diagrams use `nodeFillColor` and `nodeStrokeColor` for the boxes and their row separators, `edgeColor` for relation edges and arrowheads, and `textColor` for class names and member rows.

A class can override the theme with `classDef`, `class` and `style`, read from a source or set on the builder: fill, stroke, stroke width, dashes, text colour and bold. See [Mermaid support](../mermaid.md#class-diagram-subset).

All presets apply (`Theme::default()`, `dark()`, `blueprint()`, `mono()`, `neutral()`), and a `Scene\BackgroundPattern` (as in `blueprint()`) sits behind the boxes. See [Theming](../theming.md).

<img src="../images/class-diagram-theme.svg" alt="The same class diagram in the blueprint preset">

Pass `Theme::blueprint()` to `toSvg()` for a deep navy canvas with thin cyan strokes.

## Parse

Header keyword: `classDiagram`.

```php
$diagram = Diagram::fromMermaid($source);        // throws ParseException
$result  = Diagram::tryFromMermaid($source);      // non-throwing ParseResult
```

`toMermaid()` / `toMarkdown()` serialize a built model back. Full grammar and round-trip rules: [Mermaid support](../mermaid.md#class-diagram-subset).

## Debug

On a rejected source, inspect `ParseResult::getDiagnostic()` (a `ParserDiagnostic` with a message, a stable `code`, and a source span) or catch `ParseException` (`getLineNumber()`, `getSourceLine()`). Render a code frame with `ParserDiagnosticFormatter`:

```php
$result = Diagram::tryFromMermaid($source);
if ($result->isFailure()) {
    echo \Atelier\Diagram\Parser\Support\ParserDiagnosticFormatter::format($result->getDiagnostic());
}
```

See [parser diagnostics](../mermaid.md#debugging).
