# Changelog

Public API and behaviour changes only. Versions follow Semantic Versioning.

## 0.9.0 - 2026-12-29

### Added

- `Diagram::gantt()` and `Diagram::pie()`, PHP builders with Mermaid import and export
- `diagram()` on every builder for direct access to a `Diagram`
- `Diagram::save()`, chainable export to SVG, Mermaid or Markdown by file extension
- `Diagram::describedAs()`, an accessible title and description for SVG and Mermaid
- `Diagram::withTheme()` and `getTheme()` for per-diagram themes
- `Theme::with*()` for theme settings and `Theme::inkOn()` for contrasting text
- Hatch patterns for shapes and legend entries
- Reusable style classes for flowchart, state, class, ER and block diagrams
- `FlowchartBuilder::edgeStyle()` and Mermaid `linkStyle` for individual connections
- `FlowchartBuilder::subgraph()` support for closures and node IDs via `nodes:`
- `FlowShape` and `FlowLine` options for flowchart nodes and edges
- Nested states, choices, forks, joins and notes in state diagrams
- Sequence actors, notes, activation shorthand, nested blocks and automatic numbering
- Class stereotypes and multiplicities, ER key markers and attribute comments
- Git cherry-picks and merge metadata
- Mindmap shapes, Kanban metadata and C4 boundary types
- Mermaid frontmatter, comments and initialization directives
- `strict: false` for skipping unsupported presentation statements with warnings
- `architecture-beta` for explicit edge sides and `block-beta` for grid layouts
- `Direction::BottomToTop` and `Direction::RightToLeft` for reversed layouts
- Additional `ArrowHead`, `MessageArrow` and `SequenceBlockKind` cases
- `ParserDiagnosticCode::IgnoredStatement` for skipped presentation statements

### Changed

- Diagram requires `atelier/svg` 1.1 or later in the 1.x series
- Mermaid timelines read `period : event`
- Git graphs hide the legend by default and accept `withLegend()` to show it
- Git graph lanes follow branch order
- Mermaid themes apply by default unless the caller supplies a theme
- Theme presets adjust text contrast on colored fills
- Mermaid parsing treats `<br>` as a line break in supported labels
- Mermaid parsing checks ER label quoting and block ID uniqueness
- `toMermaid()` writes titles in frontmatter
- Mermaid export uses the `architecture-beta` and `block-beta` headers
- `toMermaid()` validates identifiers and labels before export
- Ranked diagrams route connections around nodes and reduce crossings
- Block diagrams follow source order and show labels without IDs
- Architecture diagrams attach connections to the specified sides
- Mindmaps and timelines size their canvases to fit the content
- Timeline events in the same period share a card
- ER diagrams draw cardinalities with crow's-foot markers
- Kanban cards display tickets in place of IDs
- `Diagram::saveSvg()` is deprecated in favor of `save()` with a `.svg` filename
- `ParserDiagnosticCode` deprecates `ExpectedBlockKind` and `ExpectedOpenBlock`
- `ParserDiagnosticCode` deprecates `UnsupportedBranch` and `UnsupportedModel`
- `IndentationExpected`, `IndentationSkip` and `IndentationStep` are deprecated

### Fixed

- Lost requirement titles and reordered states after Mermaid round trips
- C4 boundaries changing type during export
- Accessibility directives emitted for unsupported Mermaid diagram types
- Parsing of `classDiagram-v2`, repeated participants and unlabeled ER relationships
- Mermaid export of state transitions, block links and requirement values
- Git graphs accepting merges between branches pointing to the same commit
- Overlapping labels and arrowheads on parallel edges and self-links
- Connectors crossing nested subgraphs and notes extending outside their frames
- Clipped wide characters and long diagram titles
- Venn labels crossing region boundaries
- Overlapping Gantt tick labels
- Background pattern ID collisions between inline SVG diagrams
- Excessive memory use on dense graphs and recursion limits on long chains of nodes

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
