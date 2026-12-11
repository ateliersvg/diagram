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
- State: composite states at any depth, `<<choice>>`, `<<fork>>`, `<<join>>`, notes, the four directions; `composite()`, `choice()`, `fork()`, `join()`, `noteRightOf()`, `noteLeftOf()`
- Class: `ClassRelationKind` (inheritance, realization, composition, aggregation, dependency, links), class blocks, stereotypes, multiplicities; `extends()`, `implements()`, `title()`
- ER: key markers, attribute comments, non-identifying relationships, hyphenated entity names, `title()`
- `RankRouter::spread()`, one port per relation where several meet the same side of a box
- `GroupNode` translation

### Changed

- Every grammar with a title takes it from the frontmatter; mindmap and requirement diagrams have none
- `LineParserRunner::parseWithHeader()` accepts a null header and reports it as missing
- Flowchart titles are written as a frontmatter block, the form Mermaid reads; a `title` line in the body still parses
- Flowchart labels holding syntax characters, or starting with `/` or `\\`, are quoted instead of rejected; a double quote is written as Mermaid's `#quot;` and read back
- `GitGraphBuilder::direction()` refuses `BottomToTop` and `RightToLeft`, which a git graph cannot draw
- Flowchart ranks are ordered to reduce crossings
- `A[(DB)]` is a cylinder, where it used to be a rectangle labelled `(DB)`
- State, class and ER titles are written as a frontmatter block; state titles used to be dropped
- A class diagram stacks a parent above its children
- An ER relationship label holding a double quote, other than one quoted string, is rejected instead of kept with stray quotes
- A choice, fork or join takes no label: giving one to such a state, or turning a labelled state into one, is rejected
- Class and ER relations that meet the same side of a box are spread along it, so markers and multiplicities stay apart
- `FlowchartBuilder::subgraph()` takes `$nodes`, a list or a closure, in place of `$nodeIds`: a call naming `nodeIds:` must be updated

### Fixed

- A flowchart edge sent around a node in its way ran along the borders of its source and target, and ended in a sideways arrowhead
- ER relationships serialized with a left-hand token Mermaid rejects: `A o{--|| B` is now `A }o--|| B`; the mirrored spelling still parses
- A state diagram read back from Mermaid kept its states in another order when a transition reached a labelled state declared after it
- A class relation detouring inside one row could run above the drawing, and a widened class diagram left its title off-centre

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
