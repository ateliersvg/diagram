---
metaTitle: 'SVG Venn diagram in PHP'
order: 70
title: Venn
description: How two or three sets overlap, built in PHP. Builder, layout, themes and errors; no Mermaid grammar.
---
# Venn diagrams

A Venn diagram shows how two or three sets overlap, with a label in each region.

<figure class="diagram-intro">
<picture>
<source media="(prefers-color-scheme: dark)" srcset="../images/venn-diagram-dark.svg">
<img src="../images/venn-diagram.svg" alt="A Venn diagram of three sets, Frontend, Backend and Ops, with labelled regions and the size of each set under its name">
</picture>
<figcaption>The example below: three sets with their sizes and labelled regions.</figcaption>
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

Use a Venn diagram to show what two or three categories share: skills across roles, features across plans, tags across documents. The circles are a schematic: a set's size is written under its name, not drawn to scale.

Use a [mindmap](mindmap-diagram.md) instead for a hierarchy, and a [pie chart](pie-chart.md) for shares of one whole.

## Example

Venn diagrams are built in PHP only:

<!-- example: ../examples/venn-diagram.php -->
```php
use Atelier\Diagram\Diagram;

$diagram = Diagram::venn()
    ->title('Web skills')
    ->set('Frontend', 42)
    ->set('Backend', 35)
    ->set('Ops', 18)
    ->regionLabel('A', 'CSS')
    ->regionLabel('B', 'SQL')
    ->regionLabel('C', 'Terraform')
    ->regionLabel('AB', 'HTTP')
    ->regionLabel('BC', 'Docker')
    ->regionLabel('ABC', 'Git')
    ->diagram();
```

Render it with `$diagram->toSvg()`. It gives the figure above.

## Mermaid syntax

This package has no Venn grammar: `Diagram::fromMermaid()` never returns a Venn diagram.

Mermaid has one, `venn-beta`. Its documentation has 8 examples; all 8 are rejected at the header:

```text
Mermaid "venn-beta" diagrams are not supported, expected "stateDiagram-v2", "stateDiagram", …
```

| Mermaid feature | Here | Write instead |
|---|---|---|
| `venn-beta` with `set` and `union` statements | rejected | the builder: `set()` for each set, `regionLabel()` for each labelled region |

## Builder API

`Diagram::venn()` returns a `VennDiagramBuilder`. Its methods return the builder, except `diagram()` and `build()`.

`set()`
: Adds a set. The first call is set `A`, the second `B`, the third `C`; a fourth throws.

  | Argument | Type | Description |
  |---|---|---|
  | `$label` | `string` | Set name. |
  | `$cardinality` | `?int` | Size of the set, written under its name in parentheses. It does not size the circle. |

`regionLabel()`
: Labels a region. Called again for the same region, the last label wins. A region name outside the list throws at once; a region naming a set never added throws at `build()`.

  | Argument | Type | Description |
  |---|---|---|
  | `$region` | `string` | `A`, `B` or `C` for a set alone; `AB`, `AC` or `BC` for two sets; `ABC` for all three. |
  | `$text` | `string` | Region label. |

`withLegend()`
: Adds a legend of the sets and their colours, below the circles, on the left. There is none by default.

`targetSize()`
: Fits the diagram to a fixed canvas instead of sizing the canvas to the circles. The circles shrink to leave the set names room. A target-size diagram draws no title and no legend.

  | Argument | Type | Description |
  |---|---|---|
  | `$width` | `float` | Canvas width, px; must be positive. |
  | `$height` | `float` | Canvas height, px; must be positive. |

`paddingPercent()`
: With `targetSize()` only: the margin inside the canvas, as a percentage of its width and height.

  | Argument | Type | Description |
  |---|---|---|
  | `$percent` | `float` | `0` by default; a negative value throws. |

`innerPaddingPercent()`
: With `targetSize()` only: shrinks the room each region label may take, by this percentage on each side.

  | Argument | Type | Description |
  |---|---|---|
  | `$percent` | `float` | `0` by default; a negative value throws. |

`circleStrokeWidth()`
: With `targetSize()` only: outlines the circles in `Theme::$nodeStrokeColor` at this width, instead of each set's accent at the theme's stroke width.

  | Argument | Type | Description |
  |---|---|---|
  | `$strokeWidth` | `float` | Stroke width, px; `0`, the default, keeps the accent outlines. A negative value throws. |

`title()`
: Sets the title, drawn above the circles.

  | Argument | Type | Description |
  |---|---|---|
  | `$title` | `string` | Title; a blank one throws. |

`diagram()`
: Builds the model and wraps it in a `Diagram`, ready for `toSvg()` or `saveSvg()`.

`build()`
: Returns the immutable `VennDiagram`. Fewer than two sets throws.

## Styling

No style statements: use a [theme](../guides/theming.md).

[Styling](../guides/styling.md) compares the style statements of every type.

## Layout and options

| Setting | Default | Effect |
|---|---|---|
| `title()` | none | title above the circles; not drawn with `targetSize()` |
| `withLegend()` | no legend | legend of the sets, below the circles; not drawn with `targetSize()` |
| `targetSize()` | the circles' size | a fixed canvas |
| `paddingPercent()`, `innerPaddingPercent()`, `circleStrokeWidth()` | `0` | take effect with `targetSize()` only |

Two sets instead of three, with the legend:

<!-- example: ../examples/venn-diagram-two-sets.php -->
```php
use Atelier\Diagram\Diagram;

$diagram = Diagram::venn()
    ->set('Frontend', 42)
    ->set('Backend', 35)
    ->regionLabel('A', 'CSS')
    ->regionLabel('B', 'SQL')
    ->regionLabel('AB', 'HTTP')
    ->withLegend()
    ->diagram();
```

<img src="../images/venn-diagram-two-sets.svg" alt="Two overlapping sets, Frontend and Backend, with the regions CSS, HTTP and SQL and a legend below">

How it is drawn (`Layout\Venn\VennLayoutEngine`):

- The geometry is fixed: two equal circles side by side, or three on an equilateral triangle, their centres 1.2 radius apart. Nothing is positioned by hand, and nothing is drawn to scale.
- Set names sit outside the circles, A and B above, C below, each with its size in a smaller line under it. Region labels sit near the middle of their region, wrapped inside the largest circle that fits it.
- The radius, 10 spacing units at first, grows up to 20 until every region label fits; past that a label takes a smaller font, then is cut short with an ellipsis. With `targetSize()`, when the names would leave the circles less than half the room they have without them, the names drop their size, then take a smaller font, then are left out.

## Themes

| Theme field | Used for |
|---|---|
| `accentColors` | one per set, in order: the circle's fill at 0.3 opacity, its outline, its legend swatch |
| `textColor` | set names |
| `mutedTextColor` | set sizes |
| `inkOn()` of the region's colour | region labels |
| `nodeStrokeColor` | circle outlines, with `targetSize()` and a `circleStrokeWidth()` |
| `backgroundColor` | the canvas, under the translucent circles |
| `fontFamily`, `fontSize`, `spacingUnit`, `strokeWidth` | text, radius, gaps and outlines |

`Theme::blueprint()` on the example: the circles over a navy grid, the labels in a monospace font.

<img src="../images/gallery/venn-diagram-blueprint.svg" alt="The three skill sets in the blueprint preset: translucent cyan, pink and violet circles over a navy grid, with monospace labels">

See [Theming](../guides/theming.md).

## Round-trip

None: a Venn diagram has no text form here. `toMermaid()` and `toMarkdown()` throw an `InvalidArgumentException`:

```text
Venn diagrams cannot be rendered to Mermaid: the Mermaid language has no Venn grammar.
```

The message predates Mermaid's `venn-beta`; what it means is that this package writes no Venn grammar. To keep a Venn diagram, keep the PHP that builds it.

## Errors

| You call | Exception message | Do instead |
|---|---|---|
| a fourth `set('Data')` | `A Venn diagram supports at most 3 sets, cannot add set "Data".` | two or three sets |
| `regionLabel('AD', 'x')` | `Unknown Venn region "AD", expected one of A, B, C, AB, AC, BC, ABC.` | a region from the list |
| `regionLabel('C', 'x')` with two sets | `Venn region "C" references set "C", but the diagram only defines sets A, B.` | a third `set()`, or a region of A and B |
| `build()` with one set | `A Venn diagram needs 2 or 3 sets, got 1.` | add a second set |
| `toMermaid()` | `Venn diagrams cannot be rendered to Mermaid: the Mermaid language has no Venn grammar.` | `toSvg()` |

The set and region errors are `Exception\InvalidDiagramException`; the target size, padding and `toMermaid()` errors are `Exception\InvalidArgumentException`. There is no parser, so no parser diagnostic applies.

Errors common to every type are in [Troubleshooting](../guides/troubleshooting.md).

## Model

`Atelier\Diagram\Venn\`, all `final readonly`:

- `VennDiagram`: `sets` (two or three), `title`, `regionLabels` (region => `Model\Label`), `showLegend`, `targetWidth`, `targetHeight`, `paddingPercent`, `innerPaddingPercent`, `circleStrokeWidth`. `VennDiagram::REGIONS` lists the region names.
- `VennSet`: `id` (`A`, `B` or `C`, in order), `label`, `cardinality`.
