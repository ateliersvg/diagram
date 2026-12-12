---
order: 140
title: Architecture
description: Services, groups and the edges between them, placed by the sides they leave and enter. Mermaid architecture-beta syntax, PHP builder, layout, themes and errors.
---
# Architecture diagrams

An architecture diagram is a set of typed services, optional groups that frame them, and edges between services.

<figure class="diagram-intro">
<picture>
<source media="(prefers-color-scheme: dark)" srcset="../images/architecture-diagram-dark.svg">
<img src="../images/architecture-diagram.svg" alt="An architecture diagram: a Customer in a Users group uses a frontend app in the Web tier, which calls the checkout API; the API writes to an orders database, publishes to a queue and charges an external payment provider">
</picture>
<figcaption>The example below: groups, services of six kinds, and edges placed by the sides they leave and enter.</figcaption>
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

Use an architecture diagram to sketch software structure: a system overview, service boundaries, data tiers, an integration map. Each service carries a kind badge (`COMPONENT`, `DATABASE`, `QUEUE`…), and groups read as zones.

Use a [C4 diagram](c4-diagram.md) instead for C4 notation (people, systems, containers, components, with technology and description), and a [flowchart](flowchart.md) when the edges are steps rather than connections.

## Example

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

The same diagram, built in PHP:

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

Render either one with `$diagram->toSvg()`, or `Diagram::fromMermaid($source)->toSvg()` for the Mermaid text. Both give the figure above.

## Mermaid syntax

Header: `architecture-beta`. The bare `architecture` header reads the same grammar as soon as the source declares a `service`; without one, it reads the dialect of earlier releases, below.

| Statement | Meaning |
|---|---|
| `title Checkout platform` | title |
| `group api(cloud)[API]` | group; the icon and the label are optional |
| `service db(database)[Database] in api` | service, optionally in a group; the icon sets the kind |
| `service db(database)["Orders DB (pg)"]` | quoted label, for text that holds more than words |
| `db:L -- R:server` | edge without arrowhead: it leaves `db` by its left side and enters `server` by its right, so `server` sits left of `db` |
| `db:L --> R:server` / `db:L <-- R:server` / `db:L <--> R:server` | arrowhead at `server`, at `db`, or at both |
| `db:L -[reads]-> R:server` | labelled edge |

The icon of a service sets its kind:

| Kind | Icons read | Icon written |
|---|---|---|
| person | `user`, `person` | `user` |
| system | `cloud`, `system` | `cloud` |
| container | `server`, `container` | `server` |
| database | `database`, `disk` | `database` |
| queue | `queue` | `queue` |
| external | `internet`, `external` | `internet` |
| component | any other icon (such as `logos:aws-ec2`), or none | none |

- Ids match `[A-Za-z_][A-Za-z0-9_]*`.
- The sides place the services, as in Mermaid: `a:R -- L:b` puts `b` right of `a`, `a:B -- T:b` puts it below.
- `{group}` after a service id (`db{group}:R --> L:b`) is read and dropped: the edge ends at the service.
- `<br>` is text in this grammar, not a line break.
- Mermaid ships the `cloud`, `database`, `disk`, `internet` and `server` icons; it draws a placeholder for `user` and `queue` unless an icon pack provides them.

The dialect of earlier releases, still read under the bare `architecture` header:

| Statement | Meaning |
|---|---|
| `title Checkout platform` | title |
| `group Web [Web tier]` | starts a group; the services below belong to it |
| `component App [Frontend app]` | service of that kind: `person`, `system`, `container`, `component`, `database`, `queue` or `external` |
| `App -> Api : calls` | edge with an optional label |

<!-- mermaid-check: skip -->
```mermaid
architecture
    group Web [Web tier]
        component App [Frontend app]
    group Data [Data tier]
        database Orders [Orders DB]
    App -> Orders : writes
```

`toMermaid()` writes it back as `architecture-beta`.

**Not supported.** Mermaid's documentation has 6 architecture examples: 2 read as written, 4 are rejected.

| Mermaid feature | Here | Write instead |
|---|---|---|
| `junction j` | rejected | an edge straight between the services |
| `align row a b`, `align column a b` | rejected | edge sides, which place the services |
| `group inner[Inner] in api` (nested groups) | rejected | one level of groups |
| a group's icon (`group api(cloud)[API]`) | read and dropped | nothing: groups have no icon here |
| an icon from a pack, such as `logos:aws-lambda` | read as a component; the icon is not drawn and not written back | one of the icons above |
| `click`, and other statements outside the grammar | rejected, in lenient mode too | leave them out |

## Builder API

`Diagram::architecture()` returns an `ArchitectureDiagramBuilder`. Its methods return the builder, except `diagram()` and `build()`. Each call is checked at once: a duplicate id, an unknown group or an unknown service throws.

`person()` / `system()` / `container()` / `component()` / `database()` / `queue()` / `external()`
: Declares a service of that kind.

  | Argument | Type | Description |
  |---|---|---|
  | `$id` | `string` | Service id. |
  | `$label` | `?string` | Label; the id by default. |
  | `$groupId` | `?string` | A group declared before. |

`node()`
: Declares a service of any kind, the form behind the methods above.

  | Argument | Type | Description |
  |---|---|---|
  | `$kind` | `ArchitectureNodeKind` or `string` | A kind, or its name: `'database'`. Another name throws. |
  | `$id` | `string` | Service id. |
  | `$label` | `?string` | Label; the id by default. |
  | `$groupId` | `?string` | A group declared before. |

`relationship()`
: Adds an edge between two services declared before. By default it has an arrowhead at `$to`.

  | Argument | Type | Description |
  |---|---|---|
  | `$from` | `string` | Source service id. |
  | `$to` | `string` | Target service id. |
  | `$label` | `?string` | Edge label. |
  | `$fromSide` | `?ArchitectureSide` | The side it leaves by: `Left`, `Right`, `Top` or `Bottom`. Null stands for `Right`. |
  | `$toSide` | `?ArchitectureSide` | The side it enters by. Null stands for `Left`. |
  | `$arrowAtFrom` | `bool` | Arrowhead at `$from`; `false` by default. |
  | `$arrowAtTo` | `bool` | Arrowhead at `$to`; `true` by default. |

`group()`
: Declares a group. A service joins it through its `$groupId`.

  | Argument | Type | Description |
  |---|---|---|
  | `$id` | `string` | Group id. |
  | `$label` | `?string` | Label; the id by default. |

`title()`
: Sets the title, drawn above the diagram.

  | Argument | Type | Description |
  |---|---|---|
  | `$text` | `string` | Title; a blank one throws. |

`diagram()`
: Builds the model and wraps it in a `Diagram`, ready for `toSvg()`, `saveSvg()` or `toMermaid()`.

`build()`
: Returns the immutable `ArchitectureDiagram`. A diagram without a service throws.

## Styling

No style statements: use a [theme](#themes). The kind of a service sets its colours.

[Styling](../guides/styling.md) compares the style statements of every type.

## Layout and options

| Setting | Default | Effect |
|---|---|---|
| `title()` / `title` | none | title above the diagram |
| `group()` / `group` | none | a frame round its services; a service of no group has no frame |
| the sides of an edge | `R` to `L` | where the services sit |

How it is drawn (`Layout\Architecture\ArchitectureLayoutEngine`):

- Services sit on one grid for the whole diagram, as their edge sides say, as in Mermaid. A service keeps one neighbour per pair of sides, the last edge written. A service whose cell is taken, or would bring another group's service inside a frame, goes to the nearest free cell; a service no edge places goes beside one of its group.
- Each group is a frame round its cells, with a header; frames never overlap.
- An edge leaves and enters by its sides, straight when they line up, otherwise along the shortest path round the other services. Its label sits on the longest clear stretch, over a halo.

## Themes

| Theme field | Used for |
|---|---|
| `accentColors` | the outline, badge and a 15% wash of a person (1st accent), system (3rd), container (4th), database (5th) and queue (6th) |
| `nodeFillColor`, `nodeStrokeColor` | component services; group frames, with a header tinted by `nodeStrokeColor` |
| `mutedTextColor` | the outline and badge of an external service |
| `edgeColor` | edges and arrowheads |
| `textColor` | service, group and edge labels |
| `backgroundColor` | the halo behind edge labels |
| `fontFamily`, `fontSize`, `spacingUnit`, `strokeWidth` | text, gaps and lines |

Badge text takes `Theme::inkOn()` of the badge colour. The wash needs a six-digit hex accent; with any other colour, the service is filled with `nodeFillColor`.

`Theme::blueprint()` on the example: a navy grid, a monospace font, and the person, database and queue kinds in cyan, amber and orange.

<img src="../images/gallery/architecture-diagram-blueprint.svg" alt="The checkout platform in the blueprint preset: services with coloured kind badges in framed groups on a navy grid">

See [Theming](../guides/theming.md).

## Round-trip

`$diagram->toMermaid()` on the example writes the example back, byte for byte.

- The canonical form is `architecture-beta`, under either header; the dialect of earlier releases is written in it too.
- An edge built without sides is written `from:R --> L:to`.
- Services of no group are written before the groups, so they stay outside when read back.
- An id Mermaid cannot read is written with a leading underscore, which the parser takes off again: one that starts with `L`, `R`, `T`, `B` or `title` (`Buyer` becomes `_Buyer`), or a keyword such as `in`.
- A label that holds more than words is quoted, a double quote written `\"`.
- Lost: a group's icon, a pack icon, `{group}` on an edge end.

## Errors

| You write | Message | Write instead |
|---|---|---|
| `junction j` | `Unsupported architecture diagram syntax` | an edge straight between the services |
| `group inner[Inner] in api` | `Nested architecture groups are not supported` | a group at the top level |
| `a:L --> R:b`, `b` never declared | `Architecture relationship references unknown node "b"` | `service b[B]` above the edge |
| `service a[B]`, `a` declared already | `Duplicate architecture node id "a"` | another id |
| `a:R -> L:b` | `Unsupported architecture diagram syntax` | `a:R --> L:b` |

The table quotes the diagnostic's message; `ParseException::getMessage()` adds the place, as in ` at line 3: "junction j"`. Every message carries a code, such as `parser.unsupported_syntax`. See [parser diagnostics](../reference/mermaid.md#diagnostics).

[Troubleshooting](../guides/troubleshooting.md) lists the common errors of every type, and their fixes.

## Model

`Atelier\Diagram\Architecture\`, all `final readonly`:

- `ArchitectureDiagram`: `groups`, `nodes` (at least one), `relationships`, `title`.
- `ArchitectureGroup`: `id`, `label`.
- `ArchitectureNode`: `id`, `kind` (`ArchitectureNodeKind`: `Person`, `System`, `Container`, `Component`, `Database`, `Queue`, `External`), `label`, `groupId`.
- `ArchitectureRelationship`: `from`, `to`, `label`, `fromSide` and `toSide` (`ArchitectureSide`: `Left`, `Right`, `Top`, `Bottom`, or null), `arrowAtFrom`, `arrowAtTo`.
