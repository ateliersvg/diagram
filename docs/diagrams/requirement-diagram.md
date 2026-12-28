---
metaTitle: 'SVG Requirement diagram in PHP'
order: 110
title: Requirement
description: Requirements and the elements that satisfy or verify them, joined by typed relationships. Mermaid requirementDiagram syntax, PHP builder, layout, themes and errors.
---
# Requirement diagrams

A requirement diagram is a small SysML-like view: requirement blocks, implementation or verification elements, and typed relationships between them.

<figure class="diagram-intro">
<picture>
<source media="(prefers-color-scheme: dark)" srcset="../images/requirement-diagram-dark.svg">
<img src="../images/requirement-diagram.svg" alt="A requirement diagram: the checkout requirement contains the receipt requirement, the cart element satisfies it and the e2e element verifies it">
</picture>
<figcaption>The example below: two requirements, two elements, and three kinds of relationship.</figcaption>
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

Use a requirement diagram to trace requirements to the parts of a system that satisfy, verify or derive from them: a checkout requirement satisfied by a cart component and verified by a test suite.

Use a [C4 diagram](c4-diagram.md) instead when the parts themselves and how they talk matter more than the requirements.

## Example

Building in PHP? Skip to [Builder API](#builder-api).

<!-- example: ../examples/requirement-diagram.mmd -->
```mermaid
requirementDiagram
    requirement checkout {
        id: "REQ-1"
        text: Customer can check out
        risk: medium
        verifymethod: test
    }
    requirement receipt {
        id: "REQ-2"
        text: Customer gets a receipt
        risk: low
        verifymethod: inspection
    }
    element cart {
        type: component
    }
    element e2e {
        type: "test suite"
    }
    checkout - contains -> receipt
    cart - satisfies -> checkout
    e2e - verifies -> checkout
```

The same diagram, built in PHP:

<!-- example: ../examples/requirement-diagram.php -->
```php
use Atelier\Diagram\Diagram;

$diagram = Diagram::requirement()
    ->requirement('checkout', [
        'id' => 'REQ-1',
        'text' => 'Customer can check out',
        'risk' => 'medium',
        'verifymethod' => 'test',
    ])
    ->requirement('receipt', [
        'id' => 'REQ-2',
        'text' => 'Customer gets a receipt',
        'risk' => 'low',
        'verifymethod' => 'inspection',
    ])
    ->element('cart', ['type' => 'component'])
    ->element('e2e', ['type' => 'test suite'])
    ->relationship('checkout', 'contains', 'receipt')
    ->relationship('cart', 'satisfies', 'checkout')
    ->relationship('e2e', 'verifies', 'checkout')
    ->diagram();
```

Render either one with `$diagram->toSvg()`, or `Diagram::fromMermaid($source)->toSvg()` for the Mermaid text. Both give the figure above.

## Mermaid syntax

Header: `requirementDiagram`.

| Statement | Meaning |
|---|---|
| `requirement checkout {` ... `}` | requirement, with one field per line |
| `element cart {` ... `}` | element, with one field per line |
| `id: "REQ-1"` / `risk: high` | field, the value bare or in double quotes |
| `cart - satisfies -> checkout` | relationship: `contains`, `copies`, `derives`, `satisfies`, `verifies`, `refines` or `traces` |
| `checkout <- satisfies - cart` | the same relationship, written the other way round |

- Node ids match `[A-Za-z_][A-Za-z0-9_]*`; field names match `[A-Za-z][A-Za-z0-9_]*`.
- A node declared twice takes the fields of both; a field given twice keeps the last value. A node cannot be both a requirement and an element.
- Fields keep their order. As in Mermaid, a requirement takes only `id`, `text`, `risk` (`low`, `medium` or `high`) and `verifymethod` (`analysis`, `inspection`, `test` or `demonstration`), and an element `type` and `docref`, the names in any case; another field or value is rejected.
- A quoted value ends at its next double quote, with no escape, as in Mermaid: a value that holds quotes is written bare, `text: say "hi"`.
- A relationship names nodes declared anywhere in the source.
- `<br>` stays text. See [line breaks](../reference/mermaid.md#line-breaks).
- A statement may end with `;`.
- A frontmatter `title:` is the title, drawn above the diagram as Mermaid draws it. There is no `title` statement.

**Not supported.** Mermaid's documentation has 9 requirement diagram examples: 1 reads as written, 8 are rejected.

| Mermaid feature | Here | Write instead |
|---|---|---|
| `functionalRequirement`, `interfaceRequirement`, `designConstraint` and the other requirement types | rejected | `requirement` |
| `requirement "__test_req__" {` (quoted name) | rejected | an id: `requirement test_req {` |
| `direction LR` | rejected | nothing: relationships run top to bottom |
| `style`, `classDef`, `class`, `requirement a:::name {` | rejected, also when lenient | a Theme |

## Builder API

`Diagram::requirement()` returns a `RequirementDiagramBuilder`. Its methods return the builder, except `diagram()` and `build()`.

`requirement()`
: Declares a requirement. Declared again, a node takes the new fields on top of its own; a node declared as an element throws.

  | Argument | Type | Description |
  |---|---|---|
  | `$id` | `string` | Node id; one that is not an id throws. |
  | `$fields` | `array<string, string>` | Fields, in order. |

`element()`
: Declares an element, as `requirement()` declares a requirement.

  | Argument | Type | Description |
  |---|---|---|
  | `$id` | `string` | Node id. |
  | `$fields` | `array<string, string>` | Fields, in order. |

`node()`
: Declares a node of either kind: the form behind `requirement()` and `element()`.

  | Argument | Type | Description |
  |---|---|---|
  | `$id` | `string` | Node id. |
  | `$kind` | `RequirementNodeKind` or `string` | `Requirement` or `Element`, or `'requirement'` or `'element'`; another word throws. |
  | `$fields` | `array<string, string>` | Fields, in order. |

`field()`
: Sets one field of a declared node, replacing its value if it has one. An unknown node, a name that is not an id, a field or a risk or verify method Mermaid does not read, and an empty value throw.

  | Argument | Type | Description |
  |---|---|---|
  | `$nodeId` | `string` | Node id. |
  | `$name` | `string` | Field name. |
  | `$value` | `string` | Value. |

`relationship()`
: Adds a relationship. The nodes may be declared later; `build()` throws if one never is.

  | Argument | Type | Description |
  |---|---|---|
  | `$from` | `string` | Source node id. |
  | `$kind` | `RequirementRelationshipKind` or `string` | An enum case, or its keyword such as `'satisfies'`; another word throws. |
  | `$to` | `string` | Target node id. |

`title()`
: Sets the title, drawn above the diagram and written as frontmatter.

  | Argument | Type | Description |
  |---|---|---|
  | `$title` | `string` | Title. |

`diagram()`
: Builds the model and wraps it in a `Diagram`, ready for `toSvg()`, `saveSvg()` or `toMermaid()`.

`build()`
: Returns the immutable `RequirementDiagram`. A diagram without a node throws.

## Styling

No style statements: use a [theme](../guides/theming.md). `style`, `classDef`, `class` and `:::` are rejected, in lenient mode too.

[Styling](../guides/styling.md) compares the style statements of every type.

## Layout and options

| Setting | Default | Effect |
|---|---|---|
| `Theme::$spacingUnit` | per preset | box width from `20` to `38 * spacingUnit`; a field value wider than `20 * spacingUnit` wraps |

There is no direction: relationships run top to bottom, from source to target. A title sits above, centred.

How it is drawn (`Layout\Requirement\RequirementLayoutEngine`):

- Each node is a box: a header band with the id and the kind, then one row per field, the name in bold and the value beside it. A node without fields shows one row, `type:` and its kind.
- Nodes are ranked from each relationship's source to its target. `Layout\Graph\GraphLayout` places them and routes every relationship as an orthogonal path around the boxes, with its kind as a `<<satisfies>>` label on a halo of the background.
- As in Mermaid, `contains` is a solid line from a circled cross on the container; every other kind is a dashed line ending in an open arrowhead.

## Themes

| Theme field | Used for |
|---|---|
| `accentColors[4]` | requirement header bands; the id and kind are in `Theme::inkOn()` of it |
| `accentColors[2]` | element header bands, the same way |
| `nodeFillColor`, `nodeStrokeColor` | box bodies, outlines and the line under the header |
| `edgeColor` | relationships, arrowheads and the circled cross |
| `textColor` | field names, values and relationship labels |
| `backgroundColor` | the circle and the halo behind labels |
| `fontFamily`, `fontSize`, `spacingUnit`, `strokeWidth` | text, gaps and lines |

An index past the end of `accentColors` wraps round.

`Theme::mono()` on the example: the two kinds of box differ by a shade of grey, and the relationships by their line and label.

<img src="../images/gallery/requirement-diagram-mono.svg" alt="The checkout requirement diagram in the mono preset: dark grey header bands, black lines">

See [Theming](../guides/theming.md).

## Round-trip

`$diagram->toMermaid()` on the example writes:

```mermaid
requirementDiagram
    requirement checkout {
        id: "REQ-1"
        text: Customer can check out
        risk: medium
        verifymethod: test
    }
    requirement receipt {
        id: "REQ-2"
        text: Customer gets a receipt
        risk: low
        verifymethod: inspection
    }
    element cart {
        type: component
    }
    element e2e {
        type: "test suite"
    }
    checkout - contains -> receipt
    cart - satisfies -> checkout
    e2e - verifies -> checkout
```

- Nodes come first, in order, then the relationships.
- A value is quoted when it holds more than letters, digits, spaces, `_` and `.`, as `REQ-1`, or when it starts with one of Mermaid's requirement keywords, as `test suite`, which Mermaid would read as the keyword `test`. A risk or a verify method is a keyword itself, never quoted. A value that holds a double quote is written bare, when Mermaid reads it so.
- A relationship written the other way round, `checkout <- satisfies - cart`, is written `cart - satisfies -> checkout`.
- Two blocks of one node become one. A `;` at the end of a statement is dropped.
- A title is written as frontmatter.
- `toMermaid()` rejects a field value that holds a line break, a double quote where Mermaid cannot read it bare, or `direction` followed by `TB`, `BT`, `RL` or `LR` (in any case), which Mermaid reads as a direction statement, quoted or not.

## Errors

| You write | Message | Write instead |
|---|---|---|
| `functionalRequirement login {` | `Unsupported requirement diagram syntax` | `requirement login {` |
| `style checkout fill:#fee2e2` | `Unsupported requirement diagram syntax` | a Theme |
| `cart - implements -> checkout` | `Unsupported requirement diagram syntax` | a kind such as `satisfies` |
| `2x: y` in a block | `Unsupported requirement diagram node block syntax` | a name that starts with a letter |
| `cart - satisfies -> chekout` | `Requirement relationship references unknown node "chekout"` | a declared node |
| `risk: extreme` | `Mermaid reads no risk "extreme" in a requirement diagram, only low, medium or high` | `low`, `medium` or `high` |
| `owner: Ana` in a requirement | `Mermaid reads no field "owner" in a requirement diagram node of kind requirement, only id, text, risk or verifyMethod` | one of those fields |


Errors common to every type are in [Troubleshooting](../guides/troubleshooting.md).

## Model

`Atelier\Diagram\Requirement\`, all `final readonly`:

- `RequirementDiagram`: `nodes` (at least one), `relationships`, `title` (`Model\Title`).
- `RequirementNode`: `id`, `kind` (`RequirementNodeKind`), `fields` (name to value, in order).
- `RequirementRelationship`: `from`, `to`, `kind` (`RequirementRelationshipKind`).
- `RequirementNodeKind`: an enum, `Requirement` or `Element`.
- `RequirementRelationshipKind`: an enum, `Contains`, `Copies`, `Derives`, `Satisfies`, `Verifies`, `Refines` or `Traces`; the values are the keywords.
