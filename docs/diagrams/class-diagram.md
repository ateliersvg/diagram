---
order: 40
title: Class
description: Classes with members and stereotypes, joined by UML relations with multiplicities. Mermaid classDiagram syntax, PHP builder, styles, layout, themes and errors.
---
# Class diagrams

A class diagram is a set of named class boxes, each holding member rows, plus the directed relations between them.

<figure class="diagram-intro">
<picture>
<source media="(prefers-color-scheme: dark)" srcset="../images/class-diagram-dark.svg">
<img src="../images/class-diagram.svg" alt="A class diagram: Circle realizes the Shape interface; Order is composed of one or more OrderLine, which points to Product">
</picture>
<figcaption>The example below: a stereotype, members, a realization, a composition with multiplicities, and an association.</figcaption>
</figure>

- [When to use](#when-to-use)
- [Example](#example)
- [Mermaid syntax](#mermaid-syntax)
- [Builder API](#builder-api)
- [Styling](#styling)
- [Layout and options](#layout-and-options)
- [Themes](#themes)
- [Round-trip](#round-trip)
- [Errors](#errors)
- [Model](#model)

## When to use

Use a class diagram for a type model: the classes of a domain, the fields and operations of each, and how they inherit from, contain or use one another.

Use an [ER diagram](er-diagram.md) instead when you model stored data: entities, keyed attributes and the cardinality of each relationship.

## Example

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

The same diagram, built in PHP:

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

Render either one with `$diagram->toSvg()`, or `Diagram::fromMermaid($source)->toSvg()` for the Mermaid text. Both give the figure above.

## Mermaid syntax

Header: `classDiagram`.

| Statement | Meaning |
|---|---|
| `class User` | class |
| `class User {` ... `}` | class with one member per line |
| `User : +id int` | member row; declares the class if needed |
| `<<interface>> User` | stereotype; also a `<<interface>>` line inside the class block |
| `User --> Order` | association; declares both classes if needed |
| `Dog --\|> Animal` / `Animal <\|-- Dog` | inheritance |
| `Circle ..\|> Shape` / `Shape <\|.. Circle` | realization |
| `OrderLine --* Order` / `Order *-- OrderLine` | composition |
| `Player --o Team` / `Team o-- Player` | aggregation |
| `Order ..> Clock` / `Clock <.. Order` | dependency |
| `A -- B` / `A .. B` | solid and dashed link |
| `Order "1" --> "0..*" Item : holds` | multiplicities and a label |
| `classDef`, `cssClass`, `class User:::name`, `style` | styles, see [Styling](#styling) |

- Class ids match `[A-Za-z_][A-Za-z0-9_]*`.
- A relation marker may sit on either side: `Animal <|-- Dog` and `Dog --|> Animal` are one relation.
- A member is kept as written. Visibility, type and parentheses are text; so is `~T~` in a member (`+List~int~ items`).
- A class declared twice keeps its members: a second block adds rows.
- `<br>` breaks a relation label. A member keeps `<br>` as text. See [line breaks](../reference/mermaid.md#line-breaks).
- A statement takes no `;`.

**Not supported.** Mermaid's documentation has 38 class diagram examples: 20 read as written, 3 read in lenient mode, 15 are rejected.

| Mermaid feature | Here | Write instead |
|---|---|---|
| `note "…"`, `note for Duck "…"` | rejected | a `%%` comment |
| `namespace Shapes {` ... `}` | rejected | the classes at the top level |
| `class Square~Shape~`, `A~T~ --> B` (generic classes) | rejected | `class Square` |
| `class Animal["Animal with a label"]`, ``class `Animal Class!` `` | rejected | an id: `class Animal` |
| `class Shape <<interface>>` | rejected | `<<interface>> Shape` |
| `Animal <\|--\|> Zebra` (two-way relation) | rejected | two relations |
| `bar ()-- foo`, `foo --() bar` (lollipop interface) | rejected | `foo ..\|> bar` |
| `direction RL` | rejected | nothing: parents sit above their children |
| `title Shapes` in the body | rejected | a frontmatter `title:` |
| `classDiagram-v2` | rejected | `classDiagram` |
| `click`, `link`, `callback` | dropped when lenient | leave it out |
| a style statement Mermaid would draw otherwise | dropped when lenient | see [Styling](#styling) |
| `look`, `layout` in the frontmatter | ignored, with a warning | nothing: this package lays the diagram out |

## Builder API

`Diagram::classDiagram()` returns a `ClassDiagramBuilder`. Its methods return the builder, except `diagram()` and `build()`.

`class()`
: Declares a class. Declared again, a class keeps its members, and takes the new stereotype when one is given.

  | Argument | Type | Description |
  |---|---|---|
  | `$id` | `string` | Class id; an empty one throws. |
  | `$stereotype` | `?string` | Stereotype drawn above the name, such as `interface`. |

`member()`
: Adds a member row, and declares the class if needed.

  | Argument | Type | Description |
  |---|---|---|
  | `$classId` | `string` | Class id. |
  | `$text` | `string` | Row text, kept as written; an empty one throws. |

`relation()`
: Adds a relation, and declares both classes if needed. The marker of the kind sits on `$to`.

  | Argument | Type | Description |
  |---|---|---|
  | `$from` | `string` | Source class id. |
  | `$to` | `string` | Target class id. |
  | `$label` | `?string` | Label. |
  | `$kind` | `ClassRelationKind` | `Association` by default; `Inheritance`, `Realization`, `Composition`, `Aggregation`, `Dependency`, `Link` or `DashedLink`. |
  | `$fromCardinality` | `?string` | Multiplicity at the source end, such as `1..*`. |
  | `$toCardinality` | `?string` | Multiplicity at the target end, such as `1`. |

`extends()`
: Adds an `Inheritance` relation, as `Dog --|> Animal`.

  | Argument | Type | Description |
  |---|---|---|
  | `$child` | `string` | The class that inherits. |
  | `$parent` | `string` | Its parent. |

`implements()`
: Adds a `Realization` relation, as `Circle ..|> Shape`.

  | Argument | Type | Description |
  |---|---|---|
  | `$class` | `string` | The class that implements. |
  | `$interface` | `string` | The interface. |

`classDef()`
: Defines a style class, as `classDef`. The class `default` applies to every class. Defined again, a class keeps its properties and takes the new ones on top. A name found inside another class name throws, as `hot` in `hotter`.

  | Argument | Type | Description |
  |---|---|---|
  | `$name` | `string` | Class name. |
  | `$style` | `Style` or `string` | A `Model\Style`, or Mermaid's form: `'fill:#fee2e2,stroke:#b91c1c'`. A string that does not start with `fill`, `stroke` or `color` throws. |

`addClass()`
: Gives a style class to classes, as `cssClass`, and declares them if needed.

  | Argument | Type | Description |
  |---|---|---|
  | `$class` | `string` | Style class name. |
  | `...$ids` | `string` | Class ids. |

`style()`
: Styles one class on top of its style classes, as `style`, and declares it if needed.

  | Argument | Type | Description |
  |---|---|---|
  | `$id` | `string` | Class id. |
  | `$style` | `Style` or `string` | The style. |

`title()`
: Sets the title, drawn above the diagram and written as frontmatter.

  | Argument | Type | Description |
  |---|---|---|
  | `$title` | `string` | Title; a blank one throws. |

`diagram()`
: Builds the model and wraps it in a `Diagram`, ready for `toSvg()`, `saveSvg()` or `toMermaid()`.

`build()`
: Returns the immutable `ClassDiagram`, classes in the order they were first named. A diagram without a class throws.

## Styling

A class diagram reads Mermaid's `classDef`, `cssClass`, `class …:::name` and `style`, and draws them:

```mermaid
classDiagram
    class Order
    class Invoice
    Order --> Invoice
    cssClass "Order" hot
    classDef hot fill:#fee2e2,stroke:#b91c1c
    style Invoice stroke:#b91c1c,stroke-width:2px
```

The builder has the same statements: `classDef()`, `addClass()` and `style()`.

```php
use Atelier\Diagram\Diagram;

$diagram = Diagram::classDiagram()
    ->relation('Order', 'Invoice')
    ->classDef('hot', 'fill:#fee2e2,stroke:#b91c1c')
    ->addClass('hot', 'Order')
    ->style('Invoice', 'stroke:#b91c1c,stroke-width:2px')
    ->diagram();
```

Accepted:

- A style takes the properties of a [flowchart](flowchart.md#styling): `fill`, `stroke`, `stroke-width`, `stroke-dasharray`, `color` and `font-weight`.
- `classDef a,b …` defines two style classes; `classDef default …` styles every class.
- `cssClass "Order,Item" hot` and `class Order:::hot` (also on a block, `class Order:::hot {`) give a style class.
- A class takes its style classes in the order they were defined, so the one defined last wins, then its own `style`.

Rejected, because Mermaid would draw it otherwise. Each one only changes the look, so lenient mode drops it with a warning:

- A `cssClass` or `style` above the declaration of its class: Mermaid styles only the classes it has read.
- A `cssClass` or `:::` below its `classDef`: Mermaid styles only the classes given the style class above it.
- A class declared below `classDef default`.
- A `classDef` defined again below another `classDef`, or below a `style` it would override.
- A `classDef` name found inside another class name or inside `default`: Mermaid matches `hot` in `hotter`, and `de` or `a` in `default`.
- A style whose first property holds a hyphen: Mermaid's class grammar cannot read it. Start with `fill`, `stroke` or `color`.

[Styling](../guides/styling.md) compares the style statements of every type.

## Layout and options

| Setting | Default | Effect |
|---|---|---|
| `title()` / frontmatter `title:` | none | title above the diagram |
| `member()` / member rows | none | one row each under the name; a class without members has one empty row |
| `Theme::$spacingUnit` | per preset | box width from `16` to `30 * spacingUnit`; a longer name or member wraps |

There is no direction: a class diagram runs top to bottom.

How it is drawn (`Layout\ClassDiagram\ClassDiagramLayoutEngine`):

- Classes are ranked as in Mermaid: a parent above its children and a whole above its parts; any other relation puts its source above its target. `Layout\Graph\GraphLayout` places them and routes every relation as an orthogonal path around the boxes; a relation to its own class loops round the far side.
- Inheritance and realization end in a hollow triangle, composition in a filled diamond, aggregation in a hollow one, association in an arrowhead and dependency in an open one. Realization, dependency and `..` links are dashed.
- Multiplicities sit beside each end. A relation label sits on a halo of the background, clear of the boxes, the other relations and the multiplicities.

## Themes

| Theme field | Used for |
|---|---|
| `nodeFillColor`, `nodeStrokeColor` | class boxes and the line under the name |
| `edgeColor` | relations and their markers |
| `textColor` | class names, members, labels and multiplicities |
| `mutedTextColor` | stereotypes |
| `backgroundColor` | hollow markers and the halo behind labels |
| `fontFamily`, `fontSize`, `spacingUnit`, `strokeWidth` | text, gaps and lines |

`Theme::blueprint()` on the example: a navy grid, white outlines and a monospace font. The halo behind `contains` hides the grid lines under it.

<img src="../images/gallery/class-diagram-blueprint.svg" alt="The shapes and orders class diagram in the blueprint preset: white outlines and monospace text on a navy grid">

See [Theming](../guides/theming.md).

## Round-trip

`$diagram->toMermaid()` on the example writes:

```mermaid
---
title: Shapes and orders
---
classDiagram
    class Shape
    <<interface>> Shape
    Shape : +area() float
    class Circle
    Circle : -float radius
    Circle : +area() float
    class Order
    class OrderLine
    class Product
    Circle ..|> Shape
    OrderLine "1..*" --* "1" Order : contains
    OrderLine --> Product
```

- Each class comes first, in the order it was first named: `class X`, its stereotype, then one `X : member` line per member. Then the relations, then the `cssClass`, `classDef` and `style` lines.
- A class block becomes member lines. A marker on the left moves to the right and the ends swap: `Order "1" *-- "1..*" OrderLine` becomes `OrderLine "1..*" --* "1" Order`.
- `class Order:::hot` becomes `cssClass "Order" hot`; `<br>` in a relation label becomes `<br/>`.
- What lenient mode drops is lost, and so are `look` and `layout`.
- `toMermaid()` rejects a model it cannot write: a class id that is not an id, a member that holds a line break.

## Errors

| You write | Message | Write instead |
|---|---|---|
| `note for Duck "can fly"` | `Unsupported class diagram syntax` | a `%%` comment |
| `class Square~Shape~` | `Unsupported class diagram syntax` | `class Square` |
| `namespace Shapes {` | `Unsupported class diagram syntax` | the classes at the top level |
| `classDef hot fill:#fee2e2` above `cssClass "Order" hot` | `Style class "hot" is given below its classDef: Mermaid styles only the classes given it above; it only changes the look: parse with strict: false to drop it` | `cssClass` above `classDef` |
| `classDef hot stroke-width:2px,fill:#fee2e2` | `Mermaid's class diagram grammar reads no hyphen in the first property: write fill, stroke or color first; it only changes the look: parse with strict: false to drop it` | `classDef hot fill:#fee2e2,stroke-width:2px` |

The table quotes the diagnostic's message; `ParseException::getMessage()` adds the place, as in ` at line 2: "namespace Shapes {"`. Every message carries a code, such as `parser.unsupported_syntax`. See [parser diagnostics](../reference/mermaid.md#diagnostics).

[Troubleshooting](../guides/troubleshooting.md) lists the common errors of every type, and their fixes.

## Model

`Atelier\Diagram\ClassDiagram\`, all `final readonly`:

- `ClassDiagram`: `classes` (at least one), `relations`, `title` (`Model\Title`), `styles` (`Model\StyleSheet`).
- `ClassBox`: `id`, `members`, `stereotype`.
- `ClassMember`: `text`, as written.
- `ClassRelation`: `from`, `to`, `label` (`Model\Label`), `kind` (`ClassRelationKind`), `fromCardinality`, `toCardinality`.
- `ClassRelationKind`: an enum whose values are the tokens, marker on the target: `Association` (`-->`), `Inheritance` (`--|>`), `Realization` (`..|>`), `Composition` (`--*`), `Aggregation` (`--o`), `Dependency` (`..>`), `Link` (`--`), `DashedLink` (`..`).
