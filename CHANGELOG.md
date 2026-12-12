# Changelog

Public API and behaviour changes only. Versions follow Semantic Versioning.

## Unreleased

Entries marked **Breaking** can need a change to code, to Mermaid sources or to stored output; [UPGRADE.md](UPGRADE.md) says what to change.

### Added

- Themes: `Theme::with*()` methods, one per setting, each returning a checked copy; `Diagram::withTheme()` and `getTheme()`; `Theme::$edgeColor` and `withEdgeColor()`, the connector color (null follows `nodeStrokeColor`); `Theme::inkOn()`, the theme text or background color with the higher WCAG contrast on a fill; `Theme\Contrast`, with `distance()`, how far apart two colors look (CIE76)
- `ShapeStyle::$hatch` / `$hatchAngle` and `LegendEntry::$hatch` / `$hatchAngle`: lines drawn over a fill, written to SVG as a `<pattern>`
- `Diagram::describedAs()`, the accessible name and description written as SVG `<title>` / `<desc>` and Mermaid `accTitle` / `accDescr`; a description on several lines is written as an `accDescr { }` block; `Scene::withAccessibility()`
- `diagram()` on every builder, ending a chain with a wrapped `Diagram`
- `Direction::BottomToTop` and `Direction::RightToLeft`, with `keyword()` and `fromKeyword()` for the Mermaid spelling
- Mermaid input, for every grammar (`Preamble`): frontmatter `title`, `accTitle` / `accDescr`, `%%` comment lines, a directive on the header line (`%%{init: …}%% flowchart TD`), and the `;` that ends a flowchart, sequence, ER or requirement statement, read by `Diagram::fromMermaid()` and by a grammar parser used on its own
- The theme a Mermaid source sets (frontmatter `config: theme:` or `%%{init: ...}%%`) applies when the renderer is given none, `default`, `dark` and `neutral` mapping to their presets; every setting left unapplied is listed by `ParseResult::getWarnings()` (**Breaking** for a source that names a theme)
- `strict: false` on `Diagram::fromMermaid()`, `Diagram::tryFromMermaid()`, `MermaidParser::parse()` and `tryParse()`: the presentation statements a grammar cannot draw (`click`, a style statement a strict parse rejects, C4 `Update*()`…) are dropped and listed by `ParseResult::getWarnings()` under `parser.ignored_statement`; the styles a grammar reads are kept
- Parse errors say what to write instead: a hint for common mistakes and unsupported Mermaid features, "parse with strict: false" for a rejected presentation statement, and the closest header for an unknown one
- Mermaid's `<br>` breaks labels in flowchart, sequence, state, class, ER, timeline, mindmap, kanban and block diagrams (kept as `"\n"`, written back as `<br/>`, or `<br>` in a timeline, which reads only that one), and long flowchart, mindmap, timeline and sequence message labels wrap instead of overflowing
- Styles: `Model\Style` and `Model\StyleSheet`, the Mermaid style properties a diagram can draw (`fill`, `stroke`, `stroke-width`, `stroke-dasharray`, `color`, `font-weight`) and how they cascade. Flowcharts read, draw and write back `classDef`, `class`, `:::name`, `style` and `linkStyle` (`classDef()`, `addClass()`, `style()`, `edgeStyle()` and `defaultEdgeStyle()` on `FlowchartBuilder`); state, class, ER and block diagrams `classDef`, `class` (`cssClass` in a class diagram), `:::name` and `style`, where Mermaid draws them the same way (`classDef()`, `addClass()` and `style()` on their builders)
- `LayeredGraph`, which ranks the nodes of a directed graph and orders each rank to reduce crossings; `GroupNode` translation
- Flowchart: `FlowShape` (rounded, stadium, subroutine, cylinder, circle, diamond, hexagon), `FlowLine` (solid, dotted, thick), plain and cross link ends (`ArrowHead::Cross`), inline link labels, chains, `&` groups, the `graph` header, the four directions; `subgraph()` taking a closure
- State: composite states at any depth, `<<choice>>`, `<<fork>>`, `<<join>>`, notes, the four directions; `composite()`, `choice()`, `fork()`, `join()`, `noteRightOf()`, `noteLeftOf()`. A choice, fork or join takes no label: giving one, or turning a labelled state into one, is rejected
- Class: `ClassRelationKind` (inheritance, realization, composition, aggregation, dependency, links), class blocks, stereotypes, multiplicities; `extends()`, `implements()`, `title()`
- ER: key markers, attribute comments, non-identifying relationships, hyphenated entity names, `title()`
- Sequence: `actor`, notes, six more arrows, `+` / `-` activation shorthand, nested blocks, `critical`, `break`, `rect`; `loop()`, `opt()`, `break()`, `alt()`, `par()`, `critical()`, `highlight()` taking closures; `noteOver()`, `noteLeftOf()`, `noteRightOf()`, `actor()`; a note keeps its place against the fragment boundaries around it (`SequenceNote::$boundaries`, `boundary()`); `autonumber`, `autonumber off` and `autonumber <start> <step>`, applied from where they are written as in Mermaid (`SequenceNumbering`, `SequenceDiagram::$numbering`, `autonumber()` taking a start and a step)
- Git graph: `CommitType` (`type: REVERSE`, `type: HIGHLIGHT`), `id`, `tag` and `type` on `merge`, `cherry-pick` (`cherryPick()`, and `merge()` taking an id, a tag and a type); the `gitGraph:` and `gitGraph BT:` headers; `branch x order: 2` (`Branch::$order`; `order: 0` counts as no order, as in Mermaid); `commit msg: "..."` (`Commit::$message`, kept and written back, not drawn, as in Mermaid); `cherry-pick parent: "..."` for a merge commit (`Commit::$cherryPickParent`); the `gitGraph` settings `mainBranchName`, `mainBranchOrder`, `showBranches` and `showCommitLabel` from the frontmatter or an init directive, written back to the frontmatter with the theme in one `config:` block, and reported when given to another diagram (`Ignored setting gitGraph`); `mainBranch()`, `withLegend()`, `withoutBranchNames()`, `withoutCommitLabels()` on `GitGraphBuilder`
- Mindmap: `MindmapShape` (square, rounded, circle, hexagon, and the bang `))x((` and cloud `)x(` shapes), quoted labels, relative indentation; the `colorBy: depth` setting, read from the frontmatter or an init directive and written back (`MindmapDiagram::$colorByDepth`, `MindmapDiagramBuilder::colorByDepth()`); `::icon()` and `:::class` lines kept on the node above (`MindmapNode::$icon`, `$classes`) and written back, not drawn
- Kanban: card metadata (`ticket`, `assigned`, `priority`), items without an id
- C4: `C4BoundaryKind` (system, container, plain boundary), `C4Boundary::$kind`, and a `kind` argument on `C4DiagramBuilder::boundary()`
- Architecture: the Mermaid `architecture-beta` grammar, read and written; an edge keeps its sides and arrowheads (`ArchitectureSide`, `ArchitectureRelationship::$fromSide`, `$toSide`, `$arrowAtFrom`, `$arrowAtTo`, and the same on `relationship()`): `--` has no arrowhead, `<--` one at the first service, `<-->` two
- Block: the Mermaid `block-beta` grammar, read and written; `columns`, `space` / `space:2` and the `:2` width of a block or group (`BlockDiagram::$columns`, `$order`, `BlockNode::$width`, `BlockGroup::$width`, `$columns`, `$order`; `columns()`, `space()` and a width on `block()` / `beginGroup()`), laid out and written back; a group's width is written after its label, `block:id["Label"]:2`, the one form Mermaid reads (`block:id:2["Label"]` is rejected with a hint); `columns 0` and a width of 0 are rejected, as Mermaid cannot draw them; a link may end at a group (`g --> c`), drawn to the group's frame
- Pie charts: the Mermaid `pie` grammar (`showData`, a title, quoted labels and their values), read, drawn and written back; `Diagram::pie()` and `PieChartBuilder`
- Gantt charts: the Mermaid `gantt` grammar (`dateFormat`, `axisFormat`, `tickInterval`, sections, tags, `after` and `until`), placed in time as Mermaid places it, drawn and written back; `Diagram::gantt()` and `GanttChartBuilder`
- `tools/mermaid`, a check that parses the canonical output and the docs with Mermaid itself; `composer mermaid`, and a `mermaid` CI job
- `examples/`, runnable scripts indexed in `examples/README.md`, among them `examples/mermaid-tour.php`, every new syntax parsed, drawn and written back

### Changed

- **Breaking:** `FlowchartBuilder::subgraph()` takes `$nodes`, a list or a closure, in place of `$nodeIds`: a call naming `nodeIds:` must be updated
- **Breaking:** git graphs draw no legend unless asked (`withLegend()`), as in Mermaid; `GitGraph::$showLegend` defaults to false
- **Breaking:** `SequenceDiagramBuilder::autonumber()` numbers from where it is called, as Mermaid's `autonumber` does, and `autonumber(false)` stops numbering from there; called before the first message, as before, `autonumber()` numbers them all
- **Breaking:** timeline lines read `period : event`, as Mermaid does, and one period can carry several events. Sources written as `Label : date` need their two sides swapped. Sections are optional. A period holds no colon; an event may hold one that no space follows (`Standup at 10:30`)
- **Breaking:** Mermaid sources read as Mermaid reads them:
  - `A[(DB)]` is a cylinder, where it used to be a rectangle labelled `(DB)`
  - a mindmap line shaped like `f(x)` or `[WIP]` is a shaped node; `MindmapShape::fromDelimiters()` reads delimiters as Mermaid does, the opening one deciding: it returns a shape for pairs it used to refuse with null, such as `[` closed by `)`, and null only for an opening delimiter Mermaid has not
  - a mindmap Markdown string (`` "`...`" ``) on one line is read as its text, its emphasis dropped, and written back plainly; it used to keep its backticks and asterisks as text. One over several lines is rejected
  - a bare `block` header with a row of ids (`block` / `A B`) is read as two blocks; a `title` line, an `A -> B` line or a `block Solver` / `group Core` line keeps the Atelier dialect
  - `a:L <-- R:b` in an architecture diagram is no longer turned into `b --> a`
- **Breaking:** sources and models now rejected, each with a hint:
  - `autonumber 10;` in a sequence diagram, as Mermaid's lexer reads no number right before `;`
  - an ER relationship label holding a double quote, other than one quoted string, which used to be kept with stray quotes
  - a block declared twice, which used to move out of its group and lose the group
  - a block and a group with the same id; `BlockDiagramBuilder::relationship()` to a group id links to the group instead of making a block of that id
- **Breaking:** `toMermaid()` writes what Mermaid reads:
  - flowchart, state, class, ER, kanban, git graph and block titles as a frontmatter block; state, git graph and block titles used to be dropped, and a `title` line in a flowchart or kanban body still parses. Every grammar with a title takes it from the frontmatter; mindmap and requirement diagrams have none
  - `architecture-beta` and `block-beta`; the Atelier dialects under `architecture` and `block` still parse. An architecture id Mermaid reads as a keyword or a side (`Buyer`, `title_bar`, `in`, `column`, `accTitle`) is written with a leading underscore, which the parser takes off again; a quoted architecture label may hold `"` (written `\"`) and brackets; nodes outside any group are written before the groups, so they stay outside when read back
  - kanban as `id[Label]`, read by relative indentation; the 4 and 8 space form still parses. An item without an id takes its text as id when that is free, and a generated one otherwise
  - flowchart labels holding syntax characters, or starting with `/` or `\\`, quoted instead of rejected; a double quote as Mermaid's `#quot;`, read back
  - requirement field values holding more than words in double quotes (`id: "REQ-1"`)
  - a mindmap root built without a shape as a plain label; `root((Text))` is a circle, drawn as one
  - it throws for a model Mermaid would misread: a mindmap label that reads as a shaped node, a block id that is a Mermaid keyword (`end`, `space`, `class`…), a requirement value holding a double quote or a line break
- **Breaking:** preset colors. Every preset has six accents ordered for colour-blind readers: `blueprint()` drops `#e6fbff`, its outline color, and with `neutral()` takes colors that colour-blind readers tell apart from the first accent and from their neighbours; `mono()` starts with a gray instead of its ink, `#111111`, which comes third. Text on a colored fill, and on a `style` or `classDef` fill without `color` (flowchart, state, class, ER and block), takes `Theme::inkOn()`. `neutral()` gets `#7d7567` outlines at 1px and its own `#655e53` edges, which no longer follow `withNodeStrokeColor()`; a git branch name too light to read on the background takes the text color; `default()` and `neutral()` get darker muted text, `dark()` the default font size and spacing; Venn circles fill at 0.3 opacity with full-color outlines, done gantt bars at 0.35
- Requirement relationships are labelled `<<satisfies>>`, as in Mermaid, instead of `satisfies`; dashed with an open arrowhead, a containment solid from a circled cross
- `GitGraphBuilder::direction()` refuses `RightToLeft`, which Mermaid's git graph has not
- `LineParserRunner::parseWithHeader()` accepts a null header and reports it as missing
- **State, class, ER, requirement and C4 diagrams are laid out and routed as flowcharts are** (`Layout\Graph\GraphLayout`): ranked along their edges (as Mermaid ranks them: a class relation from parent to child or whole to part, so a parent stands above its children, any other from its source; C4 persons first and boundaries kept around their elements), with edges that leave and enter along the flow on ports of their own, bend between ranks and skip ranks in free channels, so no edge runs through a box and no two share a stretch; labels keep off boxes, other edges and titles. Edges within one rank and self-loops, in every graph diagram and flowcharts, are drawn as visible loops round the node's far side with their label beside them. State transitions are drawn as rounded orthogonal paths with level labels; class and ER relations that meet the same side of a box are spread along it, so markers and multiplicities stay apart
- In flowchart, state, class, ER, requirement and C4 diagrams, ranks are ordered to reduce crossings; parts that no edge joins are laid out each on its own and packed in rows, left to right in source order, as Mermaid lays out C4 shapes, instead of side by side in one wide row; a node that nothing leads to sits just above its nearest successor instead of on the first rank, so its edges stay short
- Large flowcharts and ER diagrams lay out about twice as fast: edge labels are placed against a grid of what they must avoid, built once per diagram, and the channels of edges that skip ranks are merged when searched rather than when taken
- ER cardinalities are drawn as Mermaid's crow's-foot markers (a bar for one, a circle for zero, Mermaid's curved lens for many) instead of `||` / `o{` text, and entity rows alternate under the header as in Mermaid; a `style` fill fills the whole entity. Attributes are laid out as Mermaid's table, type, name, keys and comment in aligned columns sized to their cells, so comments are drawn and keys line up; an entity without attributes is drawn as its header alone
- Sequence: `<br>` breaks the title of a `loop`, `alt`, `opt`, `par`, `critical` or `break` block and of its branches, as Mermaid draws it, and the header grows for the lines; a block title stands on a halo, as a branch title does, so no lifeline runs through it; fragments leave more room before the message that follows them
- Git graphs: lanes follow the branch `order`; a line across lanes turns over in the gap right after the parent, or right before the merge, and that gap widens until it clears every dot, id and tag beside it, so no line seems to come out of another commit; long ids and tags of one lane push their commits apart, commits with neighbouring tags move apart until both badges fit, and lanes move apart so a tag clears the ids above, top to bottom gap by gap; each branch takes a color of its own past the theme's accents, as Mermaid's eight; a cherry-pick is joined to the commit it copies
- Block diagrams are laid out on Mermaid's grid: one row without `columns`, blocks in source order (the first two are no longer swapped), every block of a grid the same size, a few pixels apart but where a link label stands; a link runs straight between centres, or through the gaps when a block is in the way, its label half way between the blocks it joins; a group shows its label only when it differs from its id, inside its frame
- Architecture diagrams place their services as the edge sides say, on one grid across the groups as Mermaid does, with no "Ungrouped" frame around the services of no group; a group frame never takes in another's service nor overlaps another frame; services no edge places pack into a block; an edge built without sides is placed as `R` to `L`, as it is written; edges leave and enter by their sides and go round the other services, their labels on their longest clear stretch
- Mindmaps spread over both sides of the root as Mermaid's do, each child one gap beyond its own parent, each top-level branch in a colour of its own (outline, tint and connectors), past the theme's accents as Mermaid's eleven sections
- Journey diagrams are laid out as Mermaid lays them out: one row of cards under a header per section, and below each card a face as high as its score, smiling, neutral or sad, so the faces trace how the journey feels
- Timelines: the events of one time period share one dot, one date and one card instead of repeating the date; each card is as wide as its own text, and a section title and a time period break at `<br>` too, as in Mermaid; a lane grows for a tall section title, cards keep clear of the lane edges, and a timeline without sections colors each period as Mermaid does
- Kanban cards take the background color so they stand out from their lane, a priority draws Mermaid's colored rule inside the card's left edge, 3:1 against the card on every preset and in grays on `mono()`, and a card without ticket or details is no taller than its label
- Gantt: done bars keep their section color, faded with a dashed edge, critical ones are ringed in the text color, the section bands reach the labels written past the plot, and every other band is stronger
- Pie slices, and gantt, timeline and journey sections and kanban columns, take lighter and darker versions of the accents after them, as Mermaid derives pie1 to pie12, each distinct from the ones before, 3:1 against the background and readable under `inkOn()` text; when none is left, colors repeat, never on neighbours, and a repeated pie slice and its swatch are hatched; slices of no value no longer count in the colors' round

### Removed

- The 420 x 260 minimum canvas of mindmaps and the 680 x 220 one of timelines: both fit their content
- The id printed under a block's label, and a kanban card's id, which Mermaid never shows: a card shows its ticket

### Fixed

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
- Pie slice colors repeated past the accents, so the legend no longer told slices apart (see Changed)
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
