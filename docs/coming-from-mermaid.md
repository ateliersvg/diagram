---
order: 15
title: Coming from Mermaid
description: What reads the same as in Mermaid, what differs (line breaks, themes, directives, lenient mode, unsupported features), and how to check your sources with tryFromMermaid().
---
# Coming from Mermaid

`Diagram::fromMermaid()` reads Mermaid text and draws SVG in PHP, without a browser. Most sources read as written. This page lists what differs, and how to check a set of sources before you switch.

- [What reads the same](#what-reads-the-same)
- [What differs](#what-differs)
- [Check your sources](#check-your-sources)
- [Themes and directives](#themes-and-directives)
- [Unsupported features, by type](#unsupported-features-by-type)

## What reads the same

- **Sixteen diagram types**, under Mermaid's headers: `flowchart` and `graph`, `stateDiagram-v2`, `sequenceDiagram`, `classDiagram`, `erDiagram`, `requirementDiagram`, `C4Context`, `C4Container` and `C4Component`, `architecture-beta`, `block-beta`, `gantt`, `timeline`, `gitGraph`, `journey`, `pie`, `mindmap` and `kanban`.
- **The frontmatter**: `title`, and `config: theme:`.
- **`accTitle` and `accDescr`**, written to the SVG as `<title>` and `<desc>`.
- **`%%` comments** and the `;` that ends a statement where Mermaid reads one.
- **`<br>` in labels**, in the grammars where Mermaid breaks on it. See [line breaks](reference/mermaid.md#line-breaks).
- **Style statements**: `classDef`, `class`, `:::`, `style` and `linkStyle` in flowcharts; `classDef`, `class` and `style` in state, class, ER and block diagrams.

Of the 379 examples on Mermaid's syntax pages, 194 read as written and 15 more in lenient mode. The [compatibility matrix](reference/mermaid.md#compatibility-matrix) gives the numbers per type.

`toMermaid()` writes a diagram back as Mermaid that Mermaid reads, so a source can go both ways.

## What differs

**Strict by default.** Mermaid often skips what it does not understand. Here, a statement outside the grammar throws a `ParseException` with its line, so nothing is left out without you knowing:

```php
use Atelier\Diagram\Diagram;
use Atelier\Diagram\Exception\ParseException;

try {
    Diagram::fromMermaid("flowchart LR\n    A --> B\n    click A \"https://example.com\"\n");
} catch (ParseException $e) {
    echo $e->getMessage();
    // Unsupported flowchart syntax; it only changes the look: parse with strict: false to drop it at line 3: "click A "https://example.com""
}
```

**Lenient mode drops presentation only.** `strict: false` drops the statements that only change the look and that this package cannot draw: `click`, a style with an unsupported property, a `direction` inside a subgraph… Everything else is kept, styles included. A statement that changes the structure fails in both modes. See [lenient mode](reference/mermaid.md#lenient-mode).

**The layout is this package's own.** Nodes are ranked and links routed in PHP, not by dagre or ELK, so positions differ from Mermaid's. `layout: elk` and `look: handDrawn` are ignored, with a warning.

**Text is measured, not rendered.** There is no browser to measure text, so widths come from a table of Helvetica's character widths, with a wider floor for a `monospace` font. Fonts are not embedded: the SVG names the font family, and the viewer draws it. A font much wider than Helvetica can overflow its boxes; see [Troubleshooting](guides/troubleshooting.md#the-drawing-looks-wrong).

**Themes are presets.** Mermaid's `default`, `dark` and `neutral` themes select the presets of the same name; `forest` and `base` select none. `themeVariables` are not read. See [Themes and directives](#themes-and-directives).

**Labels are plain text.** Markdown strings (`` "`**bold**`" ``) are rejected, except a one-line Markdown string in a mindmap, which is read as its text. HTML other than `<br>` is drawn as written: `<b>x</b>` shows its tags.

**No interaction.** `click`, `link`, `callback` and tooltips are dropped in lenient mode and rejected otherwise. The SVG has no script.

**Venn diagrams are PHP only.** Mermaid's `venn-beta` is not read; build them with `Diagram::venn()`.

## Check your sources

`Diagram::tryFromMermaid()` returns a `ParseResult` instead of throwing. Run your sources through it, in the mode you plan to use, and look at the failures and warnings:

```php
use Atelier\Diagram\Diagram;
use Atelier\Diagram\Parser\Support\ParserDiagnosticFormatter;

foreach (glob('diagrams/*.mmd') ?: [] as $file) {
    $result = Diagram::tryFromMermaid((string) file_get_contents($file), strict: false);

    if ($result->isFailure()) {
        echo $file, ': ', ParserDiagnosticFormatter::format($result->getDiagnostic()), "\n";
        continue;
    }

    foreach ($result->getWarnings() as $warning) {
        echo $file, ': ', ParserDiagnosticFormatter::format($warning), "\n";
    }
}
```

A failure prints the message, the line and a caret under it:

```text
diagrams/classes.mmd: Unsupported class diagram syntax [parser.unsupported_syntax] at line 2
2 | note for Duck "can fly"
  | ^^^^^^^^^^^^^^^^^^^^^^^
```

A warning prints the same frame for each statement that lenient mode dropped, and for each Mermaid setting that is not applied:

```text
diagrams/flow.mmd: Ignored setting look [parser.ignored_statement] at line 3
3 | look: handDrawn
  | ^^^^^^^^^^^^^^^
```

[`examples/check-sources.php`](../examples/check-sources.php) is this loop as a script: `php examples/check-sources.php path/to/diagrams`.

Then decide per source: rewrite what fails (the type pages list what to write instead), and keep `strict: false` if the dropped statements do not matter to you. For sources from outside, see [Untrusted input](guides/untrusted-input.md).

## Themes and directives

| Mermaid | Here |
|---|---|
| `config: theme: default` / `dark` / `neutral` | `Theme::default()` / `dark()` / `neutral()`, unless `toSvg()` is given a theme |
| `config: theme: forest` / `base` | the default theme, and a warning |
| `%%{init: {"theme": "dark"}}%%` | the same as the frontmatter, and it wins over it |
| `themeVariables`, `look`, `layout`, `fontFamily`, `flowchart: …` and the other settings | a warning each; not applied |
| `%%{wrap}%%` | a warning; long labels wrap anyway in flowchart, mindmap, timeline and sequence diagrams |

Mermaid's `neutral` is grayscale, for print. `Theme::neutral()` is warm paper with earth accents; for grayscale, pass `Theme::mono()`.

`themeVariables` have equivalents on `Theme`:

| Mermaid theme variable | Theme method |
|---|---|
| `background` | `withBackgroundColor()` |
| `primaryColor` | `withNodeFillColor()` |
| `primaryBorderColor` | `withNodeStrokeColor()` |
| `lineColor` | `withEdgeColor()` |
| `primaryTextColor` | `withTextColor()` |
| `fontFamily`, `fontSize` | `withFont($family, $size)` |

```php
use Atelier\Diagram\Diagram;
use Atelier\Diagram\Theme\Theme;

$theme = Theme::default()
    ->withNodeFillColor('#fff4d6')
    ->withNodeStrokeColor('#b45309')
    ->withEdgeColor('#78350f');

echo Diagram::fromMermaid($source)->toSvg($theme);
```

See [Theming](guides/theming.md).

## Unsupported features, by type

The most common reasons a Mermaid example is rejected, from Mermaid's own documentation. Each type page has the full list, with what to write instead.

| Type | Rejected | Dropped when lenient |
|---|---|---|
| [Flowchart](diagrams/flowchart.md#mermaid-syntax) | `@{ shape: … }`, Markdown strings, slanted, asymmetric and double-circle shapes, circle-ended, two-headed and invisible links, edge ids | `click`, `direction` in a subgraph, unsupported styles |
| [State](diagrams/state-diagram.md#mermaid-syntax) | concurrency regions (`--`), a `%%` comment after a statement | unsupported styles |
| [Sequence](diagrams/sequence-diagram.md#mermaid-syntax) | participant types, `create` / `destroy`, `box`, central connections | `link`, `links`, `properties` |
| [Class](diagrams/class-diagram.md#mermaid-syntax) | namespaces, notes, generics, class labels, lollipop interfaces, `direction` | `click`, `link`, `callback`, unsupported styles |
| [ER](diagrams/er-diagram.md#mermaid-syntax) | word cardinalities, entity aliases, quoted entity names, `direction`, subgraphs | unsupported styles |
| [Requirement](diagrams/requirement-diagram.md#mermaid-syntax) | requirement subtypes, quoted names, styles, `direction` | |
| [C4](diagrams/c4-diagram.md#mermaid-syntax) | `Enterprise_Boundary`, `$tags`, `Rel_Back` and other directed relations, `C4Dynamic`, `C4Deployment` | `Update*()` macros |
| [Architecture](diagrams/architecture-diagram.md#mermaid-syntax) | `junction`, `align` | |
| [Block](diagrams/block-diagram.md#mermaid-syntax) | shapes other than the rectangle, block arrows, anonymous groups | unsupported styles |
| [Gantt](diagrams/gantt-chart.md#mermaid-syntax) | `excludes`, `includes`, `weekday`, date formats without a full date | `click`, `topAxis`, `todayMarker` |
| [Timeline](diagrams/timeline-diagram.md#mermaid-syntax) | a direction after the header | |
| [Git graph](diagrams/git-graph.md#mermaid-syntax) | a commit id used twice | |
| [Mindmap](diagrams/mindmap-diagram.md#mermaid-syntax) | a Markdown string over several lines | |
| [Kanban](diagrams/kanban-diagram.md#mermaid-syntax) | a card id used twice | |
| [Venn](diagrams/venn-diagram.md) | `venn-beta`: no grammar | |

Journey and pie read all of Mermaid's examples. Mermaid types without a grammar here (`quadrantChart`, `xychart-beta`, `sankey-beta`, `packet-beta`, `radar-beta`, `treemap-beta`, `C4Dynamic`, `C4Deployment`…) fail at the header with `Mermaid "…" diagrams are not supported`.
