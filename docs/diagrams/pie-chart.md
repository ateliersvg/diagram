---
order: 85
title: Pie chart
description: Labelled values drawn as slices of a whole, with a legend. Mermaid pie syntax, PHP builder, layout, themes and errors.
---
# Pie charts

A pie chart splits a whole into labelled slices, each drawn in proportion to its value.

<figure class="diagram-intro">
<picture>
<source media="(prefers-color-scheme: dark)" srcset="../images/pie-chart-dark.svg">
<img src="../images/pie-chart.svg" alt="A pie chart of build time in five slices, with each value in the legend">
</picture>
<figcaption>The example below: five slices and their values, shown with showData.</figcaption>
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

Use a pie chart for the parts of one whole when there are few of them: where the build time goes, how a budget splits. The legend can show each value, and slices of 5% or more show their percentage.

A pie chart is a poor fit for values that are not parts of one whole, for many small values, and for values over time.

## Example

<!-- example: ../examples/pie-chart.mmd -->
```mermaid
pie showData
    title Where the build time goes
    "Tests" : 42
    "Static analysis" : 21
    "Dependencies" : 18
    "Docs" : 11
    "Packaging" : 8
```

The same chart, built in PHP:

<!-- example: ../examples/pie-chart.php -->
```php
use Atelier\Diagram\Diagram;

$diagram = Diagram::pie()
    ->title('Where the build time goes')
    ->showData()
    ->slice('Tests', 42)
    ->slice('Static analysis', 21)
    ->slice('Dependencies', 18)
    ->slice('Docs', 11)
    ->slice('Packaging', 8)
    ->diagram();
```

Render either one with `$diagram->toSvg()`, or `Diagram::fromMermaid($source)->toSvg()` for the Mermaid text. Both give the figure above.

## Mermaid syntax

Header: `pie`, then optionally `showData`, then optionally `title Text`, on the same line.

| Statement | Meaning |
|---|---|
| `pie showData` | the legend shows each value: `Tests [42]` |
| `title Where the build time goes` | title, on the header line or on its own line |
| `"Tests" : 42` | a slice: its label in double quotes, then its value |
| `'Docs' : 10.5` | a label may be in single quotes |

- A value is written as Mermaid reads it: `42`, `0`, `42.5`; never `.5` or `1e3`.
- A value is zero or more, and at least one is above zero.
- Two slices cannot share a label.
- Slices are drawn in the order written; they are not sorted.

Style statements are rejected in both modes: lenient mode drops nothing in a pie chart.

**Not supported.** Mermaid's documentation has 2 pie examples, and both read as written. What Mermaid reads and this package does not:

| Mermaid feature | Here | Write instead |
|---|---|---|
| two slices with the same label | rejected | one slice per label |
| values that are all zero | rejected | at least one value above zero |
| `config: pie:` (`textPosition`, `donutHole`, `highlightSlice`) and `themeVariables` in the frontmatter | ignored, with a warning | a [theme](../guides/theming.md) |

## Builder API

`Diagram::pie()` returns a `PieChartBuilder`. Its methods return the builder, except `diagram()` and `build()`.

`slice()`
: Adds a slice. An empty label, a label already used and a negative value throw.

  | Argument | Type | Description |
  |---|---|---|
  | `$label` | `string` | Slice label, shown in the legend. |
  | `$value` | `int` or `float` | Zero or more. |

`showData()`
: Shows each value in the legend, after its label: `Tests [42]`.

  | Argument | Type | Description |
  |---|---|---|
  | `$showData` | `bool` | `true` by default. |

`title()`
: Sets the title, drawn above the chart and written as a `title` statement.

  | Argument | Type | Description |
  |---|---|---|
  | `$title` | `string` | Title; a blank one throws. |

`diagram()`
: Builds the model and wraps it in a `Diagram`, ready for `toSvg()`, `saveSvg()` or `toMermaid()`.

`build()`
: Returns the immutable `PieChart`. A chart without a slice throws, and so does one whose values are all zero.

## Styling

No style statements: a pie chart rejects `classDef`, `class` and `style`, in both modes. Use a [theme](../guides/theming.md).

[Styling](../guides/styling.md) compares the style statements of every type.

## Layout and options

| Setting | Default | Effect |
|---|---|---|
| `title()` / `title` | none | title above the chart |
| `showData()` / `showData` | off | values in the legend |
| `Theme::$spacingUnit` | per preset | radius (12 units), margins, legend spacing |

How it is drawn (`Layout\Pie\PieLayoutEngine`):

- Slices run clockwise from 12 o'clock, in the order written. A slice that holds the whole total is drawn as a circle.
- A slice of 5% or more shows its share inside it, rounded to a whole percent.
- The legend is to the right of the pie, one swatch and label per slice. A slice of zero is in the legend but not drawn.

## Themes

| Theme field | Used for |
|---|---|
| `accentColors` | one per slice and its swatch, then lighter and darker versions past the last accent |
| `backgroundColor` | the canvas, and the line between slices |
| `mutedTextColor` | legend labels |
| `textColor` | the title |
| `fontFamily`, `fontSize`, `spacingUnit`, `strokeWidth` | text, size and lines |

Percentages are written in `inkOn()` of their slice. When a chart has more slices than the theme has colours, a colour comes back, never on a neighbour of a slice that has it, and the repeat and its swatch are hatched in `inkOn()` of the colour. Slices of zero, drawn only in the legend, take the colours after those of the drawn slices.

`Theme::mono()` on the example: six grays, so five slices still differ.

<img src="../images/gallery/pie-chart-mono.svg" alt="The build time pie chart in the mono preset: five slices in grays from black to light gray">

See [Theming](../guides/theming.md).

## Round-trip

`$diagram->toMermaid()` on the example writes it back unchanged:

```mermaid
pie showData
    title Where the build time goes
    "Tests" : 42
    "Static analysis" : 21
    "Dependencies" : 18
    "Docs" : 11
    "Packaging" : 8
```

- The title is written on its own line, after `pie` or `pie showData`.
- Labels are written in double quotes, so `'Docs'` comes back as `"Docs"`.
- A value is written in its shortest exact form: `85.50` comes back as `85.5`.
- `toMermaid()` rejects a label holding a double quote or a line break.

## Errors

| You write | Message | Write instead |
|---|---|---|
| `"Refunds" : -3` | `Pie slice "Refunds" must have a value of zero or more, got -3` | a value of zero or more |
| `"Tests" : 42` twice | `Duplicate pie slice "Tests"` | one slice per label |
| only `"Tests" : 0` | `Pie chart values must not all be zero` | at least one value above zero |
| `"Docs" : .5` | `Unsupported pie chart syntax` | `"Docs" : 0.5` |
| `Tests : 42` | `Unsupported pie chart syntax` | a quoted label: `"Tests" : 42` |

The table quotes the diagnostic's message; `ParseException::getMessage()` adds the place, as in ` at line 1: "pie"`. Every message carries a code, such as `parser.semantic_error`. See [parser diagnostics](../reference/mermaid.md#diagnostics).

[Troubleshooting](../guides/troubleshooting.md) lists the common errors of every type, and their fixes.

## Model

`Atelier\Diagram\Pie\`, all `final readonly`:

- `PieChart`: `slices` (at least one), `title`, `showData`; `total()` sums the values.
- `PieSlice`: `label`, `value` (a `float`).
