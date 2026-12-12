---
order: 31
title: Styling
description: Mermaid's classDef, class, :::, style and linkStyle statements, which diagram types read them, the properties they take, and the builder methods that match them.
---
# Styling

A [theme](theming.md) styles a whole diagram. Style statements style single elements: one node in red, a class of nodes with a dashed outline. They are Mermaid's `classDef`, `class`, `:::`, `style` and `linkStyle`.

```mermaid
flowchart LR
    build --> deploy
    deploy -->|fails| rollback:::danger
    classDef danger fill:#fee2e2,stroke:#b91c1c,color:#7f1d1d
    style deploy stroke-width:3px,font-weight:bold
    linkStyle 1 stroke:#b91c1c,stroke-dasharray:5 5
```

- [Which types read styles](#which-types-read-styles)
- [Properties](#properties)
- [Classes and the order they apply in](#classes-and-the-order-they-apply-in)
- [From PHP](#from-php)
- [What is rejected](#what-is-rejected)

## Which types read styles

| Type | `classDef` | `class` | `:::name` | `style` | `linkStyle` | Builder |
|---|---|---|---|---|---|---|
| [Flowchart](../diagrams/flowchart.md#styling) | yes | yes | yes | yes | yes | `classDef()`, `addClass()`, `style()`, `edgeStyle()`, `defaultEdgeStyle()` |
| [State](../diagrams/state-diagram.md#styling) | yes | yes | yes | yes | no | `classDef()`, `addClass()`, `style()` |
| [Class](../diagrams/class-diagram.md#styling) | yes | `cssClass` | yes | yes | no | `classDef()`, `addClass()`, `style()` |
| [ER](../diagrams/er-diagram.md#styling) | yes | yes | yes | yes | no | `classDef()`, `addClass()`, `style()` |
| [Block](../diagrams/block-diagram.md#styling) | yes | yes | no | yes | no | `classDef()`, `addClass()`, `style()` |
| [Mindmap](../diagrams/mindmap-diagram.md#styling) | no | no | kept, not drawn | no | no | none |

Every other type takes no style statement: sequence, requirement, C4, architecture, gantt, timeline, git graph, journey, pie, Venn and kanban diagrams. Style them with a [theme](theming.md). In a kanban board, a `style` line at column depth is read as a column, as Mermaid reads it.

Styles are read and drawn in strict and lenient mode alike, and `toMermaid()` writes them back.

## Properties

A style is a list of `property:value` pairs, separated by commas:

| Property | Value | Draws |
|---|---|---|
| `fill` | a colour | the shape's fill |
| `stroke` | a colour | the outline, or the link |
| `stroke-width` | a length, such as `3px` or `3` | the outline or link width |
| `stroke-dasharray` | `none`, or lengths such as `5 5` | a dashed outline or link, in the layout's own dash; `none` makes it solid |
| `color` | a colour | the text |
| `font-weight` | `normal`, `bold`, `100` to `900` | the text weight; `600` and above draw bold |

A colour is a `#` and three to eight hex digits, or a colour name such as `white`. A shape with a `fill` and no `color` gets text in `Theme::inkOn()` of the fill: the theme's text or background colour, whichever reads better on it.

What a style does not set keeps the theme's value.

## Classes and the order they apply in

`classDef name props` defines a class; `classDef a,b props` defines two. A class is given:

- with `class A,B name` (`cssClass "A,B" name` in a class diagram);
- with `A:::name` where the element is written: a flowchart node, a state in a transition, an ER entity, a class declaration (`class A:::name`);
- in PHP, with `addClass('name', 'A', 'B')`.

An element takes its classes in order, then its own `style`. A `classDef` or `style` written twice keeps the properties of both, the later winning; in a state diagram, a second `style` of a state replaces the first, as in Mermaid, in a source as in the builder. A class with no `classDef` is kept and draws nothing.

Two differences between types follow Mermaid:

- **`default`**: in flowchart, class and ER diagrams, `classDef default` styles every element first. A class diagram rejects a class declared below it, which Mermaid would leave unstyled. State and block diagrams reject `classDef default`.
- **Class diagrams** apply a `classDef` only to the classes given it above, as Mermaid does. Give the class first, then define it; a `classDef` below the `style` of a class it changes is rejected, as Mermaid would draw it over the style.

`linkStyle` (flowchart only) styles links by their index, from 0 in source order: `linkStyle 0,2 stroke:#b91c1c`. `linkStyle default …` styles every link that has no style of its own.

## From PHP

The builders that read styles take the same strings, or a `Model\Style`:

```php
use Atelier\Diagram\Diagram;
use Atelier\Diagram\Model\Style;

$diagram = Diagram::state()
    ->transition('[*]', 'Idle')
    ->transition('Idle', 'Failed', 'error')
    ->classDef('bad', 'fill:#fee2e2,stroke:#b91c1c')
    ->addClass('bad', 'Failed')
    ->style('Idle', new Style(['stroke-width' => '3px']))
    ->diagram();
```

`Style::fromMermaid('fill:#f96')` reads the string form. `new Style()` and `Style::fromMermaid()` throw an `InvalidArgumentException` on a property or value they do not read, so a style built in PHP is checked as the parser checks one.

## What is rejected

A style the drawing cannot honour is rejected rather than half drawn. In strict mode it fails the parse; with `strict: false` the whole statement is dropped and listed as a warning.

| You write | Message |
|---|---|
| `style A font-style:italic` | `Unsupported style property "font-style"; supported: fill, stroke, color, stroke-width, stroke-dasharray, font-weight; it only changes the look: parse with strict: false to drop it` |
| `style A fill:rgb(255,0,0)` | `Style "fill:rgb(255,0,0)" is not a list of property:value pairs; it only changes the look: parse with strict: false to drop it` |
| `linkStyle 3 stroke:#f00`, with one link | `Edge style index 3 is out of range: 1 edges so far; it only changes the look: parse with strict: false to drop it` |
| `classDef default fill:#f96` in a block diagram | `A block diagram takes no "default" class: Mermaid applies it only to the blocks with no class; it only changes the look: parse with strict: false to drop it` |
| `style A fill:#f96` in a sequence diagram | `Unsupported sequence diagram syntax`, in both modes |

For a colour in `rgb()` form, write its hex value. See [Troubleshooting](troubleshooting.md).
