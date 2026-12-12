---
order: 140
title: Architecture
---
# Architecture Diagrams

An architecture diagram is a set of typed nodes, optional groups that zone them, and directed relationships between nodes.

<figure class="diagram-intro">
<picture>
<source media="(prefers-color-scheme: dark)" srcset="../images/architecture-diagram-dark.svg">
<img src="../images/architecture-diagram.svg" alt="An architecture diagram: a Customer in a Users group uses a frontend app in the Web tier, which calls the checkout API; the API writes to an orders database, publishes to a queue and charges an external payment provider">
</picture>
<figcaption>The example below: groups, services of six kinds, and edges placed by the sides they leave and enter.</figcaption>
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

<!-- example: ../examples/architecture-diagram.mmd -->
```mermaid
architecture-beta
    title Checkout platform
    service Stripe(internet)[Payment provider]
    group Users[Users]
    service Customer(user)[Customer] in Users
    group Web[Web tier]
    service App[Frontend app] in Web
    service Api[Checkout API] in Web
    service Events(queue)[Domain events] in Web
    group Data[Data tier]
    service Orders(database)[Orders DB] in Data
    service Accounts(database)[Ledger DB] in Data
    Customer:R -[uses]-> L:App
    App:R -[calls]-> L:Api
    Api:R -[writes]-> L:Orders
    Api:B -[publishes]-> T:Events
    Api:T -[charges]-> B:Stripe
    Events:R -[feeds]-> L:Accounts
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

Mermaid ships the `cloud`, `database`, `disk`, `internet` and `server` icons; it draws its placeholder for `user` and `queue` until an icon pack provides them. Node and group ids match `[A-Za-z_][A-Za-z0-9_]*`. Mermaid cannot read an id that opens with one of its side letters (`L`, `R`, `T`, `B`) or with `title`, nor a keyword (`service`, `group`, `in`, `junction`), so such an id is written with a leading underscore: `Buyer` becomes `_Buyer`. A label holding more than words is written in quotes (`["Orders DB (pg)"]`). An edge keeps its sides (`L`, `R`, `T`, `B`) and its arrowheads (`--` none, `-->`, `<--`, `<-->`); the sides place the services, as in Mermaid, and an edge built without sides is written `from:R --> L:to`. Nested groups and junctions are rejected, never skipped.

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

<!-- example: ../examples/architecture-diagram.php -->
```php
use Atelier\Diagram\Architecture\ArchitectureSide;
use Atelier\Diagram\Diagram;

$diagram = Diagram::architecture()
    ->title('Checkout platform')
    ->external('Stripe', 'Payment provider')
    ->group('Users', 'Users')
    ->person('Customer', 'Customer', 'Users')
    ->group('Web', 'Web tier')
    ->component('App', 'Frontend app', 'Web')
    ->component('Api', 'Checkout API', 'Web')
    ->queue('Events', 'Domain events', 'Web')
    ->group('Data', 'Data tier')
    ->database('Orders', 'Orders DB', 'Data')
    ->database('Accounts', 'Ledger DB', 'Data')
    ->relationship('Customer', 'App', 'uses', ArchitectureSide::Right, ArchitectureSide::Left)
    ->relationship('App', 'Api', 'calls', ArchitectureSide::Right, ArchitectureSide::Left)
    ->relationship('Api', 'Orders', 'writes', ArchitectureSide::Right, ArchitectureSide::Left)
    ->relationship('Api', 'Events', 'publishes', ArchitectureSide::Bottom, ArchitectureSide::Top)
    ->relationship('Api', 'Stripe', 'charges', ArchitectureSide::Top, ArchitectureSide::Bottom)
    ->relationship('Events', 'Accounts', 'feeds', ArchitectureSide::Right, ArchitectureSide::Left)
    ->diagram();
```

`$diagram->toSvg()` returns the SVG of the figure above, `$diagram->toMermaid()` its Mermaid source.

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
: Adds a relationship, by default with an arrowhead at `$to`. Both endpoints must already be declared.

  | Argument | Type | Description |
  |---|---|---|
  | `$from` | `string` | Existing source node identifier. |
  | `$to` | `string` | Existing target node identifier. |
  | `$label` | `?string` | Optional relationship label. |
  | `$fromSide` / `$toSide` | `?ArchitectureSide` | The sides it leaves and enters by (Mermaid's `from:R` and `L:to`); they place the nodes. Null stands for `R` and `L`, as `toMermaid()` writes it. |
  | `$arrowAtFrom` / `$arrowAtTo` | `bool` | Arrowheads at either end; `false` and `true` by default. |

`diagram()`
: Builds the model and wraps it in a `Diagram`, ready for `toSvg()`, `saveSvg()` or `toMermaid()`.

`build()`
: Assembles the immutable `ArchitectureDiagram` in declaration order. Validation is eager, so invalid identifiers, duplicate ids, unknown groups, and unknown endpoints throw when declared.

## Options

| Setting | Default | Effect |
|---|---|---|
| `title(string)` | none | heading above the diagram |
| `group(...)` | none | framed box around its nodes; a node of no group has no frame |

- **Node kinds**: each kind sets the badge text and its fill/stroke colors (see Themes).
- **Determinism**: layout is source-order based and deterministic; the same model always yields the same SVG.

`Layout\Architecture\ArchitectureLayoutEngine` places the nodes on one grid for the whole diagram, as their edge sides say, as Mermaid does: `a:R -- L:b` puts `b` in the cell right of `a`, `a:B -- T:b` in the cell below, and an edge without sides counts as `R` to `L`. As in Mermaid, a node keeps one neighbour per pair of sides, the last edge written. A node goes to the nearest free cell when its own is taken or would bring a node of another group inside its group's frame; a group hemmed in on all sides opens a column right of its frame. A node no edge reaches goes beside a node of its group, else in the middle of the others, so loose nodes pack into a block rather than a row. Each group is a framed box round its cells, with a header rail; frames never overlap. Columns and rows stand a gap apart, wider where a label stands between two nodes. An edge leaves and enters by its sides, straight when they line up, otherwise along the shortest path round the other nodes, with the arrowheads it was written with. A relationship label sits on the longest stretch of its edge that keeps it clear of the nodes, frames and other labels, over a halo.

## Themes

Node colors are keyed by kind. `component` uses `nodeFillColor` / `nodeStrokeColor`; `external` uses a muted stroke (`mutedTextColor`); `person`, `system`, `container`, `database`, and `queue` each take a distinct entry from `accentColors` (cycled by index) for their stroke, kind badge, and a translucent fill wash of the same hue, so a palette with several colors keeps kinds visually separated. Badge text is `inkOn()` of the badge color. Group headers and node strokes use `nodeStrokeColor`, relationship arrows `edgeColor`; labels use `textColor`.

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
