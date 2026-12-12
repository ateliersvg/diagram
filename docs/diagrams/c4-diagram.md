---
order: 150
title: C4
---
# C4 Diagrams

A C4 diagram models software architecture as people, systems, containers, and components, grouped into boundaries and joined by directed relationships.

<figure class="diagram-intro">
<picture>
<source media="(prefers-color-scheme: dark)" srcset="../images/c4-diagram-dark.svg">
<img src="../images/c4-diagram.svg" alt="A C4 container diagram: a Buyer uses the Web App inside the Shop Platform boundary, which calls the API, which reads and writes the Orders DB; the Buyer also pays through Stripe, an external system">
</picture>
<figcaption>The example below: a person, a system boundary with three containers, an external system, and relationships with a technology.</figcaption>
</figure>

- [Overview](#overview)
- [Format](#format)
- [Builder API](#builder-api)
- [Options](#options)
- [Themes](#themes)
- [Parse](#parse)
- [Debug](#debug)

## Overview

The model lives in `Atelier\Diagram\C4\`: `C4Diagram`, `C4Element` (`id`, `kind`, `label`, optional `technology` and `description`, optional `boundaryId`), `C4Boundary` (`id`, `label`, `kind`, the `C4BoundaryKind` enum: `System`, `Container` or a plain `Generic` boundary), and `C4Relationship` (`from`, `to`, `label`, optional `technology`). Element kinds are the `C4ElementKind` enum (person, system, container, component, each with an external variant, plus container and component databases); the view level is the `C4View` enum (`Context`, `Container`, `Component`). All model classes are immutable.

Reach for it to document a system in the C4 style: who uses it, which systems it talks to, and how it decomposes into containers and components. This is a documentation-oriented subset, not full Mermaid C4 parity: one-level boundaries, relationship and technology labels, strict parsing, deterministic SVG. Nested boundaries, deployment nodes, dynamic views, sprites, tags, and styling macros are rejected, not skipped.

## Format

C4 diagrams round-trip through a Mermaid C4 subset. The header is one of `C4Context`, `C4Container`, or `C4Component`:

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

Ids match `[A-Za-z_][A-Za-z0-9_]*`. Full grammar: [Mermaid support](../mermaid.md#c4-subset).

## Builder API

`C4DiagramBuilder` (or `Diagram::c4()`, which returns it) is the one way to build the model:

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

`$diagram->toSvg()` returns the SVG of the figure above, `$diagram->toMermaid()` its Mermaid source.

`contextView()` / `containerView()` / `componentView()`
: Set the view level (`C4Context` / `C4Container` / `C4Component`). `view(C4View)` is the underlying setter; the default is context.

`title()`
: Sets a title, written to Mermaid as a `title` statement.

  | Argument | Type | Description |
  |---|---|---|
  | `$text` | `string` | Non-empty title. |

`boundary()`
: Opens a one-level boundary. Elements declared after it land inside until `endBoundary()`. Duplicate boundary ids throw.

  | Argument | Type | Description |
  |---|---|---|
  | `$id` | `string` | Unique boundary identifier. |
  | `$label` | `?string` | Display label; defaults to `$id`. |
  | `$kind` | `C4BoundaryKind` | `System` by default, `Container` or `Generic`; drawn under the label as Mermaid draws it, `[SYSTEM]`, `[CONTAINER]` or `[system]`. |

`endBoundary()`
: Closes the current boundary. Throws if none is open.

`person()` / `externalPerson()`
: Declares a person (`Person` / `Person_Ext`).

  | Argument | Type | Description |
  |---|---|---|
  | `$id` | `string` | Unique element identifier. |
  | `$label` | `?string` | Display label; defaults to `$id`. |
  | `$description` | `?string` | Optional secondary text. |
  | `$boundaryId` | `?string` | Known boundary; defaults to the current boundary. |

`system()` / `externalSystem()`
: Declares a software system (`System` / `System_Ext`).

  | Argument | Type | Description |
  |---|---|---|
  | `$id` | `string` | Unique element identifier. |
  | `$label` | `?string` | Display label; defaults to `$id`. |
  | `$description` | `?string` | Optional secondary text. |
  | `$boundaryId` | `?string` | Known boundary; defaults to the current boundary. |

`container()` / `externalContainer()` / `database()`
: Declares a container, external container, or container database (`Container` / `Container_Ext` / `ContainerDb`).

  | Argument | Type | Description |
  |---|---|---|
  | `$id` | `string` | Unique element identifier. |
  | `$label` | `?string` | Display label; defaults to `$id`. |
  | `$technology` | `?string` | Optional technology label. |
  | `$description` | `?string` | Optional secondary text. |
  | `$boundaryId` | `?string` | Known boundary; defaults to the current boundary. |

`component()` / `externalComponent()` / `componentDatabase()`
: Declares a component, external component, or component database (`Component` / `Component_Ext` / `ComponentDb`).

  | Argument | Type | Description |
  |---|---|---|
  | `$id` | `string` | Unique element identifier. |
  | `$label` | `?string` | Display label; defaults to `$id`. |
  | `$technology` | `?string` | Optional technology label. |
  | `$description` | `?string` | Optional secondary text. |
  | `$boundaryId` | `?string` | Known boundary; defaults to the current boundary. |

`element()`
: Calls the generic form behind the typed helpers. Duplicate element ids and unknown `boundaryId` values throw.

  | Argument | Type | Description |
  |---|---|---|
  | `$kind` | `C4ElementKind` | Element notation kind. |
  | `$id` | `string` | Unique element identifier. |
  | `$label` | `?string` | Display label; defaults to `$id`. |
  | `$technology` | `?string` | Optional technology label. |
  | `$description` | `?string` | Optional secondary text. |
  | `$boundaryId` | `?string` | Known boundary; defaults to the current boundary. |

`relationship()`
: Adds a directed relationship. Both endpoints must already be declared, or it throws.

  | Argument | Type | Description |
  |---|---|---|
  | `$from` | `string` | Existing source element identifier. |
  | `$to` | `string` | Existing target element identifier. |
  | `$label` | `string` | Non-empty relationship label. |
  | `$technology` | `?string` | Optional technology label. |

`diagram()`
: Builds the model and wraps it in a `Diagram`, ready for `toSvg()`, `saveSvg()` or `toMermaid()`.

`build()`
: Assembles the immutable `C4Diagram` in declaration order.

## Options

| Setting | Default | Effect |
|---|---|---|
| `view(C4View)` | `C4View::Context` | abstraction level and Mermaid header |
| `contextView()` / `containerView()` / `componentView()` | `contextView()` | shorthand for the three levels |
| `title(string)` | none | heading above the view |
| `boundary()` / `endBoundary()` | none | groups elements into one dashed cluster; no nesting |

- **Text lanes**: the room a relationship label needs is kept between ranks and beside the channel its edge takes, and labels keep off elements, boundary titles and other relationships.
- **Determinism**: layout is source-order based; the same model always yields the same SVG.

`Layout\C4\C4LayoutEngine` ranks elements along their relationships, persons first, and places them with `Layout\Graph\GraphLayout`, which routes every relationship around the elements; it draws boundaries as dashed cluster boxes around their elements with a header band, folds technology into a bracketed stereotype line (for example `[Container: Symfony]`), keeps the description as secondary text inside the box, and draws relationships as orthogonal arrows with label backgrounds via the shared route-label helper.

## Themes

C4 diagrams draw their notation colors from `accentColors`: people, internal systems, containers, and components stroke and wash with the first accent, databases with the fourth (cycled on shorter palettes), and external elements use `nodeFillColor` with a muted dashed outline. Fills are translucent washes of the accent, so they adapt to light and dark canvases.

From the theme the layout also reads `fontFamily`, `fontSize`, `textColor`, and `mutedTextColor` for labels and stereotypes, `nodeFillColor` for boundary panels, `nodeStrokeColor` for separators, `edgeColor` for relationship arrows, `strokeWidth` for both, `spacingUnit` for spacing, and `backgroundColor` for the canvas. Every preset restyles the full drawing, including element fills. See [Theming](../theming.md).

<img src="../images/c4-diagram-theme.svg" alt="The same C4 view in the neutral preset">

`Theme::neutral()` on the same view: warm paper, earth accents, and `#655e53` relationships.

## Parse

Header keyword: `C4Context` (also `C4Container` and `C4Component`).

```php
$diagram = Diagram::fromMermaid($source);        // throws ParseException
$result  = Diagram::tryFromMermaid($source);      // non-throwing ParseResult
```

The parser accepts quoted labels, descriptions, and technology fields, and does not preserve original formatting; `toMermaid()` emits canonical macro calls. Full grammar and round-trip rules: [Mermaid support](../mermaid.md#c4-subset).

## Debug

On a rejected source, inspect `ParseResult::getDiagnostic()` (a `ParserDiagnostic` with a message, a stable `code`, and a source span) or catch `ParseException` (`getLineNumber()`, `getSourceLine()`). Render a code frame with `ParserDiagnosticFormatter`:

```php
$result = Diagram::tryFromMermaid($source);
if ($result->isFailure()) {
    echo \Atelier\Diagram\Parser\Support\ParserDiagnosticFormatter::format($result->getDiagnostic());
}
```

See [parser diagnostics](../mermaid.md#debugging).
