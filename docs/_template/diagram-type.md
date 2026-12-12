# Template: a diagram type page

Every page in `docs/diagrams/` except `overview.md` follows this template.
`tests/Docs/DiagramDocStructureTest` checks the H2 sections, their order and
the table of contents; `tests/Docs/DocExamplesTest` checks the quoted examples;
`tests/Docs/DocFiguresTest` checks the figures.

The page for `<page>` (such as `flowchart` or `state-diagram`):

1. Frontmatter: `order`, `title`, `description`.
2. `# <Type> diagrams`, then one sentence that says what the type is.
3. The intro figure, drawn from the example in `Theme::default()`, with its
   `Theme::dark()` twin:

   ```html
   <figure class="diagram-intro">
   <picture>
   <source media="(prefers-color-scheme: dark)" srcset="../images/<page>-dark.svg">
   <img src="../images/<page>.svg" alt="What the figure shows, precisely">
   </picture>
   <figcaption>What to notice in it.</figcaption>
   </figure>
   ```

4. The table of contents: one link per H2 section below.
5. The sections, in this order:

| Section | Content |
|---|---|
| `## When to use` | Two or three lines, then "Use <other type> instead when…". |
| `## Example` | The Mermaid source, quoted from `docs/examples/<page>.mmd`, then the builder for the same diagram, quoted from `docs/examples/<page>.php`, then one "render it" line. A type without a grammar (Venn) shows the builder only. |
| `## Mermaid syntax` | The header, a Statement / Meaning table, the rules in short lists, then "Not supported": Mermaid feature / here (rejected, dropped when lenient, ignored) / write instead. Base it on Mermaid's own examples (`tests/Parser/Fixtures/mermaid/docs/expected.php`). |
| `## Builder API` | Every public method of the builder, in this order: content, structure, styling, `title()`, `diagram()`, `build()`. One argument table per method that takes arguments. |
| `## Styling` | The `classDef` / `class` / `:::` / `style` / `linkStyle` this type reads, or "No style statements: use a Theme." Link to the styling guide. |
| `## Layout and options` | The options table, a variant figure when one helps, and three lines on how the layout engine draws the type. |
| `## Themes` | A Theme field / Used for table, then one preset other than `default()` and `dark()`, drawn from the example, with an honest caption. |
| `## Round-trip` | What `toMermaid()` writes for the example, what it normalises, and what is lost. |
| `## Errors` | Three to five real messages, triggered from the code: You write / Message / Write instead. Quote the diagnostic's message, without the place `getMessage()` adds. End with: Errors common to every type are in [Troubleshooting](../guides/troubleshooting.md). |
| `## Model` | The namespace, the classes and their fields, immutability. |

Quote an example with `<!-- example: ../examples/<page>.mmd -->` on the line
directly above its fence. The fence holds the file, byte for byte.

A PHP example file starts with `<?php` and a blank line and ends with a blank
line and `return $diagram;`; the page quotes what lies between. After changing
an example, run `php tools/generate-doc-figures.php` and look at the figures.

Style: plain, precise English; short sentences; examples first; sentence case
headings. Every statement must be true of the code: run every snippet.
