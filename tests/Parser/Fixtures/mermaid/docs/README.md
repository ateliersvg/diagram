# Mermaid documentation examples

Every example of Mermaid's syntax pages, one folder per grammar, numbered in
page order (duplicates kept once). Source: the `mermaid` and
`mermaid-example` blocks of
https://github.com/mermaid-js/mermaid/tree/mermaid@12.4.1/packages/mermaid/src/docs/syntax
(published at https://mermaid.js.org/syntax/<type>.html), MIT licence,
Copyright (c) 2014 - 2022 Knut Sveidqvist.

| folder | page |
|---|---|
| architecture | architecture.md |
| block | block.md |
| c4 | c4.md |
| class | classDiagram.md |
| er | entityRelationshipDiagram.md |
| flowchart | flowchart.md |
| gantt | gantt.md |
| git | gitgraph.md |
| journey | userJourney.md |
| kanban | kanban.md |
| mindmap | mindmap.md |
| pie | pie.md |
| requirement | requirementDiagram.md |
| sequence | sequenceDiagram.md |
| state | stateDiagram.md |
| timeline | timeline.md |
| venn | venn.md |

`expected.php` says what each example does:

- `'strict'`: it parses as written, draws, and `toMermaid()` reads back to
  the same text;
- `'lenient'`: only `strict: false` reads it, after dropping presentation
  statements (listed as warnings); it then draws and round-trips the same way;
- `['line', 'code', 'message']`: both modes reject it on that line with that
  diagnostic. These are the Mermaid features not supported yet.

`MermaidDocsCorpusTest` checks every entry. When a change makes an example
read, turn its entry into `'strict'` or `'lenient'`.
