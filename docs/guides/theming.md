---
order: 30
title: Theming
description: The five presets and their values, the with*() methods, a theme of your own, Mermaid's theme setting, colours from CSS variables, background patterns and contrast.
---
# Theming

A `Theme` holds every visual setting: colours, font, spacing and stroke width. Pass one to `toSvg()`:

```php
use Atelier\Diagram\Diagram;
use Atelier\Diagram\Theme\Theme;

echo Diagram::fromMermaid($source)->toSvg(Theme::dark());
```

- [Which theme is used](#which-theme-is-used)
- [Presets](#presets)
- [Change one setting](#change-one-setting)
- [A theme of your own](#a-theme-of-your-own)
- [Mermaid themes](#mermaid-themes)
- [Colours from CSS variables](#colours-from-css-variables)
- [Background pattern](#background-pattern)
- [Contrast](#contrast)

Styles set on single elements (`classDef`, `style`…) are covered in [Styling](styling.md). Every type in every preset is in the [gallery](../gallery.md).

## Which theme is used

`toSvg()`, `toSvgDocument()` and `saveSvg()` take an optional theme. Without one, they use the diagram's own theme, then `Theme::default()`:

```php
use Atelier\Diagram\Diagram;
use Atelier\Diagram\Theme\Theme;

$diagram = Diagram::fromMermaid($source);

$diagram->toSvg();                                  // the source's theme, or Theme::default()
$diagram->toSvg(Theme::mono());                     // mono, whatever the source says
$diagram->withTheme(Theme::dark())->toSvg();        // the diagram's own theme: dark
$diagram->withTheme(Theme::dark())->getTheme();     // the theme set with withTheme(), or by the source
```

A diagram gets its own theme from `withTheme()`, or from its Mermaid source: see [Mermaid themes](#mermaid-themes). `getTheme()` returns it, or null. The layout engines read the theme while they place things; the renderers never see it.

## Presets

Five presets. The same example, a state diagram, in each:

| `default()` | `dark()` |
|---|---|
| <img src="../images/state-diagram.svg" alt="The order lifecycle state diagram on white, slate outlines"> | <img src="../images/state-diagram-dark.svg" alt="The same diagram on deep navy, cyan outlines"> |
| **`blueprint()`** | **`mono()`** |
| <img src="../images/gallery/state-diagram-blueprint.svg" alt="The same diagram on a navy grid, white outlines and monospace text"> | <img src="../images/gallery/state-diagram-mono.svg" alt="The same diagram in black and gray on white"> |
| **`neutral()`** | |
| <img src="../images/gallery/state-diagram-neutral.svg" alt="The same diagram on warm paper, taupe outlines"> | |

The values each preset sets (`tests/Docs/ThemePresetsTest` checks this table against the code):

<!-- preset-values -->
| Field | `default()` | `dark()` | `blueprint()` | `mono()` | `neutral()` |
|---|---|---|---|---|---|
| `backgroundColor` | `#ffffff` | `#020617` | `#06182b` | `#ffffff` | `#f5f3ef` |
| `nodeFillColor` | `#f1f5f9` | `#111827` | `#08243d` | `#ffffff` | `#e4ded4` |
| `nodeStrokeColor` | `#334155` | `#67e8f9` | `#e6fbff` | `#111111` | `#7d7567` |
| `edgeColor` | `#334155` | `#67e8f9` | `#e6fbff` | `#111111` | `#655e53` |
| `textColor` | `#1e293b` | `#f8fafc` | `#ffffff` | `#111111` | `#201f1c` |
| `mutedTextColor` | `#5b6577` | `#94a3b8` | `#bae6fd` | `#4b5563` | `#5f594f` |
| `accentColors` | `#2563eb #d97706 #db2777 #dc2626 #0f766e #15803d` | `#22d3ee #fbbf24 #34d399 #a78bfa #fb7185 #f97316` | `#67e8f9 #f472b6 #818cf8 #86efac #fcd34d #fdba74` | `#4b5563 #8b919a #262a30 #6b7280 #374151 #111111` | `#9a4f2e #3f5f7f #7a8f72 #74466a #ac8017 #3d6b66` |
| `fontFamily` | `Helvetica, Arial, sans-serif` | `Helvetica, Arial, sans-serif` | `ui-monospace, SFMono-Regular, Menlo, Consolas, monospace` | `system-ui, -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif` | `Optima, Candara, "Gill Sans", sans-serif` |
| `fontSize` | `14` | `14` | `13` | `14` | `14` |
| `spacingUnit` | `8` | `8` | `8` | `8` | `8` |
| `strokeWidth` | `1.5` | `1.8` | `0.95` | `1.6` | `1` |
| `backgroundPattern` | none | none | grid | none | none |
<!-- /preset-values -->

A preset sets the font and the stroke width as well as the colours. Text is measured with the same width table for every font except a `monospace` one, which gets a wider floor: `blueprint()` draws wider boxes than the others, as in the figures above.

## Change one setting

A theme is immutable. Each `with*()` method returns a copy with one setting changed, checked as the constructor checks it:

```php
use Atelier\Diagram\Theme\Theme;

$theme = Theme::dark()
    ->withAccentColors(['#e64980', '#4dabf7', '#40c057', '#fab005', '#7950f2', '#fd7e14'])
    ->withFont('Inter, sans-serif', 15.0);
```

| Method | Changes |
|---|---|
| `withBackgroundColor(string)` | `backgroundColor`: the canvas, and the halo behind edge labels |
| `withNodeFillColor(string)` | `nodeFillColor` |
| `withNodeStrokeColor(string)` | `nodeStrokeColor`; the edges too, while `edgeColor` is not set |
| `withEdgeColor(?string)` | `edgeColor`; null makes it follow `nodeStrokeColor` again |
| `withTextColor(string)` | `textColor` |
| `withMutedTextColor(string)` | `mutedTextColor` |
| `withAccentColors(list<string>)` | `accentColors`; an empty list throws |
| `withFont(string $family, ?float $size = null)` | `fontFamily`, and `fontSize` when given |
| `withFontSize(float)` | `fontSize` |
| `withSpacingUnit(float)` | `spacingUnit`: every gap is a multiple of it |
| `withStrokeWidth(float)` | `strokeWidth`: outlines and edges derive from it |
| `withMinNodeSize(?float $width, ?float $height)` | `minNodeWidth` and `minNodeHeight`; null drops a minimum |
| `withBackgroundPattern(?BackgroundPattern)` | `backgroundPattern`; null drops it |

`fontSize`, `spacingUnit`, `strokeWidth` and the minimum sizes must be positive, and `edgeColor` must not be blank: anything else throws an `InvalidArgumentException`.

## A theme of your own

Construct one with named arguments. `strokeWidth` defaults to 1.5, `edgeColor` to the outline colour:

```php
use Atelier\Diagram\Diagram;
use Atelier\Diagram\Theme\Theme;

$theme = new Theme(
    backgroundColor: '#0f172a',
    nodeFillColor: '#1e293b',
    nodeStrokeColor: '#94a3b8',
    textColor: '#f1f5f9',
    mutedTextColor: '#94a3b8',
    accentColors: ['#60a5fa', '#f87171', '#4ade80', '#fbbf24', '#c084fc', '#2dd4bf'],
    fontFamily: 'Helvetica, Arial, sans-serif',
    fontSize: 14.0,
    spacingUnit: 8.0,
);

Diagram::fromMermaid($source)->saveSvg('diagram.svg', $theme);
```

| Field | Used for |
|---|---|
| `backgroundColor` | the canvas; the halo behind edge labels; text on a fill where it reads better than `textColor` |
| `nodeFillColor`, `nodeStrokeColor` | boxes: nodes, states, classes, entities, cards… |
| `edgeColor` | connectors: edges, arrowheads, messages, relations, ER cardinalities, pseudo-states, mindmap branches |
| `textColor`, `mutedTextColor` | main text; secondary text such as edge labels, legends, commit ids and subgraph titles |
| `accentColors` | colours by series: git branches, Venn sets, pie slices, gantt, timeline and journey sections, kanban columns, typed architecture and C4 nodes, mindmap branches |
| `fontFamily`, `fontSize` | every text; titles are 1.15 times larger, captions smaller |
| `spacingUnit` | every gap |
| `strokeWidth` | outlines and edges |
| `minNodeWidth`, `minNodeHeight` | the smallest box, where a layout draws boxes |
| `backgroundPattern` | a grid or dots behind the drawing |

Each type page has a Themes section that says which fields it reads. Past the accents, pie slices and the sections of gantt, timeline, journey and kanban diagrams take lighter and darker versions of them; give six or more accents that differ from each other and from the background.

## Mermaid themes

A Mermaid source can name a theme, in its frontmatter or an init directive:

```mermaid
---
config:
  theme: dark
---
flowchart LR
    A --> B
```

`default`, `dark` and `neutral` select the presets of the same name, as the diagram's own theme. `forest` and `base` have no preset: the diagram keeps the default, and `ParseResult::getWarnings()` lists `Ignored theme forest`. `%%{init: {"theme": "dark"}}%%` wins over the frontmatter, as in Mermaid. A theme passed to `toSvg()` wins over both.

`toMermaid()` writes the diagram's theme back as `config: theme:` when it is one of those three presets.

Mermaid's `neutral` is grayscale, for print. `Theme::neutral()` is warm paper with earth accents. For grayscale, pass `Theme::mono()`.

`themeVariables` are not read; each one is a warning. Their equivalents:

| Mermaid theme variable | Theme method |
|---|---|
| `background` | `withBackgroundColor()` |
| `primaryColor` | `withNodeFillColor()` |
| `primaryBorderColor` | `withNodeStrokeColor()` |
| `lineColor` | `withEdgeColor()` |
| `primaryTextColor` | `withTextColor()` |
| `fontFamily`, `fontSize` | `withFont($family, $size)` |

## Colours from CSS variables

A colour is any string the SVG viewer reads, so it can be a CSS variable with a fallback. Inline in an HTML page, the SVG then follows the page's colours, its dark mode included:

```php
use Atelier\Diagram\Diagram;
use Atelier\Diagram\Theme\Theme;

$theme = Theme::default()
    ->withBackgroundColor('var(--diagram-bg, #ffffff)')
    ->withNodeFillColor('var(--diagram-fill, #f1f5f9)')
    ->withNodeStrokeColor('var(--diagram-stroke, #334155)')
    ->withTextColor('var(--diagram-text, #1e293b)')
    ->withMutedTextColor('var(--diagram-muted, #5b6577)');

echo Diagram::fromMermaid($source)->toSvg($theme);
```

```css
:root {
    --diagram-bg: #ffffff;
    --diagram-fill: #f1f5f9;
    --diagram-stroke: #334155;
    --diagram-text: #1e293b;
    --diagram-muted: #5b6577;
}

@media (prefers-color-scheme: dark) {
    :root {
        --diagram-bg: #020617;
        --diagram-fill: #111827;
        --diagram-stroke: #67e8f9;
        --diagram-text: #f8fafc;
        --diagram-muted: #94a3b8;
    }
}
```

What to know:

- The variables reach an SVG inlined in the page. An SVG in an `<img>` is a separate document: it always draws the fallbacks. For `<img>`, use two files and a `<picture>`; see [Embedding](embedding.md#dark-mode).
- Edge labels sit on a halo of `backgroundColor`. Set it to a variable as well, or the halos stay the fallback colour on a page that changes its background.
- Contrast checks and `inkOn()` read the fallback: choose fallbacks that read well together.
- A tool that reads the SVG on its own, such as `rsvg-convert`, draws the fallbacks.

## Background pattern

A theme can carry a `Scene\BackgroundPattern`, drawn over the background colour and under the diagram. The SVG gets a `<pattern>` with plain values, so it converts to PNG like the rest:

```php
use Atelier\Diagram\Scene\BackgroundPattern;
use Atelier\Diagram\Scene\PatternKind;
use Atelier\Diagram\Theme\Theme;

$theme = Theme::default()->withBackgroundPattern(new BackgroundPattern(
    PatternKind::Grid,
    '#cbd5e1',
    size: 16.0,          // the cell, px
    lineWidth: 0.5,
    opacity: 0.6,
    majorColor: '#94a3b8',
    majorSize: 80.0,     // 0 leaves out the major grid
));
```

`PatternKind::Dots` draws one dot per cell instead; `lineWidth` is then the dot's radius. `Theme::blueprint()` has a minor and a major grid.

## Contrast

Text drawn on a colour (pie percentages, gantt bars, timeline dates, journey scores, ER and requirement headers, architecture badges, the mindmap root, Venn regions, sequence numbers) takes `Theme::inkOn($fill)`: `textColor` or `backgroundColor`, whichever contrasts more with the fill (WCAG). So does the text of a node styled with a `fill` and no `color`. A tie, or a colour it cannot read, gives `textColor`.

`Theme\Contrast` computes it: `ratio($a, $b)` (1 to 21), `luminance($color)`, `over($color, $opacity, $base)` for a translucent fill, and `distance($a, $b)`, how far apart two colours look (CIE76). It reads hex, CSS colour names, `rgb()`, `hsl()` and the fallback of `var(--name, fallback)`; anything else gives null.

Every preset meets these ratios:

| Pair | Minimum | Lowest in a preset |
|---|---|---|
| `textColor` and `mutedTextColor` on the background and the node fill | 4.5 | 5.18 (neutral muted text on fill) |
| `nodeStrokeColor` on the background and the node fill | 3 | 3.40 (neutral outline on fill) |
| `edgeColor` on the background | 4.5, as it also colours ER cardinalities | 5.78 (neutral) |
| each accent on the background | 3 | 3.16 (neutral `#7a8f72`) |
| `inkOn(accent)` on each accent | 4.5 | 4.59 (default `#d97706`, with dark text) |

Neighbouring accents also stay apart for colour-blind readers: at least 20 apart (CIE76) under deuteranopia and protanopia on the coloured presets, the last and the first included, since a pie's last slice meets its first; 18 between neighbouring `mono()` grays. See [Accessibility](accessibility.md).
