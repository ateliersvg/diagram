# Mermaid check

`toMermaid()` promises Mermaid that Mermaid reads. This tool holds the package to it: it parses Mermaid sources with Mermaid itself and lists the ones Mermaid rejects.

```bash
npm install --prefix tools/mermaid
composer mermaid
```

`composer mermaid` checks every `canonical.mmd` of the parser corpus (`tests/Parser/Fixtures/mermaid/accepted`) and every `mermaid` block of the docs and the README. CI runs the same command in the `mermaid` job.

To check other sources, pass files or directories:

```bash
node tools/mermaid/validate.mjs path/to/diagram.mmd docs/
```

A block that only the Atelier parser reads (an earlier dialect, kept for existing sources) opts out with a comment on the line above its fence:

````markdown
<!-- mermaid-check: skip -->
```mermaid
architecture
    component App [Frontend app]
```
````
