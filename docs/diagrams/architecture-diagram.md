---
order: 140
title: Architecture
---
# Architecture Diagrams

An architecture diagram is a set of typed nodes, optional groups that zone them, and directed relationships between nodes.

<figure class="diagram-intro">
<img src="../images/architecture-diagram.svg" alt="An architecture diagram with grouped services and their links">
<figcaption>Typed architecture nodes grouped into zones and connected by directed relationships.</figcaption>
</figure>

- [Overview](#overview)
- [Format](#format)
- [Builder API](#builder-api)
- [Options](#options)
- [Themes](#themes)
- [Parse](#parse)
- [Debug](#debug)

## Overview

The model lives in `Atelier\Diagram\Architecture\`: `ArchitectureDiagram`, `ArchitectureGroup` (`id`, `label`), `ArchitectureNode` (`id`, `kind`, `label`, optional `groupId`), `ArchitectureNodeKind` (an enum), and `ArchitectureRelationship` (`from`, `to`, optional `label`). All model classes are immutable.

Reach for it to sketch software structure: system overviews, service boundaries, data tiers, and integration maps. Each node carries a kind badge (`COMPONENT`, `DATABASE`, `QUEUE`, and so on) and groups read as zones. It is a small generic grammar. For formal C4 notation, use [C4 diagrams](c4-diagram.md) instead.

## Format

`toMermaid()` writes Mermaid's own `architecture-beta` grammar, so the output renders in Mermaid and anything written for Mermaid renders here:

```mermaid
architecture-beta
    title Checkout platform
    service Customer(user)[Customer]
    group Web[Web tier]
    service App(server)[Frontend app] in Web
    service Api(server)[Checkout API] in Web
    group Data[Data tier]
    service Orders(database)[Orders DB] in Data
    Customer:R --> L:App
    App:R -[calls]-> L:Api
    Api:R -[writes]-> L:Orders
```

A `service` is a node, and its icon carries the node kind:

| Kind | Icon written | Icons read |
|---|---|---|
| `person` | `user` | `user`, `person` |
| `system` | `cloud` | `cloud`, `system` |
| `container` | `server` | `server`, `container` |
| `database` | `database` | `database`, `disk` |
| `queue` | `queue` | `queue` |
| `external` | `internet` | `internet`, `external` |
| `component` | none | any other icon, or none |

Mermaid ships the `cloud`, `database`, `disk`, `internet` and `server` icons; it draws its placeholder for `user` and `queue` until an icon pack provides them. Node and group ids match `[A-Za-z_][A-Za-z0-9_]*`. Mermaid cannot read an id that opens with one of its side letters (`L`, `R`, `T`, `B`) or with `title`, nor a keyword (`service`, `group`, `in`, `junction`), so such an id is written with a leading underscore: `Buyer` becomes `_Buyer`. A label holding more than words is written in quotes (`["Orders DB (pg)"]`). Mermaid wants a side on both ends of an edge and the model keeps none, so edges are written `from:R --> L:to`; on the way in, sides (`L`, `R`, `T`, `B`) are read and left to the layout, `<--` points back at the first service, and an edge without arrowhead keeps the order written. Nested groups and junctions are rejected, never skipped.

The same grammar is read under the bare `architecture` header as soon as the source declares a `service`. Without one, that header is the Atelier dialect of earlier releases, which still parses:

<!-- mermaid-check: skip -->
```mermaid
architecture
    group Web [Web tier]
        component App [Frontend app]
    group Data [Data tier]
        database Orders [Orders DB]
    App -> Orders : writes
```

Full grammar: [Mermaid support](../mermaid.md#architecture-subset).

## Builder API

`ArchitectureDiagramBuilder` (or `Diagram::architecture()`, which returns it) is the one way to build the model:

```php
use Atelier\Diagram\Diagram;

$diagram = Diagram::architecture()
    ->title('Checkout platform')
    ->group('Web', 'Web tier')
    ->component('App', 'Frontend app', 'Web')
    ->component('Api', 'Checkout API', 'Web')
    ->group('Data', 'Data tier')
    ->database('Orders', 'Orders DB', 'Data')
    ->relationship('App', 'Api', 'calls')
    ->relationship('Api', 'Orders', 'writes')
    ->build();

Diagram::of($diagram)->saveSvg('architecture.svg');
```

`title()`
: Sets an optional, non-empty title.

  | Argument | Type | Description |
  |---|---|---|
  | `$text` | `string` | Diagram title. |

`group()`
: Declares a group lane. Duplicate ids throw.

  | Argument | Type | Description |
  |---|---|---|
  | `$id` | `string` | Unique group identifier. |
  | `$label` | `?string` | Display label; defaults to `$id`. |

`person()` / `system()` / `container()` / `component()` / `database()` / `queue()` / `external()`
: Declares a node of the selected kind. Duplicate ids and unknown groups throw.

  | Argument | Type | Description |
  |---|---|---|
  | `$id` | `string` | Unique node identifier. |
  | `$label` | `?string` | Display label; defaults to `$id`. |
  | `$groupId` | `?string` | Existing group identifier. |

`node()`
: Calls the generic form behind the typed node helpers.

  | Argument | Type | Description |
  |---|---|---|
  | `$kind` | `string\|ArchitectureNodeKind` | Node kind token or enum case. |
  | `$id` | `string` | Unique node identifier. |
  | `$label` | `?string` | Display label; defaults to `$id`. |
  | `$groupId` | `?string` | Existing group identifier. |

`relationship()`
: Adds a directed relationship. Both endpoints must already be declared.

  | Argument | Type | Description |
  |---|---|---|
  | `$from` | `string` | Existing source node identifier. |
  | `$to` | `string` | Existing target node identifier. |
  | `$label` | `?string` | Optional relationship label. |

`diagram()`
: Builds the model and wraps it in a `Diagram`, ready for `toSvg()`, `saveSvg()` or `toMermaid()`.

`build()`
: Assembles the immutable `ArchitectureDiagram` in declaration order. Validation is eager, so invalid identifiers, duplicate ids, unknown groups, and unknown endpoints throw when declared.

## Options

| Setting | Default | Effect |
|---|---|---|
| `title(string)` | none | heading above the diagram |
| `group(...)` | none | cluster box laid out left-to-right; ungrouped nodes place outside lanes |

- **Node kinds**: each kind sets the badge text and its fill/stroke colors (see Themes).
- **Determinism**: layout is source-order based and deterministic; the same model always yields the same SVG.

`Layout\Architecture\ArchitectureLayoutEngine` arranges groups as cluster boxes with a header rail, places nodes inside them in a grid by declaration order, and routes relationships between node boxes with `atelier/layout`'s orthogonal router, drawing explicit arrowheads. Relationship labels sit over a halo through the shared route-label helper.

## Themes

Node colors are keyed by kind. `component` uses `nodeFillColor` / `nodeStrokeColor`; `external` uses a muted stroke (`mutedTextColor`); `person`, `system`, `container`, `database`, and `queue` each take a distinct entry from `accentColors` (cycled by index) for their stroke, kind badge, and a translucent fill wash of the same hue, so a palette with several colors keeps kinds visually separated. Badge text uses `backgroundColor` so it stays readable on any accent. Group headers, node strokes, and relationship arrows use `nodeStrokeColor`; labels use `textColor`.

All presets apply (`Theme::default()`, `dark()`, `blueprint()`, `mono()`, `neutral()`), and a `Scene\BackgroundPattern` (as in `blueprint()`) sits behind the diagram. See [Theming](../theming.md).

<img src="../images/architecture-diagram-theme.svg" alt="The same architecture in the blueprint preset">

`Theme::blueprint()` gives the same services a deep canvas with high-contrast group boundaries.

## Parse

Header keyword: `architecture-beta` (Mermaid grammar) or `architecture` (Mermaid grammar, or the earlier Atelier dialect).

```php
$diagram = Diagram::fromMermaid($source);        // throws ParseException
$result  = Diagram::tryFromMermaid($source);      // non-throwing ParseResult
```

`toMermaid()` / `toMarkdown()` serialize a built model back to the canonical form, `architecture-beta`. Full grammar and round-trip rules: [Mermaid support](../mermaid.md#architecture-subset).

## Debug

On a rejected source, inspect `ParseResult::getDiagnostic()` (a `ParserDiagnostic` with a message, a stable `code`, and a source span) or catch `ParseException` (`getLineNumber()`, `getSourceLine()`). Render a code frame with `ParserDiagnosticFormatter`:

```php
$result = Diagram::tryFromMermaid($source);
if ($result->isFailure()) {
    echo \Atelier\Diagram\Parser\Support\ParserDiagnosticFormatter::format($result->getDiagnostic());
}
```

See [parser diagnostics](../mermaid.md#debugging).
