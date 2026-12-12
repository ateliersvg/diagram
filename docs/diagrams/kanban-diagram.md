---
order: 120
title: Kanban
description: Columns of work cards. Mermaid kanban syntax, PHP builder, layout, themes and errors.
---
# Kanban diagrams

A kanban board is a row of columns, each holding a stack of cards, in the order they are written.

<figure class="diagram-intro">
<picture>
<source media="(prefers-color-scheme: dark)" srcset="../images/kanban-diagram-dark.svg">
<img src="../images/kanban-diagram.svg" alt="A kanban board with Todo, Doing and Done columns; one card shows its ticket, assignee and priority">
</picture>
<figcaption>The example below: three columns, four cards, one with metadata.</figcaption>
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

Use a kanban board to show work items parked at the stages of a workflow: todo, doing and done, or the steps of a review.

The board keeps your order: it never sorts, balances or limits the cards. Use a [flowchart](flowchart.md) instead to show the moves between stages.

## Example

<!-- example: ../examples/kanban-diagram.mmd -->
```mermaid
---
title: Delivery board
---
kanban
    todo[Todo]
        REQ-1[Write parser]
        UI-2[Review SVG output]@{ ticket: 'MC-2037', assigned: 'knsv', priority: 'High' }
    doing[Doing]
        LAY-3[Layout docs]
    done[Done]
        SCN-1[Scene renderer]
```

The same diagram, built in PHP:

<!-- example: ../examples/kanban-diagram.php -->
```php
use Atelier\Diagram\Diagram;

$diagram = Diagram::kanban()
    ->title('Delivery board')
    ->column('todo', 'Todo')
    ->card('todo', 'REQ-1', 'Write parser')
    ->card('todo', 'UI-2', 'Review SVG output', ticket: 'MC-2037', assigned: 'knsv', priority: 'High')
    ->column('doing', 'Doing')
    ->card('doing', 'LAY-3', 'Layout docs')
    ->column('done', 'Done')
    ->card('done', 'SCN-1', 'Scene renderer')
    ->diagram();
```

Render either one with `$diagram->toSvg()`, or `Diagram::fromMermaid($source)->toSvg()` for the Mermaid text. Both give the figure above.

## Mermaid syntax

Header: `kanban`. Indentation carries the structure.

| Statement | Meaning |
|---|---|
| `todo[Todo]` | a column: a line at the shallowest indentation |
| `    docs[Write the docs]` | a card of the column above: any line indented deeper |
| `[In progress]` / `Review the parser` | an item without an id; it gets `column1`, `card1` and so on |
| `id3[Update]@{ ticket: MC-2037, assigned: 'knsv', priority: 'High' }` | card metadata |
| `title Delivery board` | the title, read for older sources; frontmatter `title:` is the usual form |
| `todo [Todo]` | the spelling of earlier versions, still read |

- Ids match `[A-Za-z_][A-Za-z0-9_-]*`, so `REQ-1` is an id. A label is the text in brackets and cannot hold `]`.
- Indentation is in spaces. Any depth past the column's makes a card.
- Metadata values are bare or quoted, in single or double quotes. `priority` is free text; `Very High`, `High`, `Low` and `Very Low` also draw a coloured rule on the card.
- `<br>` breaks a card label. See [line breaks](../reference/mermaid.md#line-breaks).
- Columns and cards keep their source order. A column may have no cards.

**Not supported.** Mermaid's documentation has 3 kanban examples: 2 read as written, 1 is rejected, for a card id used twice.

| Mermaid feature | Here | Write instead |
|---|---|---|
| the same card id twice | rejected | one id per card |
| a metadata key other than `ticket`, `assigned` or `priority` | rejected | one of the three |
| `config: kanban: ticketBaseUrl` | ignored, with a warning; tickets are not links | nothing |
| a tab in the indentation | rejected | spaces |

## Builder API

`Diagram::kanban()` returns a `KanbanDiagramBuilder`. Its methods return the builder, except `diagram()` and `build()`.

`column()`
: Adds a column, after the ones already added. An id used twice or not matching `[A-Za-z_][A-Za-z0-9_-]*`, or a blank label, throws.

  | Argument | Type | Description |
  |---|---|---|
  | `$id` | `string` | Column id. |
  | `$label` | `string` | Column heading. |

`card()`
: Adds a card at the bottom of a column. An unknown column, an id already used by a card, a bad id or a blank label throws.

  | Argument | Type | Description |
  |---|---|---|
  | `$columnId` | `string` | The column's id. |
  | `$id` | `string` | Card id, unique across the board; not drawn. |
  | `$label` | `string` | Card text. |
  | `$ticket` | `?string` | Reference shown on the card, such as `MC-2037`. |
  | `$assigned` | `?string` | Who works on the card. |
  | `$priority` | `?string` | Free text, shown on the card. `Very High`, `High`, `Low` and `Very Low` also draw a coloured rule. |

  A ticket, assignee or priority given as an empty string throws.

`title()`
: Sets the title, drawn above the board.

  | Argument | Type | Description |
  |---|---|---|
  | `$text` | `string` | Title; a blank one throws. |

`diagram()`
: Builds the model and wraps it in a `Diagram`, ready for `toSvg()`, `saveSvg()` or `toMermaid()`.

`build()`
: Returns the immutable `KanbanDiagram`. A board without a column throws.

## Styling

No style statements: use a [Theme](#themes).

[Styling](../guides/styling.md) compares the style statements of every type.

## Layout and options

| Setting | Default | Effect |
|---|---|---|
| `title()` | none | title above the board; a title wider than the board widens the canvas |
| `Theme::$spacingUnit` | per preset | column width (`27.5 * spacingUnit`, 220px on the default theme), gaps and padding |
| `Theme::$fontSize` | per preset | card text; tickets and details are smaller |

There is no direction: columns run left to right.

How it is drawn (`Layout\Kanban\KanbanLayoutEngine`):

- Every column has the same fixed width and the height of the tallest. Its header shows the label and the number of cards.
- Cards are stacked top down. A card with a ticket, assignee or priority shows them on a first row, the ticket on the left, `assignee · priority` on the right (on a second row when both do not fit); then the label, wrapped to the card's width. The card id is never drawn, as in Mermaid.
- The four known priorities draw a rule inside the card's left edge: red, orange, blue, light blue, as in Mermaid. The canvas is at least 360 by 260px.

## Themes

| Theme field | Used for |
|---|---|
| `accentColors` | one per column: its header, tinted at 16% opacity. Past the accents come lighter and darker versions of them |
| `nodeFillColor` | column bodies |
| `backgroundColor` | the canvas and the cards |
| `nodeStrokeColor` | column and card outlines |
| `textColor` | column labels and card text |
| `mutedTextColor` | card counts, tickets, assignees and priorities |
| `textColor` | also the priority rules: each is moved towards it until it reaches 3:1 against the card. On a theme whose accents are all grey, such as `mono()`, the rules are greys, darker for a higher priority |
| `fontFamily`, `fontSize`, `spacingUnit`, `strokeWidth` | text, sizes and outlines |

`Theme::blueprint()` on the example: a navy grid and a monospace font.

<img src="../images/gallery/kanban-diagram-blueprint.svg" alt="The delivery board in the blueprint preset: three navy columns with tinted headers, white-outlined cards and monospace text on a grid">

See [Theming](../guides/theming.md).

## Round-trip

`$diagram->toMermaid()` on the example writes the source back as it is written above. In general:

- The title goes to a frontmatter block; a `title` line is not written back.
- Columns are indented four spaces, cards eight, and every item is written as `id[Label]`, generated ids included: `[In progress]` becomes `column1[In progress]`.
- Metadata is written in the order ticket, assigned, priority, each value in single quotes: `ticket: 1` becomes `ticket: '1'`.
- `<br>` and its spellings become `<br/>`.
- `toMermaid()` rejects a label holding `]`, which no kanban source can carry.

## Errors

| You write | Message | Write instead |
|---|---|---|
| `a[Two]` when a card `a` exists | `Duplicate kanban card id "a"` | another id |
| `a[One]@{ owner: 'x' }` | `Unsupported kanban card metadata "owner", expected ticket, assigned or priority` | `ticket`, `assigned` or `priority` |
| a tab in the indentation | `Kanban indentation must use spaces only` | spaces |
| `a[Has ] bracket]` | `Unsupported kanban diagram syntax` | a label without `]` |
| `kanban` alone | `Kanban diagram must contain at least one column` | a column |

The table quotes the diagnostic's message; `ParseException::getMessage()` adds the place, as in ` at line 4: "    a[Two]"`. Every message carries a code, such as `parser.semantic_error`. See [parser diagnostics](../reference/mermaid.md#diagnostics).

[Troubleshooting](../guides/troubleshooting.md) lists the common errors of every type, and their fixes.

## Model

`Atelier\Diagram\Kanban\`, all `final readonly`:

- `KanbanDiagram`: `columns` (a non-empty list of `KanbanColumn`), `title` (a `Model\Title` or null).
- `KanbanColumn`: `id`, `label`, `cards` (a list of `KanbanCard`).
- `KanbanCard`: `id`, `label`, `ticket`, `assigned`, `priority`.
