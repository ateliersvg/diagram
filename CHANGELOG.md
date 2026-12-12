# Changelog

Public API and behaviour changes only. Versions follow Semantic Versioning.

## Unreleased

### Added

- `Theme\Contrast::distance()`, how far apart two colors look (CIE76)
- `ShapeStyle::$hatch` / `$hatchAngle` and `LegendEntry::$hatch` / `$hatchAngle`: lines drawn over a fill, written to SVG as a `<pattern>`
- `Theme::with*()` methods, one per setting, each returning a checked copy; `Diagram::withTheme()` and `getTheme()`; the theme a Mermaid source sets (frontmatter `config: theme:` or `%%{init: ...}%%`) applies when the renderer is given none, `default`, `dark` and `neutral` mapping to their presets, and every setting left unapplied is listed by `ParseResult::getWarnings()`
- `Preamble`: frontmatter `title`, `accTitle` / `accDescr`, `%%` comment lines, and the `;` that ends a flowchart, sequence, ER or requirement statement, read once for every grammar, by `Diagram::fromMermaid()` and by a grammar parser used on its own
- `strict: false` on `Diagram::fromMermaid()`, `Diagram::tryFromMermaid()`, `MermaidParser::parse()` and `tryParse()`: the presentation statements a grammar cannot draw (`click`, a style statement it rejects, C4 `Update*()`…) are dropped and listed by `ParseResult::getWarnings()` under `parser.ignored_statement`
- `Diagram::describedAs()`, the accessible name and description written as SVG `<title>` / `<desc>` and Mermaid `accTitle` / `accDescr`; a description on several lines is written as an `accDescr { }` block
- `diagram()` on every builder, ending a chain with a wrapped `Diagram`
- `Scene::withAccessibility()`
- `Direction::BottomToTop` and `Direction::RightToLeft`, with `keyword()` and `fromKeyword()` for the Mermaid spelling
- Flowchart: `FlowShape` (rounded, stadium, subroutine, cylinder, circle, diamond, hexagon), `FlowLine` (solid, dotted, thick), plain and cross link ends, inline link labels, chains, `&` groups, the `graph` header, the four directions
- Flowchart: `subgraph()` taking a closure
- `ArrowHead::Cross`
- `LayeredGraph`, which ranks the nodes of a directed graph and orders each rank to reduce crossings
- State: composite states at any depth, `<<choice>>`, `<<fork>>`, `<<join>>`, notes, the four directions; `composite()`, `choice()`, `fork()`, `join()`, `noteRightOf()`, `noteLeftOf()`
- Class: `ClassRelationKind` (inheritance, realization, composition, aggregation, dependency, links), class blocks, stereotypes, multiplicities; `extends()`, `implements()`, `title()`
- ER: key markers, attribute comments, non-identifying relationships, hyphenated entity names, `title()`
- `GroupNode` translation
- Sequence: `actor`, notes, `autonumber`, six more arrows, `+` / `-` activation shorthand, nested blocks, `critical`, `break`, `rect`
- Sequence: `loop()`, `opt()`, `break()`, `alt()`, `par()`, `critical()`, `highlight()` taking closures; `noteOver()`, `noteLeftOf()`, `noteRightOf()`, `actor()`, `autonumber()`; a note keeps its place against the fragment boundaries around it (`SequenceNote::$boundaries`, `boundary()`)
- Git graph: `CommitType` (`type: REVERSE`, `type: HIGHLIGHT`), `id`, `tag` and `type` on `merge`, `cherry-pick`; `cherryPick()`, and `merge()` taking an id, a tag and a type
- Mindmap: `MindmapShape` (square, rounded, circle, hexagon), quoted labels, relative indentation
- Kanban: card metadata (`ticket`, `assigned`, `priority`), items without an id
- C4: `C4BoundaryKind` (system, container, plain boundary), `C4Boundary::$kind`, and a `kind` argument on `C4DiagramBuilder::boundary()`
- Architecture: the Mermaid `architecture-beta` grammar, read and written
- Block: the Mermaid `block-beta` grammar, read and written
- `tools/mermaid`, a check that parses the canonical output and the docs with Mermaid itself; `composer mermaid`, and a `mermaid` CI job
- `examples/mermaid-tour.php`, every new syntax parsed, drawn and written back
- Flowchart styles: `classDef`, `class`, `:::name`, `style` and `linkStyle`, read, drawn and written back; `classDef()`, `addClass()`, `style()`, `edgeStyle()` and `defaultEdgeStyle()` on `FlowchartBuilder`
- `Model\Style` and `Model\StyleSheet`, the Mermaid style properties a diagram can draw (`fill`, `stroke`, `stroke-width`, `stroke-dasharray`, `color`, `font-weight`) and how they cascade
- Pie charts: the Mermaid `pie` grammar (`showData`, a title, quoted labels and their values), read, drawn and written back; `Diagram::pie()` and `PieChartBuilder`
- Gantt charts: the Mermaid `gantt` grammar (`dateFormat`, `axisFormat`, `tickInterval`, sections, tags, `after` and `until`), placed in time as Mermaid places it, drawn and written back; `Diagram::gantt()` and `GanttChartBuilder`
- Parse errors say what to write instead: a hint for common mistakes and unsupported Mermaid features, "parse with strict: false" for a rejected presentation statement, and the closest header for an unknown one
- Sequence diagrams: `autonumber off` and `autonumber <start> <step>`, applied from where they are written as in Mermaid (`SequenceNumbering`, `SequenceDiagram::$numbering`, `autonumber()` taking a start and a step)
- A Mermaid directive may share its line with the header: `%%{init: …}%% flowchart TD`
- State, class, ER and block diagram styles: `classDef`, `class` (`cssClass` in a class diagram), `:::name` and `style`, read, drawn and written back where Mermaid draws them the same way; `classDef()`, `addClass()` and `style()` on their builders
- Mermaid's `<br>` breaks labels in flowchart, sequence, state, class, ER, timeline, mindmap, kanban and block diagrams (kept as `"\n"`, written back as `<br/>`, or `<br>` in a timeline, which reads only that one), and long flowchart, mindmap, timeline and sequence message labels wrap instead of overflowing
- Git graph: Mermaid's `gitGraph:` and `gitGraph BT:` headers, `branch x order: 2` (`Branch::$order`), `commit msg: "..."` (`Commit::$message`, kept and written back, not drawn, as in Mermaid), `cherry-pick parent: "..."` for a merge commit (`Commit::$cherryPickParent`), and the `gitGraph` settings `mainBranchName`, `mainBranchOrder`, `showBranches` and `showCommitLabel` from the frontmatter or an init directive, written back to the frontmatter; `mainBranch()`, `withLegend()`, `withoutBranchNames()`, `withoutCommitLabels()` on `GitGraphBuilder`
- Block: `columns`, `space` / `space:2` and the `:2` width of a block or group are kept (`BlockDiagram::$columns`, `$order`, `BlockNode::$width`, `BlockGroup::$width`, `$columns`, `$order`), laid out and written back; `columns()`, `space()` and a width on `block()` / `beginGroup()`; a group's width is written after its label, `block:id["Label"]:2`, the one form Mermaid reads (`block:id:2["Label"]` is rejected with a hint); `columns 0` and a width of 0 are rejected, as Mermaid cannot draw them
- Block: a link may end at a group, as in Mermaid (`g --> c`), and is drawn to the group's frame; `relationship()` no longer makes a block of a group id, and a block and a group may not share an id
- Architecture: an edge keeps its sides and arrowheads (`ArchitectureSide`, `ArchitectureRelationship::$fromSide`, `$toSide`, `$arrowAtFrom`, `$arrowAtTo`, and the same on `relationship()`), read and written back: `--` has no arrowhead, `<--` one at the first service, `<-->` two
- Mindmap: the bang `))x((` and cloud `)x(` shapes, read as Mermaid reads delimiters, drawn and written back (`MindmapShape::Bang`, `Cloud`); the `colorBy: depth` setting, read from the frontmatter or an init directive and written back (`MindmapDiagram::$colorByDepth`, `MindmapDiagramBuilder::colorByDepth()`); `::icon()` and `:::class` lines kept on the node above (`MindmapNode::$icon`, `$classes`) and written back, not drawn

### Changed

- Preset accents: `blueprint()` drops `#e6fbff`, its outline color, and with `neutral()` takes colors that colour-blind readers tell apart from the first accent and from their neighbours; `mono()` starts with a gray instead of its ink, `#111111`, which comes third
- Sequence: `<br>` breaks the title of a `loop`, `alt`, `opt`, `par`, `critical` or `break` block and of its branches, as Mermaid draws it, and the header grows for the lines; a block title stands on a halo, as a branch title does, so no lifeline runs through it; `autonumber 10;` in a sequence diagram is rejected with a hint, as Mermaid's lexer reads no number right before `;`
- The ER crow's foot is Mermaid's curved lens, two curves from either side of the line at the entity's border to the line 18 px out, instead of three straight prongs
- Requirement relationships are labelled `<<satisfies>>`, as in Mermaid, instead of `«satisfies»`
- **Every preset is readable**: `Theme::$edgeColor` and `withEdgeColor()` color connectors (null follows `nodeStrokeColor`); text on a colored fill, and on a `style` or `classDef` fill without `color` (flowchart, state, class, ER and block), takes `Theme::inkOn()`, the theme text or background color with the higher WCAG contrast (`Theme\Contrast`); every preset has six accents ordered for colour-blind readers; `neutral()` gets `#7d7567` outlines at 1px and its own `#655e53` edges (which no longer follow `withNodeStrokeColor()`), a git branch name too light to read on the background takes the text color, `default()` and `neutral()` darker muted text, `dark()` the default font size and spacing; Venn circles fill at 0.3 opacity with full-color outlines, done gantt bars at 0.35
- `SequenceDiagramBuilder::autonumber()` numbers from where it is called, as Mermaid's `autonumber` does, and `autonumber(false)` stops numbering from there; called before the first message, as before, `autonumber()` numbers them all
- **Timeline lines read `period : event`**, as Mermaid does, and one period can carry several events. Sources written as `Label : date` need their two sides swapped. Sections are optional. A period holds no colon; an event may hold one that no space follows (`Standup at 10:30`)
- Every grammar with a title takes it from the frontmatter; mindmap and requirement diagrams have none
- `LineParserRunner::parseWithHeader()` accepts a null header and reports it as missing
- Flowchart titles are written as a frontmatter block, the form Mermaid reads; a `title` line in the body still parses
- Flowchart labels holding syntax characters, or starting with `/` or `\\`, are quoted instead of rejected; a double quote is written as Mermaid's `#quot;` and read back
- `GitGraphBuilder::direction()` refuses `RightToLeft`, which Mermaid's git graph has not
- Flowchart ranks are ordered to reduce crossings
- `A[(DB)]` is a cylinder, where it used to be a rectangle labelled `(DB)`
- State, class, ER, kanban, git graph and block titles are written as a frontmatter block; state, git graph and block titles used to be dropped, and a `title` line in a kanban body still parses
- Kanban is written as `id[Label]` and read by relative indentation; the 4 and 8 space form still parses. An item without an id takes its text as id when that is free, and a generated one otherwise
- A mindmap line shaped like `f(x)` or `[WIP]` is a shaped node, as Mermaid reads it; `toMermaid()` rejects a plain label of that form
- `MindmapShape::fromDelimiters()` reads delimiters as Mermaid does, the opening one deciding: it returns a shape for pairs it used to refuse with null, such as `[` closed by `)`, and null only for an opening delimiter Mermaid has not
- A mindmap Markdown string (`` "`...`" ``) on one line is read as its text, its emphasis dropped, and written back plainly; it used to keep its backticks and asterisks as text. One over several lines is rejected
- A mindmap root built without a shape is written as a plain label; `root((Text))` is a circle, drawn as one
- Requirement field values holding more than words are written in double quotes (`id: "REQ-1"`), the form Mermaid reads; a value holding a double quote is rejected by `toMermaid()`
- Sequence fragments leave more room before the message that follows them
- Git commits with neighbouring tags move apart until both badges fit
- **`toMermaid()` writes `architecture-beta` and `block-beta`**, which Mermaid reads; the Atelier dialects under `architecture` and `block` still parse. An architecture id Mermaid reads as a keyword or a side (`Buyer`, `title_bar`, `in`, `column`, `accTitle`) is written with a leading underscore, which the parser takes off again; a quoted architecture label may hold `"` (written `\"`) and brackets. A block id Mermaid reads as a keyword (`end`, `space`, `class`…) is rejected by `toMermaid()`
- A bare `block` header with a row of ids (`block` / `A B`) is read as Mermaid does, as two blocks; a `title` line, an `A -> B` line or a `block Solver` / `group Core` line keeps the Atelier dialect
- Architecture nodes outside any group are written before the groups, so they stay outside when read back
- A class diagram stacks a parent above its children
- An ER relationship label holding a double quote, other than one quoted string, is rejected instead of kept with stray quotes
- A choice, fork or join takes no label: giving one to such a state, or turning a labelled state into one, is rejected
- Class and ER relations that meet the same side of a box are spread along it, so markers and multiplicities stay apart
- `FlowchartBuilder::subgraph()` takes `$nodes`, a list or a closure, in place of `$nodeIds`: a call naming `nodeIds:` must be updated
- A flowchart `classDef`, `class`, `style` or `linkStyle` is read in strict mode and kept in lenient mode; lenient mode drops only one that a strict parse rejects
- The same goes for state, class, ER and block diagrams: their styles are read in strict mode, and lenient mode drops only one that a strict parse rejects
- Git graphs draw no legend unless asked (`withLegend()`), as Mermaid; lanes follow the branch `order`; a line across lanes turns over in the gap right after the parent, or right before the merge, and that gap widens until it clears every dot, id and tag beside it, so no line seems to come out of another commit; long ids and tags of one lane push their commits apart, and lanes move apart so a tag clears the ids above, top to bottom gap by gap; each branch takes a color of its own past the theme's accents, as Mermaid's eight; a cherry-pick is joined to the commit it copies; `order: 0` counts as no order, as in Mermaid; a theme and `gitGraph` settings are written in one `config:` block, and `gitGraph` settings given to another diagram are reported (`Ignored setting gitGraph`)
- Block diagrams are laid out on Mermaid's grid: one row without `columns`, blocks in source order (the first two are no longer swapped), every block of a grid the same size, a few pixels apart but where a link label stands; a link runs straight between centres, or through the gaps when a block is in the way, its label half way between the blocks it joins; the id is no longer printed under the label, and a group shows its label only when it differs from its id, inside its frame
- Architecture diagrams place their services as the edge sides say, on one grid across the groups as Mermaid does, with no "Ungrouped" frame around the services of no group; a group frame never takes in another's service nor overlaps another frame; services no edge places pack into a block; an edge built without sides is placed as `R` to `L`, as it is written; edges leave and enter by their sides and go round the other services, their labels on their longest clear stretch; `a:L <-- R:b` is no longer turned into `b --> a`
- Mindmaps spread over both sides of the root as Mermaid's do, each child one gap beyond its own parent, each top-level branch in a colour of its own (outline, tint and connectors), past the theme's accents as Mermaid's eleven sections, on a canvas that fits the content; the 420 x 260 minimum is gone
- Large flowcharts and ER diagrams lay out about twice as fast: edge labels are placed against a grid of what they must avoid, built once per diagram, and the channels of edges that skip ranks are merged when searched rather than when taken
- **State, class, ER, requirement and C4 diagrams are laid out and routed as flowcharts are** (`Layout\Graph\GraphLayout`): ranked along their edges (as Mermaid ranks them: a class relation from parent to child or whole to part, any other from its source; C4 persons first and boundaries kept around their elements), with edges that leave and enter along the flow on ports of their own, bend between ranks and skip ranks in free channels, so no edge runs through a box and no two share a stretch; labels keep off boxes, other edges and titles. Requirement relationships are labelled `«kind»`, dashed with an open arrowhead, a containment solid from a circled cross; edges within one rank and self-loops, in every graph diagram and flowcharts, are drawn as visible loops round the node's far side with their label beside them. State transitions are drawn as rounded orthogonal paths with level labels
- Parts of a flowchart, state, class, ER, requirement or C4 diagram that no edge joins are laid out each on its own and packed in rows, left to right in source order, as Mermaid lays out C4 shapes, instead of side by side in one wide row
- In every ranked diagram, a node that nothing leads to sits just above its nearest successor instead of on the first rank, so its edges stay short
- ER cardinalities are drawn as Mermaid's crow's-foot markers (a bar for one, a circle for zero, a three-pronged foot for many) instead of `||` / `o{` text, and entity rows alternate under the header as in Mermaid; a `style` fill fills the whole entity
- ER attributes are laid out as Mermaid's table, type, name, keys and comment in aligned columns sized to their cells, so comments are drawn and keys line up; an entity without attributes is drawn as its header alone

### Fixed

- State notes: a note with no transition of its own could be packed away from its state; an edge could run between a state and its note, its label on the note's link; and a note's link crossed the state's self-loops on the note's side. A note stays beside its state as one obstacle, labels keep off its link, and the loops keep to the far half of the side, the link leaving from the near end
- A relationship label inside a C4 boundary, or an edge label inside a flowchart subgraph with a `fill` style, sat on a patch of the page colour; its halo takes the fill of the innermost boundary or subgraph holding it
- State transitions at a choice, or at the start or end, stopped on the square around the diamond or circle, short of the shape when off its middle; they end on the diamond or circle, as flowchart edges end on their shapes
- A flowchart subgraph whose id is listed inside another subgraph nests in it, as in Mermaid, instead of failing with "references unknown node"; a subgraph that lists only itself, or only subgraphs that end up elsewhere, is drawn as a box with its title
- Flowchart edges leave and enter their nodes along the flow, bend at levels of their own between ranks, end on the shape's outline and run beside the ranks they skip, so they no longer cross nodes or end in sideways arrowheads; edge labels get room of their own; subgraphs are laid out with their nodes, keeping non-members out, nested frames inset and each title clear, and a node listed in two subgraphs goes to the first to close, as in Mermaid
- Two edges of a ranked diagram could run on one line: an edge going back along a channel next to a forward edge's last stretch, as on the "revise" transition of a state machine drawn left to right, or an edge leaving a node right across a gap from where another reaches the next rank, which read as one line through both; a channel now keeps clear of the nodes beside the ranks it passes, and a port facing another across a gap moves a pitch aside
- Labels of parallel edges between two ranks of a ranked diagram (state, class, ER, requirement, C4, flowchart) sat on one level a port apart and covered each other; the edges now move apart onto lanes, their labels side by side and clear of the other edges crossing that level
- An edge between two ranks that would leave its port a few pixels off the port it reaches runs straight instead of jogging aside
- The markers at the two ends of an ER self-relationship overlapped, on an entity without attributes or with two such relationships, and nested self-loops in every ranked diagram ran their labels over each other; a node's self-loops now stack along its far side, their ends spread at most two port pitches apart, and an entity grows to hold its self-relationships' markers apart
- Dense ranked diagrams took far more memory than they need: a 300-node requirement diagram with 1 800 labelled relations peaked near 200 MB and came out 86 000 px wide. A long edge keeps room for its label only through the middle of the ranks it skips, where the label sits, and long segments are filed once for label placement; the same diagram now peaks near 35 MB
- A flowchart edge sent around a node in its way ran along the borders of its source and target, and ended in a sideways arrowhead
- A flowchart edge label could sit over the segments of another edge, as on the far exit of a decision with a long label
- A flowchart edge to a subgraph id drew a new node named after the subgraph; it now ends on the cluster's frame, as in Mermaid, and reads back the same
- A flowchart subgraph whose nodes all went to a subgraph closed before it disappeared from the drawing and from `toMermaid()`; it is drawn as a box with its title, as Mermaid draws it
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
- A block declared twice moved out of its group, and the group was lost; a second declaration is now rejected
- CJK and emoji labels were measured as narrow Latin letters and overflowed their boxes: ideographs (the supplementary planes' too, such as 𠮷), kana, Hangul and fullwidth forms take a full em, emoji, keycaps and tag-spelled subdivision flags 1.15 em, and combining marks, joiners, variation selectors and skin tones nothing; a line of CJK text, which has no spaces, may now break between two wide glyphs, though not before closing punctuation or a small kana, so it wraps in nodes and timeline cards
- Kanban cards showed their ids, which Mermaid never shows: a card shows its ticket, and a card without ticket or details is no taller than its label. Cards take the background color so they stand out from their lane, a priority draws Mermaid's colored rule inside the card's left edge, 3:1 against the card on every preset and in grays on `mono()`, and a title wider than the board widens the canvas
- Venn set names were squeezed into narrow boxes, and on a `targetSize()` canvas drawn inside the circles over the region labels: they sit outside the circles, above or below, with the cardinality, never drawn before, in a muted line under the name
- Venn region labels crossed the circle outlines and ran into each other: each wraps inside the largest circle that fits its region, the circles grow for it, and a label still too long is written smaller, then cut with an ellipsis. A `targetSize()` canvas too small for the names drops them rather than collapsing the circles
- A rectangle whose corner radius passed half a side rendered as an ellipse: the radius stops at half the shorter side, making a pill
- Pie slice colors repeated past the accents, so the legend no longer told slices apart: slices, and gantt, timeline and journey sections and kanban columns, take lighter and darker versions of the accents after them, as Mermaid derives pie1 to pie12, each distinct from the ones before, 3:1 against the background and readable under `inkOn()` text; when none is left, colors repeat, never on neighbours, and a repeated pie slice and its swatch are hatched; slices of no value no longer count in the colors' round
- Journey diagrams are laid out as Mermaid lays them out: one row of cards under a header per section, and below each card a face as high as its score, smiling, neutral or sad, so the faces trace how the journey feels. Task and actor text are measured, so they no longer overflow their card or run into each other, and a long title widens the canvas instead of being cropped
- Timeline titles wider than the lanes were cropped: the canvas widens for them. The events of one time period share one dot, one date and one card instead of repeating the date; each card is as wide as its own text, and a section title and a time period break at `<br>` too, as in Mermaid. A lane grows for a tall section title, cards keep clear of the lane edges, a timeline without sections colors each period as Mermaid does, and the 680 by 220 minimum canvas is gone
- Gantt tick labels overlapped and, when the axis format was coarser than the ticks, repeated: only every k-th tick is labelled, the axis widening up to 96 spacing units when fewer than five labels would be left; a label equal to the one before is not written, and without an `axisFormat` each label says when its tick is: the date a day or more apart, otherwise the time, with the date on the first label of each day. Done bars keep their section color, faded with a dashed edge, critical ones are ringed in the text color, the section bands reach the labels written past the plot, every other band is stronger, and a patterned canvas no longer shows a second grid under the plot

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
