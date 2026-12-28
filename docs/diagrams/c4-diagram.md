---
metaTitle: 'SVG C4 diagram in PHP'
order: 150
title: C4
description: People, systems, containers and components in boundaries, joined by relationships with a technology. Mermaid C4 syntax, PHP builder, layout, themes and errors.
---
# C4 diagrams

A C4 diagram models software architecture as people, systems, containers, and components, grouped into boundaries and joined by directed relationships.

<figure class="diagram-intro">
<picture>
<source media="(prefers-color-scheme: dark)" srcset="../images/c4-diagram-dark.svg">
<img src="../images/c4-diagram.svg" alt="A C4 container diagram: a Buyer uses the Web App inside the Shop Platform boundary, which calls the API, which reads and writes the Orders DB; the Buyer also pays through Stripe, an external system">
</picture>
<figcaption>The example below: a person, a system boundary with three containers, an external system, and relationships with a technology.</figcaption>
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

Use a C4 diagram to document a system in the C4 style: who uses it, which systems it talks to, and how it splits into containers and components.

Use an [architecture diagram](architecture-diagram.md) instead for services and groups drawn with icons, and a [flowchart](flowchart.md) for the steps of a process.

## Example

Building in PHP? Skip to [Builder API](#builder-api).

<!-- example: ../examples/c4-diagram.mmd -->
```mermaid
C4Container
    title Shop platform
    Person(buyer, "Buyer", "Places and tracks orders")
    System_Boundary(shop, "Shop Platform") {
        Container(web, "Web App", "Symfony", "Checkout UI")
        Container(api, "API", "PHP", "Order orchestration")
        ContainerDb(db, "Orders DB", "PostgreSQL", "Order state")
    }
    System_Ext(stripe, "Stripe", "Payment provider")
    Rel(buyer, web, "orders", "HTTPS")
    Rel(web, api, "calls", "JSON")
    Rel(api, db, "reads and writes")
    Rel(buyer, stripe, "pays", "HTTPS")
```

The same diagram, built in PHP:

<!-- example: ../examples/c4-diagram.php -->
```php
use Atelier\Diagram\Diagram;

$diagram = Diagram::c4()
    ->containerView()
    ->title('Shop platform')
    ->person('buyer', 'Buyer', 'Places and tracks orders')
    ->boundary('shop', 'Shop Platform')
        ->container('web', 'Web App', 'Symfony', 'Checkout UI')
        ->container('api', 'API', 'PHP', 'Order orchestration')
        ->database('db', 'Orders DB', 'PostgreSQL', 'Order state')
    ->endBoundary()
    ->externalSystem('stripe', 'Stripe', 'Payment provider')
    ->relationship('buyer', 'web', 'orders', 'HTTPS')
    ->relationship('web', 'api', 'calls', 'JSON')
    ->relationship('api', 'db', 'reads and writes')
    ->relationship('buyer', 'stripe', 'pays', 'HTTPS')
    ->diagram();
```

Render either one with `$diagram->toSvg()`, or `Diagram::fromMermaid($source)->toSvg()` for the Mermaid text. Both give the figure above.

## Mermaid syntax

Header: `C4Context`, `C4Container` or `C4Component`.

| Statement | Meaning |
|---|---|
| `title Shop platform` | title |
| `Person(buyer, "Buyer", "Places orders")` / `Person_Ext(…)` | person, external person; the description is optional |
| `System(shop, "Shop")` / `System_Ext(…)` | software system, external system; the description is optional |
| `Container(web, "Web App", "Symfony", "Checkout UI")` / `Container_Ext(…)` / `ContainerDb(…)` | container, external container, container database; the technology and description are optional |
| `Component(api, "Orders", "PHP")` / `Component_Ext(…)` / `ComponentDb(…)` | component, external component, component database; the same arguments |
| `System_Boundary(shop, "Shop") {` ... `}` | boundary; also `Container_Boundary` and `Boundary` |
| `Rel(web, api, "calls", "HTTPS")` | relationship; the technology is optional |

- Element and boundary ids match `[A-Za-z_][A-Za-z0-9_]*`. An id is used once.
- Text arguments are in double quotes, or bare. They hold no double quote: Mermaid ends a text at its next one. An empty optional argument, `""`, is none.
- `$sprite="…"`, `$tags="…"` and `$link="…"` may stand anywhere after the required arguments of an element (id and label), a relationship (from, to and label) or a boundary. As in Mermaid, each takes the slot of an argument: in `Container(a, "A", $tags="x", "UI")`, `UI` fills the description slot. Given twice, the last one counts. They are kept and written back, and not drawn. Mermaid draws an element whose sprite or tag names a shape (`database`, `queue`, `component`…) in that shape; a parse warns when that shape is not the one of the macro.
- Boundaries do not nest: `{` ends the boundary line, `}` stands alone.
- A relationship names elements declared above it.
- A frontmatter `title:` is read as the title.
- `<br>` breaks a label, technology or description, as in Mermaid, and the shape grows to hold the lines. See [line breaks](../reference/mermaid.md#line-breaks).
- A statement takes no `;`.

**Not supported.** Mermaid's documentation has 6 C4 examples, and all 6 are rejected.

| Mermaid feature | Here | Write instead |
|---|---|---|
| `C4Dynamic`, `C4Deployment` | rejected | `C4Container` |
| `Enterprise_Boundary(…) {` | rejected | `System_Boundary(…) {` or `Boundary(…) {` |
| a boundary inside a boundary | rejected | one level of boundaries |
| `Rel_Back`, `Rel_U`, `Rel_D`, `Rel_L`, `Rel_R`, `BiRel` | rejected | `Rel` (for `Rel_Back`, swap the ends) |
| `SystemDb`, `SystemQueue`, `ContainerQueue` and the other macros not listed above | rejected | a macro of the table above |
| `$descr=`, `$techn=` and the other attributes but `$sprite`, `$tags`, `$link` | rejected | the description or technology as an argument |
| `$sprite` or `$tags` naming a shape | kept, not drawn; the parse warns | the macro of that shape, such as `ContainerDb` |
| `AddElementTag`, `AddRelTag` | rejected, also when lenient | leave them out |
| `UpdateElementStyle`, `UpdateRelStyle`, `UpdateLayoutConfig` and the other `Update*()` macros | dropped when lenient | a Theme |

## Builder API

`Diagram::c4()` returns a `C4DiagramBuilder`. Its methods return the builder, except `diagram()` and `build()`.

`person()` / `externalPerson()`
: Declares a person, as `Person` / `Person_Ext`. An id used twice throws.

  | Argument | Type | Description |
  |---|---|---|
  | `$id` | `string` | Element id. |
  | `$label` | `?string` | Label; the id by default. |
  | `$description` | `?string` | Description. |
  | `$boundaryId` | `?string` | A declared boundary; the open boundary by default. An unknown one throws. |

`system()` / `externalSystem()`
: Declares a software system, as `System` / `System_Ext`. Same arguments as `person()`.

`container()` / `externalContainer()` / `database()`
: Declares a container, as `Container` / `Container_Ext` / `ContainerDb`.

  | Argument | Type | Description |
  |---|---|---|
  | `$id` | `string` | Element id. |
  | `$label` | `?string` | Label; the id by default. |
  | `$technology` | `?string` | Technology. |
  | `$description` | `?string` | Description. |
  | `$boundaryId` | `?string` | A declared boundary; the open boundary by default. |

`component()` / `externalComponent()` / `componentDatabase()`
: Declares a component, as `Component` / `Component_Ext` / `ComponentDb`. Same arguments as `container()`.

`element()`
: Declares an element of any kind: the form behind the methods above.

  | Argument | Type | Description |
  |---|---|---|
  | `$kind` | `C4ElementKind` | Kind, such as `C4ElementKind::ContainerDatabase`. |
  | `$id` | `string` | Element id. |
  | `$label` | `?string` | Label; the id by default. |
  | `$technology` | `?string` | Technology. |
  | `$description` | `?string` | Description. |
  | `$boundaryId` | `?string` | A declared boundary; the open boundary by default. |
  | `$attributes` | `C4Attributes` | `$sprite`, `$tags` and `$link`, kept and written back; none by default. |

`relationship()`
: Adds a relationship. Both elements must be declared already, or it throws.

  | Argument | Type | Description |
  |---|---|---|
  | `$from` | `string` | Source element id. |
  | `$to` | `string` | Target element id. |
  | `$label` | `string` | Label; an empty one throws. |
  | `$technology` | `?string` | Technology. |
  | `$attributes` | `C4Attributes` | As for `element()`. |

`boundary()`
: Declares a boundary and opens it: the elements declared next go inside, until `endBoundary()`. Boundaries do not nest: opening one while another is open moves to the new one. An id used twice throws.

  | Argument | Type | Description |
  |---|---|---|
  | `$id` | `string` | Boundary id. |
  | `$label` | `?string` | Label; the id by default. |
  | `$kind` | `C4BoundaryKind` | `System` by default (`System_Boundary`), `Container` (`Container_Boundary`) or `Generic` (`Boundary`). |
  | `$attributes` | `C4Attributes` | As for `element()`. |

`endBoundary()`
: Closes the open boundary. Without one, it throws.

`view()`
: Sets the view level, written as the header.

  | Argument | Type | Description |
  |---|---|---|
  | `$view` | `C4View` | `Context` by default, `Container` or `Component`. |

`contextView()` / `containerView()` / `componentView()`
: Shorthands for `view()`.

`title()`
: Sets the title, drawn above the diagram and written as a `title` line.

  | Argument | Type | Description |
  |---|---|---|
  | `$text` | `string` | Title; an empty one throws. |

`diagram()`
: Builds the model and wraps it in a `Diagram`, ready for `toSvg()`, `saveSvg()` or `toMermaid()`.

`build()`
: Returns the immutable `C4Diagram`. A diagram without an element throws.

## Styling

No style statements: use a [theme](../guides/theming.md). Strict mode rejects the `Update*()` macros; lenient mode drops them with a warning.

[Styling](../guides/styling.md) compares the style statements of every type.

## Layout and options

| Setting | Default | Effect |
|---|---|---|
| `view()` / the header | `C4View::Context` | the header written; the drawing is the same |
| `title()` / `title` | none | title above the diagram |
| `boundary()` / `System_Boundary` | none | a dashed frame around its elements |

There is no direction: relationships run top to bottom.

How it is drawn (`Layout\C4\C4LayoutEngine`):

- Elements are ranked along the relationships, persons first, and placed by `Layout\Graph\GraphLayout`, which keeps a boundary's elements together and routes every relationship as an orthogonal arrow around the boxes.
- An element is a box with up to three lines: its kind in brackets, with the technology of a container or component (`[Container: Symfony]`), its label in bold, and its description. The box widens to fit the longest line. A boundary is a dashed frame whose header holds the label and the type: `[SYSTEM]`, `[CONTAINER]` or `[system]`. An arrow crosses the header through a gap in its band, and the title keeps clear of it.
- A relationship label reads `label / technology`, on a halo: the background outside boundaries, the boundary's fill inside one. Labels keep off the elements, the boundary titles and frames, and the other relationships.

## Themes

| Theme field | Used for |
|---|---|
| `accentColors[0]` | outlines of persons, systems, containers and components, and their fill: the colour at 15% opacity when it is a 6-digit hex, `nodeFillColor` otherwise; boundary frames and header bands |
| `accentColors[3]` | databases, the same way |
| `nodeFillColor`, `mutedTextColor` | external elements: the fill and the dashed outline |
| `nodeFillColor` | boundary panels |
| `nodeStrokeColor` | the line under a boundary's header |
| `edgeColor` | relationship arrows |
| `textColor` | labels and relationship labels |
| `mutedTextColor` | kind lines, descriptions and boundary types |
| `backgroundColor` | the canvas and the halo behind labels outside boundaries |
| `fontFamily`, `fontSize`, `spacingUnit`, `strokeWidth` | text, gaps and lines |

An index past the end of `accentColors` wraps round.

`Theme::neutral()` on the example: warm paper, rust outlines for the buyer and the containers, a plum database, and a grey dashed outline for Stripe. The `orders / HTTPS` arrow enters the boundary through a gap in its header, beside the title.

<img src="../images/gallery/c4-diagram-neutral.svg" alt="The shop platform C4 view in the neutral preset: rust and plum boxes on warm paper, the boundary dashed">

See [Theming](../guides/theming.md).

## Round-trip

`$diagram->toMermaid()` on the example writes:

```mermaid
C4Container
    title Shop platform
    System_Boundary(shop, "Shop Platform") {
        Container(web, "Web App", "Symfony", "Checkout UI")
        Container(api, "API", "PHP", "Order orchestration")
        ContainerDb(db, "Orders DB", "PostgreSQL", "Order state")
    }
    Person(buyer, "Buyer", "Places and tracks orders")
    System_Ext(stripe, "Stripe", "Payment provider")
    Rel(buyer, web, "orders", "HTTPS")
    Rel(web, api, "calls", "JSON")
    Rel(api, db, "reads and writes")
    Rel(buyer, stripe, "pays", "HTTPS")
```

- The boundaries come first, each with its elements, then the elements outside any boundary, then the relationships. Here `Person(buyer, …)` moves below the boundary.
- Every text argument is quoted, and `$sprite`, `$tags`, `$link` follow the other arguments. A frontmatter title becomes a `title` line.
- What lenient mode drops is lost.
- `toMermaid()` rejects a model it cannot write: an id that is not an id, a text that holds a double quote (a line break is written as `<br/>`).

## Errors

| You write | Message | Write instead |
|---|---|---|
| `Enterprise_Boundary(corp, "Corp") {` | `Unsupported C4 diagram syntax` | `System_Boundary(corp, "Corp") {` |
| a `System_Boundary` inside another | `Nested C4 boundaries are not supported` | one level of boundaries |
| `Container(web, "Web App", "Symfony", "Checkout UI", "v1")` | `Invalid C4 element argument count` | `Container(web, "Web App", "Symfony", "Checkout UI", $tags="v1")` |
| `Person(buyer, "Buyer", $descr="Places orders")` | `Unsupported C4 attribute "$descr"; this package reads $sprite, $tags and $link` | `Person(buyer, "Buyer", "Places orders")` |
| `Person(buyer, "the "best" buyer")` | `Expected a comma after a C4 element argument; Mermaid ends a quoted text at its next double quote and has no escape for one` | `Person(buyer, "the best buyer")` |
| `Rel(web, apl, "calls")` | `C4 relationship references unknown element "apl"` | an element declared above |
| `UpdateElementStyle(web, $fontColor="red")` | `Unsupported C4 diagram syntax; it only changes the look: parse with strict: false to drop it` | a Theme, or parse with `strict: false` |


Errors common to every type are in [Troubleshooting](../guides/troubleshooting.md).

## Model

`Atelier\Diagram\C4\`, all `final readonly`:

- `C4Diagram`: `view` (`C4View`), `boundaries`, `elements` (at least one), `relationships`, `title` (`Model\Title`).
- `C4Element`: `id`, `kind` (`C4ElementKind`), `label`, `technology`, `description` (each a `Model\Label`), `boundaryId`, `attributes`.
- `C4Boundary`: `id`, `label` (`Model\Label`), `kind` (`C4BoundaryKind`), `attributes`.
- `C4Relationship`: `from`, `to`, `label`, `technology` (each a `Model\Label`), `attributes`.
- `C4Attributes`: `sprite`, `tags`, `link`, each a `?string` of one line without a double quote, or it throws.
- `C4View`: an enum, `Context`, `Container` or `Component`; the values are the headers.
- `C4ElementKind`: an enum, `Person`, `PersonExternal`, `System`, `SystemExternal`, `Container`, `ContainerExternal`, `ContainerDatabase`, `Component`, `ComponentExternal`, `ComponentDatabase`.
- `C4BoundaryKind`: an enum, `System`, `Container` or `Generic`.
