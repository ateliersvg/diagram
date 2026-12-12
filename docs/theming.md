---
order: 30
---
# Theming

`Atelier\Diagram\Theme\Theme` holds every visual decision: colors, font, spacing, stroke width. Layout engines read the theme while positioning; by the time a Scene exists, all styling is resolved into node styles. Renderers never see the theme.

Every facade exit takes an optional theme. Without one, it uses the diagram's own theme, then `Theme::default()`:

```php
Diagram::of($model)->toSvg();                          // default theme
Diagram::of($model)->toSvg($theme);                    // custom theme
Diagram::of($model)->withTheme($theme)->toSvg();       // the diagram's own theme
Diagram::fromMermaid($source)->toSvg();                // the theme the source sets, if any
```

A diagram gets its own theme from `withTheme()`, or from the Mermaid source: frontmatter `config: theme:` or an `%%{init: {"theme": "dark"}}%%` directive. Mermaid's `default`, `dark` and `neutral` map to the presets of the same name; `forest` and `base` have none and are reported as a warning. See [Mermaid](reference/mermaid.md#theme). `getTheme()` returns the diagram's own theme, or null.

## Fields

`Theme` is `final readonly`; all fields are public.

| Field | Type | Role |
|---|---|---|
| `backgroundColor` | `string` | diagram background |
| `nodeFillColor` | `string` | default node fill (state boxes, badges) |
| `nodeStrokeColor` | `string` | default node outline |
| `edgeColor` | `string` | connectors: edges, arrowheads, sequence messages and autonumber discs, class and ER relations, ER cardinalities, state pseudo-states, mindmap branches. Constructor argument `?string $edgeColor = null`, the last one; null follows `nodeStrokeColor` |
| `textColor` | `string` | primary text |
| `mutedTextColor` | `string` | secondary text (edge labels, legends, commit ids) |
| `accentColors` | `list<string>` | non-empty; cycled for git branch lanes, Venn circles and typed architecture/C4 nodes; pie slices, gantt, timeline and journey sections and kanban columns take them first, then lighter and darker versions of them |
| `fontFamily` | `string` | font family for all text |
| `fontSize` | `float` | base font size, px (titles 1.15×, captions smaller) |
| `spacingUnit` | `float` | base spacing unit, px; all layout gaps are multiples of it |
| `strokeWidth` | `float` | base stroke width, px (default `1.5`); outlines and edges derive from it |
| `minNodeWidth` | `float|null` | optional minimum node width, px, used by layouts that support box nodes |
| `minNodeHeight` | `float|null` | optional minimum node height, px, used by layouts that support box nodes |
| `backgroundPattern` | `Scene\BackgroundPattern|null` | optional canvas decoration (grid or dots) painted behind the nodes |

Colors are plain strings: `#rrggbb` or CSS named colors. The constructor throws `InvalidArgumentException` for an empty `accentColors` list, a blank `edgeColor`, or non-positive `fontSize`, `spacingUnit`, `strokeWidth`, `minNodeWidth`, or `minNodeHeight`.

## Built-in themes

| Factory | Look |
|---|---|
| `Theme::default()` | light: white background, slate text, six accent colors, Helvetica at 14px, 8px spacing unit |
| `Theme::dark()` | deep navy background, light text, cyan outlines, six saturated accents; same sizes as `default()` |
| `Theme::blueprint()` | technical-drawing: navy field with a cyan minor grid and a heavier major grid, mono text, thin strokes |
| `Theme::mono()` | grayscale ink: white field, near-black outlines and text, six grays as accents |
| `Theme::neutral()` | warm paper: soft beige field, sand nodes, taupe outlines, darker connectors, six earth accents |

| Preset | Background | Node fill | Outline | Edge | Text | Muted text | Accents |
|---|---|---|---|---|---|---|---|
| `default()` | `#ffffff` | `#f1f5f9` | `#334155` | outline | `#1e293b` | `#5b6577` | `#2563eb #d97706 #db2777 #dc2626 #0f766e #15803d` |
| `dark()` | `#020617` | `#111827` | `#67e8f9` | outline | `#f8fafc` | `#94a3b8` | `#22d3ee #fbbf24 #34d399 #a78bfa #fb7185 #f97316` |
| `blueprint()` | `#06182b` | `#08243d` | `#e6fbff` | outline | `#ffffff` | `#bae6fd` | `#67e8f9 #f472b6 #818cf8 #86efac #fcd34d #fdba74` |
| `mono()` | `#ffffff` | `#ffffff` | `#111111` | outline | `#111111` | `#4b5563` | `#4b5563 #8b919a #262a30 #6b7280 #374151 #111111` |
| `neutral()` | `#f5f3ef` | `#e4ded4` | `#7d7567` | `#655e53` | `#201f1c` | `#5f594f` | `#9a4f2e #3f5f7f #7a8f72 #74466a #ac8017 #3d6b66` |

One state machine, five presets. Same model, same call: only the argument to `toSvg()` changed. A preset also sets the font, its size, the spacing unit and the stroke width, so the drawing can change size with it.

<div class="figure-grid">
<figure><img src="images/theme-default.svg" alt="A state machine on a white field with slate text"><figcaption><code>default()</code></figcaption></figure>
<figure><img src="images/theme-dark.svg" alt="The same state machine on a deep navy field with cyan outlines"><figcaption><code>dark()</code></figcaption></figure>
<figure><img src="images/theme-blueprint.svg" alt="The same state machine as a technical drawing on a navy grid"><figcaption><code>blueprint()</code></figcaption></figure>
<figure><img src="images/theme-mono.svg" alt="The same state machine in grayscale, with no accent hue"><figcaption><code>mono()</code></figcaption></figure>
<figure><img src="images/theme-neutral.svg" alt="The same state machine on warm beige paper with taupe outlines"><figcaption><code>neutral()</code></figcaption></figure>
</div>

These five carry their own colours, which is why they do not follow the page theme the way the other figures in this documentation do. That is the point of a preset: it decides the palette instead of inheriting one.

## Contrast

Text drawn on a colored fill (pie percentages, gantt bars, timeline dates, journey scores, ER and requirement headers, architecture badges, the mindmap root, Venn regions, sequence autonumbers) takes `Theme::inkOn($fill)`: `textColor` or `backgroundColor`, whichever has the higher WCAG contrast ratio with the fill. A `style` or `classDef` that sets `fill` without `color`, in a flowchart, state, class, ER or block diagram, gets the same choice. Ties, and fills it cannot read, give `textColor`.

`Theme\Contrast` computes the ratios: `ratio($a, $b)` (1 to 21), `luminance($color)`, `over($color, $opacity, $base)` for a translucent fill, and `distance($a, $b)`, how far apart two colors look (CIE76, 0 for the same color). It reads hex, CSS named colors, `rgb()`, `hsl()`, and the fallback of `var(--name, fallback)`; anything else gives null.

Every preset meets these ratios:

| Pairing | Minimum | Lowest preset value |
|---|---|---|
| `textColor` and `mutedTextColor` on background and node fill | 4.5 | 5.18 (neutral muted text on fill) |
| `nodeStrokeColor` on background and node fill | 3 | 3.40 (neutral outline on fill) |
| `edgeColor` on background | 4.5, as it also colors ER cardinalities | 5.78 (neutral) |
| each accent on background | 3 | 3.16 (neutral `#7a8f72`) |
| `inkOn(accent)` on each accent | 4.5 | 4.59 (default `#d97706`, with dark text) |

Neighbouring accents stay apart under deuteranopia and protanopia as well as for normal vision, and so does the first accent from every other, since a pie's last slice meets its first: at least 20 (CIE76) on the colored presets, so adjacent pie slices and sections differ; neighbouring `mono()` grays, the last and the first included, stay 18 apart. The first accent, the one a single series takes, is never the text or outline color; on `mono()` the ink itself comes last. Past the accents, pie slices, gantt, timeline and journey sections and kanban columns take lighter, then darker versions of them, as Mermaid derives its twelve pie colors from three, each kept only when it stands apart from the colors before it and from the background, reaches 3:1 against the background, and when `inkOn()` text reads on it at 4.5:1; a derived color follows one it differs from by 25 or more when one is left to choose. When none is left (`mono()` has its six grays only), colors repeat, never on two neighbours, the last and the first included; a pie hatches a repeated slice and its legend swatch, at 45 degrees the first time round and -45 after, so each slice still pairs with its swatch. For a palette of your own, give at least six accents, each 3:1 on the background and with `textColor` or `backgroundColor` at 4.5:1 on it.

## A custom theme

A theme is immutable. Each `with*()` method returns a copy with one setting changed, checked like the constructor checks it:

```php
$theme = Theme::dark()
    ->withAccentColors(['#e64980', '#4dabf7'])
    ->withFont('Inter, sans-serif');
```

| Method | Changes |
|---|---|
| `withBackgroundColor(string)` | `backgroundColor` |
| `withNodeFillColor(string)` | `nodeFillColor` |
| `withNodeStrokeColor(string)` | `nodeStrokeColor`; also the edges while `edgeColor` is not set |
| `withEdgeColor(?string)` | `edgeColor`; null follows `nodeStrokeColor` again |
| `withTextColor(string)` | `textColor` |
| `withMutedTextColor(string)` | `mutedTextColor` |
| `withAccentColors(list<string>)` | `accentColors` |
| `withFont(string $family, ?float $size = null)` | `fontFamily`, and `fontSize` when given |
| `withFontSize(float)` | `fontSize` |
| `withSpacingUnit(float)` | `spacingUnit` |
| `withStrokeWidth(float)` | `strokeWidth` |
| `withMinNodeSize(?float $width, ?float $height)` | `minNodeWidth` and `minNodeHeight`; null drops a minimum |
| `withBackgroundPattern(?BackgroundPattern)` | `backgroundPattern`; null drops it |

For a theme of your own from scratch, construct one with named arguments:

```php
use Atelier\Diagram\Diagram;
use Atelier\Diagram\Theme\Theme;

$dark = new Theme(
    backgroundColor: '#0f172a',
    nodeFillColor: '#1e293b',
    nodeStrokeColor: '#94a3b8',
    textColor: '#f1f5f9',
    mutedTextColor: '#94a3b8',
    accentColors: ['#60a5fa', '#f87171', '#4ade80', '#fbbf24'],
    fontFamily: 'Helvetica, Arial, sans-serif',
    fontSize: 14.0,
    spacingUnit: 8.0,
);

Diagram::of($model)->saveSvg('dark.svg', $dark);
```

Increasing `spacingUnit` spreads the whole layout proportionally; increasing `fontSize` grows nodes with their labels. Use `minNodeWidth` / `minNodeHeight` when a style needs consistent box geometry: supported layout engines account for these dimensions before computing gaps, edge endpoints, and arrowheads.

## Background pattern

A theme can carry a `Scene\BackgroundPattern` painted behind the nodes, on top of the solid `backgroundColor`. The facade transfers it onto the `Scene`, and the SVG renderer emits it as a concrete `<pattern>` (no CSS variables), so it rasterizes like any other output. The pattern remains renderer-agnostic data rather than SVG-specific configuration.

```php
use Atelier\Diagram\Scene\BackgroundPattern;
use Atelier\Diagram\Scene\PatternKind;
use Atelier\Diagram\Theme\Theme;

$grid = new BackgroundPattern(
    PatternKind::Grid,
    '#67e8f9',
    size: 16.0,           // minor cell, px
    lineWidth: 0.45,
    opacity: 0.26,
    majorColor: '#e6fbff', // optional heavier layer
    majorSize: 80.0,       // 0 disables the major layer
);

$theme = new Theme(/* ...palette... */, backgroundPattern: $grid);
```

`PatternKind::Dots` draws one dot per cell (`lineWidth` is the dot radius) instead of grid lines. `Theme::blueprint()` ships a minor/major grid out of the box.

Low-level `Scene\Style\ShapeStyle` also carries renderer-agnostic stroke details such as line caps and joins, and an optional `hatch` color and `hatchAngle` that draw lines over the fill (an SVG `<pattern>`). `ShapeStyle::stroked()` defaults to rounded caps and joins so common routes and connector paths render softly without every layout engine repeating that policy.
