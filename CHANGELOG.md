# Changelog

Public API and behaviour changes only. Versions follow Semantic Versioning.

## Unreleased

Entries marked **Breaking** can need a change to code, to Mermaid sources or to stored output; [UPGRADE.md](UPGRADE.md) says what to change.

### Added

- `Diagram::save()` writes SVG (`.svg`), Mermaid (`.mmd`) or Markdown (`.md`) by file extension and returns the diagram for chaining.
- Themes: `Theme::with*()` methods, one per setting, each returning a checked copy; `Diagram::withTheme()` and `getTheme()`; `Theme::$edgeColor` and `withEdgeColor()`, the connector colour (null follows `nodeStrokeColor`); `Theme::inkOn()`, the theme text or background colour with the higher WCAG contrast on a fill; `Theme\Contrast`, with `distance()`, how far apart two colours look (CIE76)
- `ShapeStyle::$hatch` / `$hatchAngle` and `LegendEntry::$hatch` / `$hatchAngle`: lines drawn over a fill, written to SVG as a `<pattern>`
- `Diagram::describedAs()`, the accessible name and description written as SVG `<title>` / `<desc>` and Mermaid `accTitle` / `accDescr`; a description on several lines is written as an `accDescr { }` block; `Scene::withAccessibility()`
- `diagram()` on every builder, ending a chain with a wrapped `Diagram`
- `Direction::BottomToTop` and `Direction::RightToLeft`, with `keyword()` and `fromKeyword()` for the Mermaid spelling
- Mermaid input, for every grammar (`Preamble`): frontmatter `title`, `accTitle` / `accDescr`, `%%` comment lines, a directive on the header line (`%%{init: …}%% flowchart TD`), and the `;` that ends a flowchart, sequence, ER or requirement statement, read by `Diagram::fromMermaid()` and by a grammar parser used on its own
- The theme a Mermaid source sets (frontmatter `config: theme:` or `%%{init: ...}%%`) applies when the renderer is given none, `default`, `dark` and `neutral` mapping to their presets; every setting left unapplied is listed by `ParseResult::getWarnings()`
- `strict: false` on `Diagram::fromMermaid()`, `Diagram::tryFromMermaid()`, `MermaidParser::parse()` and `tryParse()`: the presentation statements a grammar cannot draw (`click`, a style statement a strict parse rejects, C4 `Update*()`…) are dropped and listed by `ParseResult::getWarnings()` under `parser.ignored_statement`; the styles a grammar reads are kept
- Parse errors say what to write instead: a hint for common mistakes and unsupported Mermaid features, "parse with strict: false" for a rejected presentation statement, and the closest header for an unknown one
- Mermaid's `<br>` breaks labels in flowchart, sequence, state, class, ER, timeline, mindmap, kanban and block diagrams (kept as `"\n"`, written back as `<br/>`, or `<br>` in a timeline, which reads only that one), and long flowchart, mindmap, timeline and sequence message labels wrap instead of overflowing
- Styles: `Model\Style` and `Model\StyleSheet`, the Mermaid style properties a diagram can draw (`fill`, `stroke`, `stroke-width`, `stroke-dasharray`, `color`, `font-weight`) and how they cascade. Flowcharts read, draw and write back `classDef`, `class`, `:::name`, `style` and `linkStyle` (`classDef()`, `addClass()`, `style()`, `edgeStyle()` and `defaultEdgeStyle()` on `FlowchartBuilder`); state, class, ER and block diagrams `classDef`, `class` (`cssClass` in a class diagram), `:::name` and `style`, where Mermaid draws them the same way (`classDef()`, `addClass()` and `style()` on their builders)
- `LayeredGraph`, which ranks the nodes of a directed graph and orders each rank to reduce crossings; `GroupNode` translation
- Flowchart: `FlowShape` (rounded, stadium, subroutine, cylinder, circle, diamond, hexagon), `FlowLine` (solid, dotted, thick), plain and cross link ends (`ArrowHead::Cross`), inline link labels, chains, `&` groups, the `graph` header, the four directions; `subgraph()` taking a closure
- State: composite states at any depth, `<<choice>>`, `<<fork>>`, `<<join>>`, notes, the four directions; `composite()`, `choice()`, `fork()`, `join()`, `noteRightOf()`, `noteLeftOf()`. A choice, fork or join takes no label: giving one, or turning a labelled state into one, is rejected
- Class: `ClassRelationKind` (inheritance, realization, composition, aggregation, dependency, links), class blocks, stereotypes, multiplicities; `extends()`, `implements()`, `title()`
- ER: key markers, attribute comments, non-identifying relationships, hyphenated entity names, `title()`
- Sequence: `actor`, notes, six more arrows, `+` / `-` activation shorthand, nested blocks, `critical`, `break`, `rect`; `loop()`, `opt()`, `break()`, `alt()`, `par()`, `critical()`, `highlight()` taking closures; `noteOver()`, `noteLeftOf()`, `noteRightOf()`, `actor()`; a note keeps its place against the fragment boundaries around it (`SequenceNote::$boundaries`, `boundary()`); `autonumber`, `autonumber off` and `autonumber <start> <step>` (not `autonumber 10;`, which Mermaid's lexer misreads), applied from where they are written as in Mermaid (`SequenceNumbering`, `SequenceDiagram::$numbering`, and `SequenceDiagramBuilder::autonumber()`, which numbers from where it is called)
- Git graph: `CommitType` (`type: REVERSE`, `type: HIGHLIGHT`), `id`, `tag` and `type` on `merge`, `cherry-pick` (`cherryPick()`, and `merge()` taking an id, a tag and a type); the `gitGraph:` and `gitGraph BT:` headers; `branch x order: 2` (`Branch::$order`; `order: 0` counts as no order, as in Mermaid); `commit msg: "..."` (`Commit::$message`, kept and written back, not drawn, as in Mermaid); `cherry-pick parent: "..."` for a merge commit (`Commit::$cherryPickParent`); the `gitGraph` settings `mainBranchName`, `mainBranchOrder`, `showBranches` and `showCommitLabel` from the frontmatter or an init directive, written back to the frontmatter with the theme in one `config:` block, and reported when given to another diagram (`Ignored setting gitGraph`); `mainBranch()`, `withLegend()`, `withoutBranchNames()`, `withoutCommitLabels()` on `GitGraphBuilder`
- Mindmap: `MindmapShape` (square, rounded, circle, hexagon, and the bang `))x((` and cloud `)x(` shapes, with `fromDelimiters()` reading delimiters as Mermaid does), quoted labels, relative indentation; the `colorBy: depth` setting, read from the frontmatter or an init directive and written back (`MindmapDiagram::$colorByDepth`, `MindmapDiagramBuilder::colorByDepth()`); `::icon()` and `:::class` lines kept on the node above (`MindmapNode::$icon`, `$classes`) and written back, not drawn
- Kanban: card metadata (`ticket`, `assigned`, `priority`), items without an id
- C4: `C4BoundaryKind` (system, container, plain boundary), `C4Boundary::$kind`, and a `kind` argument on `C4DiagramBuilder::boundary()`
- Architecture: the Mermaid `architecture-beta` grammar, read and written; an edge keeps its sides and arrowheads (`ArchitectureSide`, `ArchitectureRelationship::$fromSide`, `$toSide`, `$arrowAtFrom`, `$arrowAtTo`, and the same on `relationship()`): `--` has no arrowhead, `<--` one at the first service, `<-->` two
- Block: the Mermaid `block-beta` grammar, read and written, and a bare `block` header followed by a row of ids (`A B`); `columns`, `space` / `space:2` and the `:2` width of a block or group (`BlockDiagram::$columns`, `$order`, `BlockNode::$width`, `BlockGroup::$width`, `$columns`, `$order`; `columns()`, `space()` and a width on `block()` / `beginGroup()`), laid out and written back; a group's width is written after its label, `block:id["Label"]:2`, the one form Mermaid reads (`block:id:2["Label"]` is rejected with a hint); `columns 0` and a width of 0 are rejected, as Mermaid cannot draw them; a link may end at a group (`g --> c`), drawn to the group's frame
- Pie charts: the Mermaid `pie` grammar (`showData`, a title, quoted labels and their values), read, drawn and written back; `Diagram::pie()` and `PieChartBuilder`
- Gantt charts: the Mermaid `gantt` grammar (`dateFormat`, `axisFormat`, `tickInterval`, sections, tags, `after` and `until`), placed in time as Mermaid places it, drawn and written back; `Diagram::gantt()` and `GanttChartBuilder`
- `tools/mermaid`, a check that parses the canonical output and the docs with Mermaid itself; `composer mermaid`, and a `mermaid` CI job
- `examples/`, runnable scripts indexed in `examples/README.md`, among them `examples/mermaid-tour.php`, every new syntax parsed, drawn and written back

### Changed

- **Breaking:** `FlowchartBuilder::subgraph()` takes `$nodes`, a list or a closure, in place of `$nodeIds`: a call naming `nodeIds:` must be updated
- **Breaking:** git graphs draw no legend unless asked (`withLegend()`), as in Mermaid; `GitGraph::$showLegend` defaults to false
- **Breaking:** new cases in public enums break an exhaustive `match`: `Direction::BottomToTop` and `RightToLeft`, `ArrowHead::Cross`, six `MessageArrow` cases, `SequenceBlockKind::Critical`, `Break` and `Rect`, `ParserDiagnosticCode::IgnoredStatement`
- **Breaking:** the theme an init directive names (`%%{init: {"theme": "dark"}}%%`) applies when the renderer is given none; 0.8.0 read the directive and drew the default theme
- **Breaking:** timeline lines read `period : event`, as Mermaid does. Sources written as `Label : date` need their two sides swapped; `TimelineDiagramBuilder::event($label, $date)` is unchanged
- **Breaking:** Mermaid sources read as Mermaid reads them:
  - `<br>` in a flowchart, sequence, state, ER, timeline, mindmap or block label is a line break, where 0.8.0 kept it as text
  - a `;` that ends a sequence message or an ER label is dropped, where 0.8.0 kept it in the text
  - `A[(DB)]` is a cylinder, where it used to be a rectangle labelled `(DB)`
  - a mindmap line shaped like `f(x)` or `[WIP]` is a shaped node
  - a mindmap Markdown string (`` "`...`" ``) on one line is read as its text, without backticks and asterisks; one over several lines is rejected
- **Breaking:** sources and models now rejected, each with a hint:
  - an ER relationship label holding a double quote, other than one quoted string, which used to be kept with stray quotes
  - a block declared twice, which used to move out of its group and lose the group
  - a block and a group with the same id; `BlockDiagramBuilder::relationship()` to a group id links to the group instead of making a block of that id
- **Breaking:** `toMermaid()` writes what Mermaid reads:
  - flowchart, state, class, ER, kanban, git graph and block titles as a frontmatter block; state and git graph titles used to be dropped. A `title` line in a flowchart or kanban body still parses. Mindmap and requirement diagrams have no title
  - `architecture-beta` and `block-beta`, ids Mermaid reads as keywords or sides prefixed with `_`; the Atelier dialects under `architecture` and `block` still parse
  - kanban as `id[Label]`; flowchart labels holding syntax characters quoted (a double quote as `#quot;`) instead of rejected; requirement values holding more than words quoted (`id: "REQ-1"`); a mindmap root without a shape as a plain label
  - it throws for a model Mermaid would misread: a mindmap label that reads as a shaped node, a block id that is a Mermaid keyword, a requirement value holding a double quote
- **Breaking:** preset colours: every preset has six accents ordered for colour-blind readers, text on a coloured fill takes `Theme::inkOn()`, `neutral()` edges no longer follow `withNodeStrokeColor()`, and `dark()` takes the default font size and spacing
- Requirement relationships are labelled `<<satisfies>>`, as in Mermaid, instead of `satisfies`
- `GitGraphBuilder::direction()` refuses `RightToLeft`, which Mermaid's git graph has not
- `LineParserRunner::parseWithHeader()` accepts a null header and reports it as missing
- State, class, ER, requirement and C4 diagrams are laid out and routed as flowcharts are (`Layout\Graph\GraphLayout`), so no edge runs through a box and labels keep clear
- Ranked diagrams order their ranks to reduce crossings and pack unconnected parts in rows, in source order
- Large flowcharts and ER diagrams lay out about twice as fast
- ER cardinalities are drawn as Mermaid's crow's-foot markers, and attributes as Mermaid's aligned table
- Sequence block titles break at `<br>` and stand on a halo; fragments leave more room before the next message
- Git graph lanes follow the branch `order`, lines across lanes keep clear of other commits, and each branch takes a colour of its own
- Block diagrams are laid out on Mermaid's grid, blocks in source order
- Architecture services are placed as the edge sides say, on one grid across the groups
- Mindmaps spread over both sides of the root, each top-level branch in a colour of its own
- Journey diagrams are laid out as Mermaid's: a row of cards per section, a face under each card
- Timeline events of one period share a card, and a card is as wide as its text
- Kanban cards stand out from their lane, and a priority draws a coloured rule
- Gantt done bars keep their section colour, faded, and critical ones are ringed
- Pie slices, and the sections of gantt, timeline and journey diagrams, take derived colours past the accents, each distinct from the ones before

### Deprecated

- `Diagram::saveSvg()` in favour of `save()` with a `.svg` filename.
- `ParserDiagnosticCode` cases no parser raises: `ExpectedBlockKind`, `ExpectedOpenBlock`, `IndentationExpected`, `IndentationSkip`, `IndentationStep`, `UnsupportedBranch` and `UnsupportedModel`

### Removed

- The 420 x 260 minimum canvas of mindmaps and the 680 x 220 one of timelines: both fit their content
- The id printed under a block's label, and a kanban card's id, which Mermaid never shows: a card shows its ticket

### Fixed

- A C4 relationship label could sit on a boundary's dashed frame, and an arrow into a boundary ran across its header band next to the title; labels now keep off the frames, even with nowhere free to go, where a label covers another line rather than a frame, and the band stops beside an arrow that crosses it, with one gap for arrows close together, the title clear of it
- A sequence note beside the first or the last lifeline inside a fragment stayed as far out as one outside it and poked out of the fragment's frame; the diagram now makes room for the frames around it
- A dashed ER or requirement relationship stops at its label instead of running under the label's halo, which cut a dash into a stray stub and let the line show through; each piece starts on a whole dash at its entity, under its marker, and ends with no fleck of a dash beside the label, and a label keeps off the line's bends where it can, or the bend moves past the label, so that the line runs on through it in one
- The search for the edges that close a cycle keeps its own stack, so a long chain of nodes no longer passes Xdebug's nesting limit; the layouts are unchanged
- A requirement diagram keeps a frontmatter title, draws it and writes it back, as Mermaid draws it (`RequirementDiagram::$title`, `RequirementDiagramBuilder::title()`); a mindmap's, which Mermaid does not draw, is dropped with an `Ignored setting title` warning instead of silently
- SVG background patterns take an id derived from what they draw instead of `adi-bg-grid` / `adi-bg-dots`, so two inline diagrams with different backgrounds keep their own, and `Document::prefixAllIds()` now renames background and hatch patterns with their uses
- `classDiagram-v2` is read as a class diagram header, as Mermaid reads it; the list of headers in an unknown-header message names it
- C4 `$sprite`, `$tags` and `$link` are read as Mermaid reads them, in any slot past the required arguments and the last one counting when given twice, kept in a new `C4Attributes` and written back, instead of being drawn as text or rejected; each argument fills one slot, as in Mermaid, so `Container(a, "A", $tags="x", "UI")` has the description `UI`, and an empty technology (`""`), which `toMermaid()` writes before a description, is read as none instead of rejected; a parse warns when one names a shape Mermaid would draw, and a double quote inside a C4 text gets a message that says Mermaid ends the text there
- A requirement relationship to an unknown node, and an ER class named with a word Mermaid reads as a keyword, were reported at line 1; they are now reported at the line of the statement, and lenient mode drops such an ER class statement as it drops the other style statements it rejects
- Requirement diagrams: `toMermaid()` wrote `type: test suite` bare, which Mermaid's lexer reads as the `test` keyword; a value starting with a keyword is now quoted, and a risk or verify method stays bare; a value holding `direction LR` (or TB, BT, RL, in any case), which Mermaid reads as a direction even quoted, cannot be written. A quoted value with an escaped quote (`"say \"hi\""`) kept its backslashes and then failed in `toMermaid()`: Mermaid ends a quoted value at its next quote, so the parser now rejects it, and a value holding quotes is written bare when Mermaid reads it so. Unknown fields and unknown `risk` or `verifyMethod` values, which Mermaid rejects, are rejected by the builder and the parser. The reversed arrow `a <- satisfies - b`, which Mermaid reads, is read
- Sequence diagrams: a `participant` or `actor` declared again, or after a message used it, was rejected; Mermaid accepts it, so the builder and the parser now do as Mermaid does: the participant keeps its place, takes the new label and kind when the declaration gives a label, and stays as it was when it gives none
- State diagram builder: `transition('[*]', 'A')` built a state named `[*]` that `toMermaid()` then refused; as in Mermaid and the parser, `[*]` is now the start as a source and the end as a target, and `state('[*]')` is refused with a message that says so. A second `style()` for one state merged with the first, where Mermaid and the parser replace it; it now replaces it
- Block diagrams: `a ==> b`, `a -.-> b`, `a -.- b`, `a ---> b` and `a --x b` failed with a misleading "Duplicate block id"; Mermaid reads them, as thick and dotted links, labelled or not, ending in the head the last character names, so the parser now does, the links keep their stroke (`BlockRelationship::$line`, a `FlowLine`) and their head (`BlockRelationship::$head`: an arrow, a cross, or none for `---`, `-.-` and `===`, which were drawn and written with an arrowhead), are drawn thick or dotted and are written back; a circle end and a head at the start, which the model has not, are refused with a message that says so; the shaft of a link now stops at the base of its head instead of blunting it, a dotted line keeps square ends so that its dots stay apart, and a label sits beside a straight line instead of hiding it
- Git graphs: a merge of a branch whose head is the current one, or of the branch the current head still sits on, was accepted though Mermaid rejects it; the builder and the parser now refuse it, at its line. An empty commit id given to the builder is refused (the parser, as Mermaid, generates one for `id: ""`). A branch name with a space failed only in `toMermaid()`: Mermaid reads a quoted name, so the parser now reads `branch "my feature"` (and `checkout`, `merge`, in single or double quotes), the serializer quotes a name that is more than letters, digits, `_`, `-`, `.` and `/`, starts with a digit or with `title`, or is a keyword of Mermaid's git graph lexer (`commit`, `branch`, `merge`, `checkout`, `switch`, `cherry-pick`, `gitGraph`, `LR`, `TB`, `BT`, `NORMAL`, `REVERSE`, `HIGHLIGHT`), in single quotes when it holds a double quote, and the builder refuses at once a name with a line break or with both quotes
- Flowchart subgraphs kept the order their nodes came in, so an edge between two of them could run across a third, and a two-node chain in a subgraph bent towards an edge from outside; subgraphs are now ordered in each rank where their edges lead, a node in a subgraph lines up with the nodes of its own, and an edge to a subgraph no longer pulls the node it is drawn from. On Mermaid's subgraph example `one --> two` no longer crosses `three`; over the flowcharts of Mermaid's documentation that load, crossings fall from 3 to 2, edges over an unrelated subgraph from 1 to 0 and bends from 150 to 140
- In a state diagram drawn left to right or right to left, `note left of` sat above its state and `note right of` below it; as in Mermaid, which ranks a note before or after its state, a note now sits on its side, level with its state and close to it in a rank of its own, joined by a short straight line, and the edges between the ranks go round it
- A `<br>` in a C4 element, boundary or relationship text was drawn as text; it breaks the line, as Mermaid's C4 renderer breaks it, the element grows to hold its lines, and `toMermaid()` writes it back as `<br/>` (a C4 text built with `"\n"` used to be rejected)
- Branch names over the lanes of a top to bottom or bottom to top git graph stood two spacing units apart and looked run together with eight branches; neighbouring names now keep three units between them
- A gantt chart with fine ticks, such as `tickInterval 1hour` over a week, drew a grid line at every tick, a hatch behind the bars; ticks under two spacing units apart keep only the lines of their labels, and the dates of an axis without a format go on midnights, not on the hour the chart starts
- `toMermaid()` wrote `accTitle` / `accDescr` into block diagrams, which Mermaid rejects, and into mindmaps and kanban boards, where Mermaid reads them as a node or a card; these three grammars have none in Mermaid, so they are left out there (the SVG keeps them); in a block diagram a strict parse rejects them with a hint and a lenient one drops them with a warning, and in a mindmap or a kanban board a one-line one is read as a node or a card, as in Mermaid
- State notes: a note with no transition of its own could be packed away from its state; an edge could run between a state and its note, its label on the note's link; and a note's link crossed the state's self-loops on the note's side. A note stays beside its state as one obstacle, labels keep off its link, and the loops keep to the far half of the side, the link leaving from the near end
- A relationship label inside a C4 boundary, or an edge label inside a flowchart subgraph with a `fill` style, sat on a patch of the page colour; its halo takes the fill of the innermost boundary or subgraph holding it
- State transitions at a choice, or at the start or end, stopped on the square around the diamond or circle, short of the shape when off its middle; they end on the diamond or circle, as flowchart edges end on their shapes
- Flowchart edges leave and enter their nodes along the flow, bend at levels of their own between ranks, end on the shape's outline and run beside the ranks they skip, so they no longer cross nodes or end in sideways arrowheads; an edge sent around a node in its way no longer runs along the borders of its source and target; edge labels get room of their own and no longer sit over the segments of another edge, as on the far exit of a decision with a long label
- Flowchart subgraphs are laid out with their nodes, keeping non-members out, nested frames inset and each title clear, and a node listed in two subgraphs goes to the first to close, as in Mermaid. A subgraph whose id is listed inside another subgraph nests in it, instead of failing with "references unknown node"; a subgraph that lists only itself, or whose nodes all went to subgraphs closed before it, is drawn as a box with its title and written back by `toMermaid()`, where it used to disappear; an edge to a subgraph id ends on the cluster's frame, as in Mermaid, instead of drawing a new node named after the subgraph
- Two edges of a ranked diagram could run on one line: an edge going back along a channel next to a forward edge's last stretch, as on the "revise" transition of a state machine drawn left to right, or an edge leaving a node right across a gap from where another reaches the next rank, which read as one line through both; a channel now keeps clear of the nodes beside the ranks it passes, and a port facing another across a gap moves a pitch aside
- Labels of parallel edges between two ranks of a ranked diagram (state, class, ER, requirement, C4, flowchart) sat on one level a port apart and covered each other; the edges now move apart onto lanes, their labels side by side and clear of the other edges crossing that level
- An edge between two ranks that would leave its port a few pixels off the port it reaches runs straight instead of jogging aside
- The markers at the two ends of an ER self-relationship overlapped, on an entity without attributes or with two such relationships, and nested self-loops in every ranked diagram ran their labels over each other; a node's self-loops now stack along its far side, their ends spread at most two port pitches apart, and an entity grows to hold its self-relationships' markers apart
- Dense ranked diagrams took far more memory than they need: a 300-node requirement diagram with 1 800 labelled relations peaked near 200 MB and came out 86 000 px wide. A long edge keeps room for its label only through the middle of the ranks it skips, where the label sits, and long segments are filed once for label placement; the same diagram now peaks near 35 MB
- `A ||--|| B : ""`, Mermaid's way to write an unlabelled ER relationship, was rejected; it now reads as no label, and a relationship without a label is written with `: ""`, since Mermaid requires one
- ER relationships serialized with a left-hand token Mermaid rejects: `A o{--|| B` is now `A }o--|| B`; the mirrored spelling still parses
- A state diagram read back from Mermaid kept its states in another order when a transition reached a labelled state declared after it
- A class relation detouring inside one row could run above the drawing, and a widened class diagram left its title off-centre
- Requirement diagrams with an id such as `REQ-1` serialized to Mermaid that Mermaid rejects
- C4 `Container_Boundary` and `Boundary` were drawn as "System Boundary" and written back as `System_Boundary`; a boundary keeps its kind, and is drawn as in Mermaid, its label with `[SYSTEM]`, `[CONTAINER]` or `[system]` under it
- Requirement field values sat half the field name's width further right than needed; the name column is now its measured width with a small margin
- A flowchart, class, ER, requirement or C4 drawing shorter than the smallest canvas sat at its top over an empty band; it is centred both ways
- The top of a flowchart cylinder's lid showed the canvas through it instead of the node fill
- A mindmap `::icon()` line read as a node
- CJK and emoji labels were measured as narrow Latin letters and overflowed their boxes: ideographs (the supplementary planes' too, such as 𠮷), kana, Hangul and fullwidth forms take a full em, emoji, keycaps and tag-spelled subdivision flags 1.15 em, and combining marks, joiners, variation selectors and skin tones nothing; a line of CJK text, which has no spaces, may now break between two wide glyphs, though not before closing punctuation or a small kana, so it wraps in nodes and timeline cards
- Kanban, journey and timeline titles wider than the board, the cards or the lanes were cropped: the canvas widens for them. Journey task and actor text are measured, so they no longer overflow their card or run into each other
- Venn set names were squeezed into narrow boxes, and on a `targetSize()` canvas drawn inside the circles over the region labels: they sit outside the circles, above or below, with the cardinality, never drawn before, in a muted line under the name
- Venn region labels crossed the circle outlines and ran into each other: each wraps inside the largest circle that fits its region, the circles grow for it, and a label still too long is written smaller, then cut with an ellipsis. A `targetSize()` canvas too small for the names drops them rather than collapsing the circles
- A rectangle whose corner radius passed half a side rendered as an ellipse: the radius stops at half the shorter side, making a pill
- Pie slice colours repeated past the accents, so the legend no longer told slices apart (see Changed)
- Gantt tick labels overlapped and, when the axis format was coarser than the ticks, repeated: only every k-th tick is labelled, the axis widening up to 96 spacing units when fewer than five labels would be left; a label equal to the one before is not written, and without an `axisFormat` each label says when its tick is: the date a day or more apart, otherwise the time, with the date on the first label of each day. A patterned canvas no longer shows a second grid under the plot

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
