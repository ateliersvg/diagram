# Changelog

Public API and behaviour changes only. Versions follow Semantic Versioning.

## Unreleased

### Added

- `Preamble`: frontmatter `title`, `accTitle` / `accDescr`, `%%` comment lines, and the `;` that ends a flowchart, sequence, ER or requirement statement, read once for every grammar, by `Diagram::fromMermaid()` and by a grammar parser used on its own
- `strict: false` on `Diagram::fromMermaid()`, `Diagram::tryFromMermaid()`, `MermaidParser::parse()` and `tryParse()`: presentation statements (`classDef`, `style`, `click`, `linkStyle`, C4 `Update*()`) are dropped and listed by `ParseResult::getWarnings()` under `parser.ignored_statement`
- `Diagram::describedAs()`, the accessible name and description written as SVG `<title>` / `<desc>` and Mermaid `accTitle` / `accDescr`; a description on several lines is written as an `accDescr { }` block
- `diagram()` on every builder, ending a chain with a wrapped `Diagram`
- `Scene::withAccessibility()`
- `Direction::BottomToTop` and `Direction::RightToLeft`, with `keyword()` and `fromKeyword()` for the Mermaid spelling
- Flowchart: `FlowShape` (rounded, stadium, subroutine, cylinder, circle, diamond, hexagon), `FlowLine` (solid, dotted, thick), plain and cross link ends, inline link labels, chains, `&` groups, the `graph` header, the four directions
- Flowchart: `subgraph()` taking a closure
- `ArrowHead::Cross`
- `LayeredGraph`, which ranks the nodes of a directed graph and orders each rank to reduce crossings
- `RankRouter`, orthogonal routing that sends an edge around the nodes in its way

### Changed

- Every grammar with a title takes it from the frontmatter; mindmap and requirement diagrams have none
- `LineParserRunner::parseWithHeader()` accepts a null header and reports it as missing
- Flowchart titles are written as a frontmatter block, the form Mermaid reads; a `title` line in the body still parses
- Flowchart labels holding syntax characters, or starting with `/` or `\\`, are quoted instead of rejected; a double quote is written as Mermaid's `#quot;` and read back
- `GitGraphBuilder::direction()` and `StateDiagramBuilder::direction()` refuse `BottomToTop` and `RightToLeft`, which they cannot draw
- Flowchart ranks are ordered to reduce crossings
- `A[(DB)]` is a cylinder, where it used to be a rectangle labelled `(DB)`
- `FlowchartBuilder::subgraph()` takes `$nodes`, a list or a closure, in place of `$nodeIds`: a call naming `nodeIds:` must be updated

### Fixed

- A flowchart edge sent around a node in its way ran along the borders of its source and target, and ended in a sideways arrowhead

## 0.8.0 - 2026-09-19

### Added

- `ThemeTextMeasurer`, metrics for theme fonts the default Helvetica table cannot express
- `TextMeasurerInterface` parameter on every layout engine constructor, passed by `LayoutRegistry`
- `ConnectionLabelPlacement` parameter on `ConnectionLabelArtist`

### Changed

- `atelier/layout` raised to `^0.8`, for its `WrapsText` trait

### Fixed

- Flowchart parser rejecting a node declared inside an edge, `A[Start] --> B[Stop]`
- Flowchart parser reading a whole edge line as one node label when it ended in `]`
- Labels overflowing their box, browser fonts being wider than the measurer assumes
- Quotes Mermaid uses to escape a label kept in the label text

## 0.7.0 - 2026-08-07

Initial release
