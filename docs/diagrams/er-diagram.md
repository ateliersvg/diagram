---
order: 60
title: ER
description: Entities with typed, keyed attributes, joined by relationships with a cardinality at each end. Mermaid erDiagram syntax, PHP builder, styles, layout, themes and errors.
---
# ER diagrams

An entity-relationship diagram is a set of entities with typed attribute rows and the labeled relationships between them, each end carrying a cardinality.

<figure class="diagram-intro">
<picture>
<source media="(prefers-color-scheme: dark)" srcset="../images/er-diagram-dark.svg">
<img src="../images/er-diagram.svg" alt="An entity relationship diagram: CUSTOMER places ORDER, ORDER contains LINE-ITEM, PRODUCT is listed in LINE-ITEM, with crow's-foot cardinalities and attribute tables">
</picture>
<figcaption>The example below: attribute tables with keys and a comment, identifying and non-identifying relationships.</figcaption>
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

Use an ER diagram for a data schema: tables and their columns, keys, and how many records of one entity relate to another (one customer places many orders).

Use a [class diagram](class-diagram.md) instead when you model types with methods and inheritance rather than stored data.

## Example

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

The same diagram, built in PHP:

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

Render either one with `$diagram->toSvg()`, or `Diagram::fromMermaid($source)->toSvg()` for the Mermaid text. Both give the figure above.

## Mermaid syntax

Header: `erDiagram`.

| Statement | Meaning |
|---|---|
| `CUSTOMER \|\|--o{ ORDER : places` | identifying relationship, a cardinality on each side, a label |
| `ORDER }\|..\|{ ITEM : "is made of"` | non-identifying relationship (`..`), quoted label |
| `ORDER {` ... `}` | entity with one attribute per line |
| `ORDER` | entity without attributes |
| `int id` | attribute: type, then name |
| `int id PK` / `int ref FK, UK` | key markers |
| `int id PK "surrogate key"` | comment, after the keys |
| `classDef`, `class ORDER hot`, `ORDER:::hot`, `style` | styles, see [Styling](#styling) |

Each end of a relationship has its own token, as in Mermaid:

| Cardinality | Left | Right | `ErCardinality` |
|---|---|---|---|
| Zero or one | `\|o` | `o\|` | `ZeroOrOne` |
| Exactly one | `\|\|` | `\|\|` | `ExactlyOne` |
| Zero or more | `}o` | `o{` | `ZeroOrMore` |
| One or more | `}\|` | `\|{` | `OneOrMore` |

- Entity ids match `[A-Za-z_][A-Za-z0-9_-]*`, so `LINE-ITEM` is one id. An entity named in a relationship is declared there.
- An attribute name matches `[A-Za-z_][A-Za-z0-9_]*`; a type is one word without spaces, such as `varchar(255)` or `string[]`.
- Keys are `PK`, `FK` and `UK`, separated by commas.
- An entity block may come twice: the rows add up.
- A label of several words may be quoted or not. Mermaid requires a label: `: ""` stands for none.
- The mirrored token of earlier versions (`o{` on the left) still parses.
- `<br>` breaks a relationship label. See [line breaks](../reference/mermaid.md#line-breaks).
- A statement may end with `;`.

**Not supported.** Mermaid's documentation has 25 ER diagram examples: 10 read as written, 15 are rejected.

| Mermaid feature | Here | Write instead |
|---|---|---|
| `"This ❤ Unicode"`, `"This **is** _Markdown_"` (quoted entity names) | rejected | an id: `UNICODE` |
| `CAR 1 to zero or more NAMED-DRIVER : allows` (cardinality in words) | rejected | `CAR \|\|--o{ NAMED-DRIVER : allows` |
| `p[Person] {` (entity alias) | rejected | `Person {` |
| `direction LR` | rejected | nothing: relationships run top to bottom |
| `subgraph` ... `end` | rejected | leave it out |
| `id1\|\|--\|\|id2 : label` (no spaces around the token) | rejected | `id1 \|\|--\|\| id2 : label` |
| `string "first name"` (quoted attribute name) | rejected | `string first_name` |
| `title Orders` in the body | rejected | a frontmatter `title:` |
| a style statement Mermaid would draw otherwise | dropped when lenient | see [Styling](#styling) |
| `look`, `layout` in the frontmatter | ignored, with a warning | nothing: this package lays the diagram out |

## Builder API

`Diagram::er()` returns an `ErDiagramBuilder`. Its methods return the builder, except `diagram()` and `build()`.

`entity()`
: Declares an entity. Declared again, an entity keeps its attributes.

  | Argument | Type | Description |
  |---|---|---|
  | `$id` | `string` | Entity id; an empty one throws. |

`attribute()`
: Adds an attribute row, and declares the entity if needed.

  | Argument | Type | Description |
  |---|---|---|
  | `$entityId` | `string` | Entity id. |
  | `$type` | `string` | Type. |
  | `$name` | `string` | Name. |
  | `$keys` | `list<string>` | Keys among `PK`, `FK` and `UK`; any other throws. |
  | `$comment` | `?string` | Comment. |

`relationship()`
: Adds a relationship, and declares both entities if needed.

  | Argument | Type | Description |
  |---|---|---|
  | `$from` | `string` | First entity id. |
  | `$fromCardinality` | `ErCardinality` or `string` | Cardinality at `$from`: an enum case, or a token on either side's spelling; an unknown token throws. |
  | `$to` | `string` | Second entity id. |
  | `$toCardinality` | `ErCardinality` or `string` | Cardinality at `$to`. |
  | `$label` | `?string` | Label. |
  | `$identifying` | `bool` | `true` by default; `false` draws a dashed line. |

`classDef()`
: Defines a style class, as `classDef`. The class `default` applies to every entity. Defined again, a class keeps its properties and takes the new ones on top. A name Mermaid's ER grammar reads as a keyword throws.

  | Argument | Type | Description |
  |---|---|---|
  | `$name` | `string` | Class name. |
  | `$style` | `Style` or `string` | A `Model\Style`, or Mermaid's form: `'fill:#fee2e2,stroke:#b91c1c'`. A value with a dot throws. |

`addClass()`
: Gives a class to entities, as `class`, and declares them if needed.

  | Argument | Type | Description |
  |---|---|---|
  | `$class` | `string` | Class name. |
  | `...$ids` | `string` | Entity ids. |

`style()`
: Styles one entity on top of its classes, as `style`, and declares it if needed.

  | Argument | Type | Description |
  |---|---|---|
  | `$id` | `string` | Entity id. |
  | `$style` | `Style` or `string` | The style. |

`title()`
: Sets the title, drawn above the diagram and written as frontmatter.

  | Argument | Type | Description |
  |---|---|---|
  | `$title` | `string` | Title; a blank one throws. |

`diagram()`
: Builds the model and wraps it in a `Diagram`, ready for `toSvg()`, `saveSvg()` or `toMermaid()`.

`build()`
: Returns the immutable `ErDiagram`. A diagram without an entity throws.

## Styling

An ER diagram reads Mermaid's `classDef`, `class`, `:::` and `style`, and draws them:

```mermaid
erDiagram
    CUSTOMER ||--o{ ORDER:::hot : places
    classDef hot fill:#fee2e2,stroke:#b91c1c
    style CUSTOMER stroke-width:2px,font-weight:bold
```

The builder has the same statements: `classDef()`, `addClass()` and `style()`.

```php
use Atelier\Diagram\Diagram;

$diagram = Diagram::er()
    ->relationship('CUSTOMER', '||', 'ORDER', 'o{', 'places')
    ->classDef('hot', 'fill:#fee2e2,stroke:#b91c1c')
    ->addClass('hot', 'ORDER')
    ->style('CUSTOMER', 'stroke-width:2px,font-weight:bold')
    ->diagram();
```

Accepted:

- A style takes the properties of a [flowchart](flowchart.md#styling): `fill`, `stroke`, `stroke-width`, `stroke-dasharray`, `color` and `font-weight`.
- `classDef a,b …` defines two classes; `classDef default …` styles every entity.
- `class ORDER,ITEM hot,new` gives classes to entities. `:::hot` does too, on an entity, an entity block or either end of a relationship.
- `style A,B …` styles entities on top of their classes. An entity takes the `default` class, then its classes, then its own `style`.
- A fill fills the whole entity, header and rows; its text then takes `Theme::inkOn()` of the fill.

Rejected, because Mermaid would draw it otherwise or not read it:

- A `class` or `style` above the declaration of its entity: Mermaid styles only the entities it has read. Lenient mode drops it.
- A value with a dot, such as `1.5px`: Mermaid's ER grammar cannot read it. Write `2px`. Lenient mode drops it.
- A class named with a word Mermaid's ER grammar reads as a keyword: `one`, `many`, `to`, `end`, `style`, `class`, `classDef`, `subgraph`, or a name starting `u-`. This one is rejected in lenient mode too.

[Styling](../guides/styling.md) compares the style statements of every type.

## Layout and options

| Setting | Default | Effect |
|---|---|---|
| `title()` / frontmatter `title:` | none | title above the diagram |
| `attribute()` / attribute rows | none | one table row each; an entity without attributes is its header alone |
| `Theme::$spacingUnit` | per preset | entity width at least `15 * spacingUnit`, padding and gaps |

There is no direction: relationships run top to bottom.

How it is drawn (`Layout\Er\ErLayoutEngine`):

- Entities are ranked from the first entity of each relationship to the second, as in Mermaid. `Layout\Graph\GraphLayout` places them and routes every relationship as an orthogonal path around the boxes; a relationship to its own entity loops round the far side, and the entity grows to hold its loops.
- Each end carries Mermaid's crow's-foot marker: a bar for one, a circle for zero, a three-pronged foot for many. A non-identifying relationship is dashed. Labels sit on a halo of the background.
- The attributes form a table of type, name, keys and comment, each column as wide as its widest cell; rows alternate between two fills, as in Mermaid.

## Themes

| Theme field | Used for |
|---|---|
| `accentColors[0]` | entity headers; the name is in `Theme::inkOn()` of it |
| `nodeStrokeColor` | entity outlines and the line under the header |
| `backgroundColor`, `nodeFillColor` | attribute rows: odd rows on the background, even rows on the node fill; the background also fills the zero circles and the halo behind labels |
| `edgeColor` | relationships and their markers |
| `textColor` | attribute names and relationship labels |
| `mutedTextColor` | types, keys and comments |
| `fontFamily`, `fontSize`, `spacingUnit`, `strokeWidth` | text, gaps and lines |

`Theme::neutral()` on the example: warm paper, rust headers with light names, and brown-grey lines.

<img src="../images/gallery/er-diagram-neutral.svg" alt="The orders ER diagram in the neutral preset: rust entity headers on warm paper">

See [Theming](../guides/theming.md).

## Round-trip

`$diagram->toMermaid()` on the example writes:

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
    LINE-ITEM {
    }
    PRODUCT {
    }
    CUSTOMER ||--o{ ORDER : places
    ORDER ||--|{ LINE-ITEM : contains
    PRODUCT ||..o{ LINE-ITEM : "is listed in"
```

- Every entity comes first, as a block, even without attributes. Then the relationships, then the `classDef`, `class` and `style` lines.
- Two blocks of one entity become one. A label of several words is quoted, and a relationship without one gets `: ""`.
- A mirrored token is written on Mermaid's side; `<br>` becomes `<br/>`.
- `:::hot` becomes a `class` line, one per class with every entity it styles; `style A,B` becomes one `style` line per entity.
- What lenient mode drops is lost, and so are `look` and `layout`.
- `toMermaid()` rejects a model it cannot write: an id, type or attribute name it cannot read back, a label or comment that holds a double quote.

## Errors

| You write | Message | Write instead |
|---|---|---|
| `p[Person] {` | `Unsupported ER diagram syntax` | `Person {` |
| `CAR 1 to zero or more NAMED-DRIVER : allows` | `Unsupported ER diagram syntax` | `CAR \|\|--o{ NAMED-DRIVER : allows` |
| `string "first name"` | `Unsupported ER entity block syntax` | `string first_name` |
| `style ORDER stroke-width:1.5px` | `Mermaid's ER grammar reads no dot in a style: write "2px", not "1.5px"; it only changes the look: parse with strict: false to drop it` | `style ORDER stroke-width:2px` |
| `classDef one fill:#fee2e2` | `ER style class "one" is a word Mermaid's ER grammar reads as a keyword` | another name: `classDef single fill:#fee2e2` |

The table quotes the diagnostic's message; `ParseException::getMessage()` adds the place, as in ` at line 2: "p[Person] {"`. Every message carries a code, such as `parser.unsupported_syntax`. See [parser diagnostics](../reference/mermaid.md#diagnostics).

[Troubleshooting](../guides/troubleshooting.md) lists the common errors of every type, and their fixes.

## Model

`Atelier\Diagram\Er\`, all `final readonly`:

- `ErDiagram`: `entities` (at least one), `relationships`, `title` (`Model\Title`), `styles` (`Model\StyleSheet`).
- `ErEntity`: `id`, `attributes`.
- `ErAttribute`: `type`, `name`, `keys`, `comment`.
- `ErRelationship`: `from`, `fromCardinality`, `to`, `toCardinality`, `label` (`Model\Label`), `identifying`.
- `ErCardinality`: an enum, `ZeroOrOne`, `ExactlyOne`, `ZeroOrMore` and `OneOrMore`; `left()` and `right()` give the token for each side.
