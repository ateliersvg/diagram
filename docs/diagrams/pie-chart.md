---
order: 85
title: Pie chart
---
# Pie Charts

A pie chart splits a whole into labelled slices, each drawn in proportion to its value.

<figure class="diagram-intro">
<picture>
<source media="(prefers-color-scheme: dark)" srcset="../images/pie-chart-dark.svg">
<img src="../images/pie-chart.svg" alt="A pie chart of build time in five slices, with each value in the legend">
</picture>
<figcaption>The example below: five slices and their values, shown with showData.</figcaption>
</figure>

- [Overview](#overview)
- [Format](#format)
- [Builder API](#builder-api)
- [Options](#options)
- [Themes](#themes)
- [Parse](#parse)
- [Debug](#debug)

## Overview

The model lives in `Atelier\Diagram\Pie\`: `PieChart` (a non-empty list of slices, an optional `Title`, and `showData`) and `PieSlice` (`label`, `value`). All model classes are immutable.

Reach for it when a few parts make up one whole and their relative size is the point: where time or money goes, how a population divides. Values are in any unit; each slice is drawn as its share of their total.

## Format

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

This is the Mermaid `pie` grammar: a quoted label, a colon, and a number. `showData` puts each value next to its label in the legend. The title may also follow the header on its line, `pie title Where the build time goes`. Full grammar: [Mermaid support](../mermaid.md#pie-chart-subset).

## Builder API

`PieChartBuilder` (or `Diagram::pie()`, which returns it) is the one way to build the model:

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

`$diagram->toSvg()` returns the SVG of the figure above, `$diagram->toMermaid()` its Mermaid source.

`title()`
: Sets an optional title.

  | Argument | Type | Description |
  |---|---|---|
  | `$title` | `string` | Non-empty title. |

`showData()`
: Gives each value next to its label in the legend, as `Tests [42]`.

  | Argument | Type | Description |
  |---|---|---|
  | `$showData` | `bool` | `true` by default. |

`slice()`
: Adds a slice. An empty label, a label used twice, or a value below zero throws.

  | Argument | Type | Description |
  |---|---|---|
  | `$label` | `string` | Slice label, unique in the chart. |
  | `$value` | `float\|int` | Zero or more, in any unit. |

`diagram()`
: Builds the model and wraps it in a `Diagram`, ready for `toSvg()`, `saveSvg()` or `toMermaid()`.

`build()`
: Assembles the immutable `PieChart`. A chart without slices throws, and so does one whose values are all zero.

## Options

| Setting | Default | Effect |
|---|---|---|
| `title(string)` | none | centered heading above the pie |
| `showData()` | off | values in the legend |
| `Theme::spacingUnit` | per preset | pie radius (12 units), margins |

- **Order**: slices run clockwise from twelve o'clock in the order they were given; they are not sorted.
- **Labels**: a slice of 5% or more carries its rounded percentage; a narrower one is named only in the legend. A zero slice is listed in the legend and not drawn.

`Layout\Pie\PieLayoutEngine` draws each slice as an arc, a whole pie as a circle, and the legend to the right of the pie.

## Themes

Pie charts take `accentColors` for the first slices, then lighter and darker versions of them, as Mermaid derives `pie1` to `pie12`, so slices and their legend keep colors of their own: at least twelve on every preset but `mono()`, which has its six grays. Past that, colors repeat, never on neighbouring slices, and a repeated slice and its legend swatch are hatched in `inkOn()` of their color, so the legend still names each slice. Slices of no value are not drawn and do not count in the colors' round, so the last drawn slice never shares the first one's color. Slices are outlined in `backgroundColor` and their percentages written in `inkOn()` of the slice; the legend uses `mutedTextColor`, the title `textColor`.

All presets apply (`Theme::default()`, `dark()`, `blueprint()`, `mono()`, `neutral()`). See [Theming](../theming.md).

<img src="../images/pie-chart-theme.svg" alt="The same pie chart in the mono preset">

`Theme::mono()` on the same slices: six grays, so five slices still differ.

## Parse

Header keyword: `pie`.

```php
$diagram = Diagram::fromMermaid($source);        // throws ParseException
$result  = Diagram::tryFromMermaid($source);      // non-throwing ParseResult
```

`toMermaid()` / `toMarkdown()` serialize a built model back, with the title on its own line and each value in the shortest digits that read back the same. A label holding a double quote or a line break is rejected. Full grammar and round-trip rules: [Mermaid support](../mermaid.md#pie-chart-subset).

## Debug

On a rejected source, inspect `ParseResult::getDiagnostic()` (a `ParserDiagnostic` with a message, a stable `code`, and a source span) or catch `ParseException` (`getLineNumber()`, `getSourceLine()`). Render a code frame with `ParserDiagnosticFormatter`:

```php
$result = Diagram::tryFromMermaid($source);
if ($result->isFailure()) {
    echo \Atelier\Diagram\Parser\Support\ParserDiagnosticFormatter::format($result->getDiagnostic());
}
```

See [parser diagnostics](../mermaid.md#debugging).
