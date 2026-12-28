---
order: 34
title: Accessibility
description: Accessible names and descriptions (title, accTitle, accDescr, describedAs), alt text for images, contrast in the presets, and what colour alone does not carry.
---
# Accessibility

A diagram is a picture. Give it a name and, when it says more than its name, a description:

```mermaid
---
title: Deploy
---
flowchart LR
    accTitle: Deploy pipeline
    accDescr: Every push is built and tested; a green build ships to staging.
    push --> build --> test --> staging
```

The SVG then starts with:

```xml
<svg xmlns="http://www.w3.org/2000/svg" role="img">
  <title>Deploy pipeline</title>
  <desc>Every push is built and tested; a green build ships to staging.</desc>
  <!-- Diagram content -->
</svg>
```

- [Names and descriptions](#names-and-descriptions)
- [Inline SVG or an image](#inline-svg-or-an-image)
- [Contrast](#contrast)
- [Colour is not the only cue](#colour-is-not-the-only-cue)

## Names and descriptions

| Source | SVG |
|---|---|
| a diagram title (`title:` in the frontmatter, a `title` statement, `->title()` in PHP) | `<title>`, unless an accessible title is set |
| `accTitle: Text` in Mermaid, or `describedAs(title: 'Text')` in PHP | `<title>` |
| `accDescr: Text` or `accDescr { … }` in Mermaid, or `describedAs(description: 'Text')` in PHP | `<desc>` |

With a `<title>` or a `<desc>`, the root element gets `role="img"`, so a screen reader announces the diagram as one image with its name, instead of reading every label in drawing order. Without either, the SVG has no role and no name: give every diagram a title or an accessible title.

In PHP:

```php
use Atelier\Diagram\Diagram;

$diagram = Diagram::fromMermaid($source)->describedAs(
    title: 'Order lifecycle',
    description: "An order is checked out, paid, then shipped.\nA failed payment returns it to the cart.",
);
```

`describedAs()` returns a copy. A blank title or description throws `The accessible title must not be blank.` (or `description`). `toMermaid()` writes them back as `accTitle` and `accDescr`, except in a block diagram, mindmap or kanban board, whose Mermaid grammars have no place for them: there they are left out, and kept in the SVG only; a description on several lines becomes an `accDescr { }` block.

A mindmap has no title and no `accTitle`: Mermaid's mindmap grammar reads neither (an `accTitle: …` line is a node there, as in a kanban board it is a card), so name it in the page around the figure.

A name says what the diagram is. A description says what it shows: the path through a flowchart, the trend in a chart, the answer the diagram gives. For a diagram that carries data a reader needs, also give the data as text or a table next to it.

## Inline SVG or an image

- **Inline**: the `<title>` and `<desc>` are read. Nothing else is needed.
- **`<img src="diagram.svg">`**: the browser does not expose the SVG's `<title>` to assistive technology. Write the `alt` attribute: the accessible name, or the description when the text around the image does not give it.
- **A link to the SVG file**: the link text names it.

See [Embedding](embedding.md).

## Contrast

The five presets meet WCAG contrast ratios for their text, outlines and connectors: at least 4.5:1 for text on the background and on the node fill, 3:1 for outlines and accents. Text on a coloured fill (pie slices, gantt bars, headers, a node with a `fill` style) takes `Theme::inkOn()`: the theme's text or background colour, whichever contrasts more with the fill.

A theme of your own, or a `style` with both `fill` and `color`, is not checked. `Theme\Contrast::ratio()` gives the ratio of two colours. [Theming](theming.md#contrast) lists the ratios each preset reaches.

## Colour is not the only cue

What the drawing says in colour, it also says another way:

- Git branches are named on their lanes, and Venn sets beside their circles. Pie slices are named in a legend, and each slice shows its share.
- Neighbouring accent colours stay apart for readers with deuteranopia and protanopia. When a pie runs out of distinct colours, a repeated colour is hatched, in the slice and in its legend swatch.
- Relationship kinds are drawn as distinct line styles and arrowheads, not colours: dashed dependencies, hollow inheritance triangles, ER crow's feet.
- Gantt task states change the bar's shape as well as its colour: a done task has a dashed outline, a critical one a second outline; milestones are diamonds.
- Kanban priorities are a coloured rule, and the priority is also written on the card.

`Theme::mono()` draws everything in greys; render a diagram with it to see what it says without hue.
