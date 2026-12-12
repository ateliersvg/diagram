---
order: 60
title: ER
---
# ER Diagrams

An entity-relationship diagram is a set of entities with typed attribute rows and the labeled relationships between them, each end carrying a cardinality.

<figure class="diagram-intro">
<picture>
<source media="(prefers-color-scheme: dark)" srcset="../images/er-diagram-dark.svg">
<img src="../images/er-diagram.svg" alt="An entity relationship diagram: CUSTOMER places ORDER, ORDER contains LINE-ITEM, PRODUCT is listed in LINE-ITEM, with crow's-foot cardinalities and attribute tables">
</picture>
<figcaption>The example below: attribute tables with keys and a comment, identifying and non-identifying relationships.</figcaption>
</figure>

- [Overview](#overview)
- [Format](#format)
- [Builder API](#builder-api)
- [Options](#options)
- [Themes](#themes)
- [Parse](#parse)
- [Debug](#debug)

## Overview

The model lives in `Atelier\Diagram\Er\`: `ErDiagram`, `ErEntity` (`id`, list of attributes), `ErAttribute` (`type`, `name`, key markers, optional comment), `ErRelationship` (`from`, `fromCardinality`, `to`, `toCardinality`, optional label, `identifying`), and the `ErCardinality` enum. All model classes are immutable.

Reach for it to model a data schema: tables and their columns, and how records relate (one customer places many orders). Use a [class diagram](class-diagram.md) instead when you are modeling object types with methods and inheritance rather than data entities and their cardinalities.

## Format

<!-- example: ../examples/er-diagram.mmd -->
```mermaid
---
title: Orders
---
erDiagram
    CUSTOMER {
        int id PK
        string email UK
    }
    ORDER {
        int id PK
        int customer_id FK "the buyer"
        string status
    }
    CUSTOMER ||--o{ ORDER : places
    ORDER ||--|{ LINE-ITEM : contains
    PRODUCT ||..o{ LINE-ITEM : "is listed in"
```

Entity names match `[A-Za-z_][A-Za-z0-9_-]*`, so `LINE-ITEM` is one name; attribute names match `[A-Za-z_][A-Za-z0-9_]*` and attribute types are single non-space tokens. An attribute row may end with key markers (`PK`, `FK`, `UK`, comma separated) and a quoted comment.

Each end of a relationship has its own token, as in Mermaid:

| Cardinality | Left | Right | `ErCardinality` |
|---|---|---|---|
| Zero or one | `\|o` | `o\|` | `ZeroOrOne` |
| Exactly one | `\|\|` | `\|\|` | `ExactlyOne` |
| Zero or more | `}o` | `o{` | `ZeroOrMore` |
| One or more | `}\|` | `\|{` | `OneOrMore` |

`--` is an identifying relationship, `..` a non-identifying one, drawn dashed. A label of several words is quoted; `: ""` stands for no label, and `toMermaid()` writes it for a relationship without one, as Mermaid requires a label. Entities referenced by a relationship are auto-declared in first-use order. Full grammar: [Mermaid support](../mermaid.md#er-diagram-subset).

## Builder API

`ErDiagramBuilder` (or `Diagram::er()`, which returns it) is the one way to build the model:

<!-- example: ../examples/er-diagram.php -->
```php
use Atelier\Diagram\Diagram;

$diagram = Diagram::er()
    ->title('Orders')
    ->attribute('CUSTOMER', 'int', 'id', ['PK'])
    ->attribute('CUSTOMER', 'string', 'email', ['UK'])
    ->attribute('ORDER', 'int', 'id', ['PK'])
    ->attribute('ORDER', 'int', 'customer_id', ['FK'], 'the buyer')
    ->attribute('ORDER', 'string', 'status')
    ->entity('LINE-ITEM')
    ->entity('PRODUCT')
    ->relationship('CUSTOMER', '||', 'ORDER', 'o{', 'places')
    ->relationship('ORDER', '||', 'LINE-ITEM', '|{', 'contains')
    ->relationship('PRODUCT', '||', 'LINE-ITEM', 'o{', 'is listed in', identifying: false)
    ->diagram();
```

`$diagram->toSvg()` returns the SVG of the figure above, `$diagram->toMermaid()` its Mermaid source.

`entity()`
: Declares an entity without attributes. Repeating an id is a no-op; an empty id throws.

  | Argument | Type | Description |
  |---|---|---|
  | `$id` | `string` | Entity identifier. |

`attribute()`
: Appends a `type name` row, auto-declaring the entity on first use. Rows keep insertion order.

  | Argument | Type | Description |
  |---|---|---|
  | `$entityId` | `string` | Owning entity identifier. |
  | `$type` | `string` | Attribute type. |
  | `$name` | `string` | Attribute name. |
  | `$keys` | `list<string>` | Key markers among `PK`, `FK` and `UK`. |
  | `$comment` | `?string` | Free text kept with the attribute. |

`relationship()`
: Adds a relationship and auto-declares both endpoints. Unknown cardinality tokens throw.

  | Argument | Type | Description |
  |---|---|---|
  | `$from` | `string` | Source entity identifier. |
  | `$fromCardinality` | `string\|ErCardinality` | Source cardinality token or enum case. |
  | `$to` | `string` | Target entity identifier. |
  | `$toCardinality` | `string\|ErCardinality` | Target cardinality token or enum case. |
  | `$label` | `?string` | Optional relationship label. |
  | `$identifying` | `bool` | `true` by default; `false` draws the dashed line of a non-identifying relationship. |

`title()`
: Sets a title, serialized as a frontmatter block in Mermaid output.

`classDef()` / `addClass()` / `style()`
: Style entities as Mermaid's `classDef`, `class` and `style` do, on top of the theme. The `default` class applies to every entity.

  | Argument | Type | Description |
  |---|---|---|
  | `$name` / `$class` | `string` | Class name, a word. |
  | `$style` | `Style\|string` | Properties such as `'fill:#fee2e2,stroke:#b91c1c'`. |
  | `...$ids` / `$id` | `string` | Entities to style; an id that names none declares one. |

`diagram()`
: Builds the model and wraps it in a `Diagram`, ready for `toSvg()`, `saveSvg()` or `toMermaid()`.

`build()`
: Assembles the immutable `ErDiagram` in entity declaration order.

## Options

| Setting | Default | Effect |
|---|---|---|
| `attribute(...)` | none | a row of the entity's table: type, name, keys and comment columns |
| `Theme::spacingUnit` | per preset | entity width floor of `15 * spacingUnit`, padding, and gaps |

- **Relationship labels**: a label widens the routing corridor so the text over its background halo does not collide with the connectors.
- **Determinism**: layout is source-order based and deterministic; the same model always yields the same SVG.

`Layout\Er\ErLayoutEngine` ranks entities from the first entity of each relationship to the second, as Mermaid does, and places and routes them with `Layout\Graph\GraphLayout`, around every box; a self-relationship loops round the far side of its entity. Each end carries Mermaid's crow's-foot marker: a bar for one, a circle for zero, a three-pronged foot for many. As in Mermaid, the attributes form a table of type, name, key and comment columns, each as wide as its widest cell, keys in a smaller bold face and comments muted; an entity without attributes is its header alone.

## Themes

ER diagrams use `nodeStrokeColor` for entity outlines, `backgroundColor` and `nodeFillColor` for attribute rows, which alternate as in Mermaid, `edgeColor` for connectors and cardinality markers, `textColor` for attribute names, and `mutedTextColor` for attribute types, keys and comments. Entity headers use `accentColors[0]`, with the title in `inkOn()` of it.

An entity can override the theme with `classDef`, `class` and `style`, read from a source or set on the builder: fill, stroke, stroke width, dashes, text colour and bold. A fill fills the whole entity, header and rows, whose text then takes `inkOn()` of it. See [Mermaid support](../mermaid.md#er-diagram-subset).

All presets apply (`Theme::default()`, `dark()`, `blueprint()`, `mono()`, `neutral()`), and a `Scene\BackgroundPattern` (as in `blueprint()`) sits behind the entities. See [Theming](../theming.md).

<img src="../images/er-diagram-theme.svg" alt="The same entity relationship diagram in the neutral preset">

`Theme::neutral()` on the same entities. Presets are passed at render time, so one model can serve print and screen.

## Parse

Header keyword: `erDiagram`.

```php
$diagram = Diagram::fromMermaid($source);        // throws ParseException
$result  = Diagram::tryFromMermaid($source);      // non-throwing ParseResult
```

Canonical output writes explicit entity blocks even for auto-declared entities, and the Mermaid token for each end of a relationship. The mirrored spelling earlier versions wrote (`o{` on the left, `|o` on the right) still parses. Quoted attribute names, composite attributes and aliases are rejected, never skipped. Full grammar and round-trip rules: [Mermaid support](../mermaid.md#er-diagram-subset).

## Debug

On a rejected source, inspect `ParseResult::getDiagnostic()` (a `ParserDiagnostic` with a message, a stable `code`, and a source span) or catch `ParseException` (`getLineNumber()`, `getSourceLine()`). Render a code frame with `ParserDiagnosticFormatter`:

```php
$result = Diagram::tryFromMermaid($source);
if ($result->isFailure()) {
    echo \Atelier\Diagram\Parser\Support\ParserDiagnosticFormatter::format($result->getDiagnostic());
}
```

See [parser diagnostics](../mermaid.md#debugging).
