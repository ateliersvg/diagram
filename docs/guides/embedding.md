---
order: 32
title: Embedding
description: Putting a diagram in a page: inline SVG, an img tag, a file, a data URI, Markdown; sizing, dark mode, fonts, several diagrams on one page, and caching.
---
# Embedding

`toSvg()` returns a complete SVG document as a string. Where it goes decides what you can do with it:

| Form | Code | Page CSS and fonts | Accessible name |
|---|---|---|---|
| [Inline](#inline-svg) | `echo $diagram->toSvg()` | reach the SVG | the SVG's `<title>` |
| [`<img>`](#an-image-file) | `$diagram->saveSvg('public/flow.svg')` | do not reach it | the `alt` attribute |
| [Data URI](#a-data-uri) | `'data:image/svg+xml;base64,'.base64_encode($svg)` | do not reach it | the `alt` attribute |
| [Markdown](#markdown) | `$diagram->toMarkdown()` | drawn by the Markdown host's Mermaid | the host's |

- [Inline SVG](#inline-svg)
- [An image file](#an-image-file)
- [A data URI](#a-data-uri)
- [Markdown](#markdown)
- [Size](#size)
- [Dark mode](#dark-mode)
- [Fonts](#fonts)
- [Several diagrams on one page](#several-diagrams-on-one-page)
- [Caching](#caching)

## Inline SVG

```php
use Atelier\Diagram\Diagram;

$svg = Diagram::fromMermaid($source)->toSvg();
```

```html
<figure class="diagram"><?= $svg ?></figure>
```

The string starts with an XML declaration, which an HTML parser ignores. To leave it out, go through the document:

```php
use Atelier\Diagram\Diagram;

$document = Diagram::fromMermaid($source)->toSvgDocument();
$document->setOmitXmlDeclaration(true);

$svg = (string) $document;
```

The root element carries `class="atelier-diagram"` and `data-renderer="atelier/diagram"`, for your CSS.

Inline, the SVG's text is selectable and searchable, page CSS reaches it, and its colours can come from [CSS variables](theming.md#colours-from-css-variables).

## An image file

```php
use Atelier\Diagram\Diagram;

Diagram::fromMermaid($source)->saveSvg('public/flow.svg');
```

```html
<img src="/flow.svg" alt="Deploy pipeline: push, build, test, staging" width="620">
```

`saveSvg()` returns the diagram, and throws a `RuntimeException` when the file cannot be written. Serve the file as `image/svg+xml`.

An SVG in an `<img>` is drawn on its own: page CSS, page fonts and the SVG's `<title>` do not reach the reader. Write the `alt` text; see [Accessibility](accessibility.md).

For a PNG, convert the file: `rsvg-convert -w 1200 flow.svg -o flow.png`.

## A data URI

```php
use Atelier\Diagram\Diagram;

$svg = Diagram::fromMermaid($source)->toSvg();

echo '<img src="data:image/svg+xml;base64,', base64_encode($svg), '" alt="Deploy pipeline">';
```

No extra request, and the same limits as an image file. Base64 makes the markup a third larger.

## Markdown

On a host that draws Mermaid itself (GitHub, GitLab, many wikis), write the diagram as Mermaid:

```php
use Atelier\Diagram\Diagram;

echo Diagram::fromMermaid($source)->toMarkdown();   // a ```mermaid fenced block
```

`toMarkdown()` wraps `toMermaid()` in a fence. The host draws it with Mermaid, not with this package, so it looks like Mermaid's drawing. Venn diagrams have no Mermaid form and throw.

## Size

The SVG has a `width`, a `height` and a `viewBox`, in px, set by the layout. To fit it to its container:

```css
.diagram svg {
    max-width: 100%;
    height: auto;
}
```

The drawing scales; text scales with it. To make a diagram larger or smaller at the source, change the theme's `fontSize` and `spacingUnit`.

## Dark mode

For an inline SVG, use [CSS variables](theming.md#colours-from-css-variables).

For images, render a light and a dark file, and let the browser choose:

```php
use Atelier\Diagram\Diagram;
use Atelier\Diagram\Theme\Theme;

$diagram = Diagram::fromMermaid($source);
$diagram->saveSvg('public/flow.svg', Theme::default());
$diagram->saveSvg('public/flow-dark.svg', Theme::dark());
```

```html
<picture>
  <source media="(prefers-color-scheme: dark)" srcset="/flow-dark.svg">
  <img src="/flow.svg" alt="Deploy pipeline: push, build, test, staging">
</picture>
```

This documentation does the same for every type page's first figure.

## Fonts

The SVG names a font family (`Helvetica, Arial, sans-serif` by default) and embeds no font. The viewer draws the first family it has. Text is measured with Helvetica's widths, wider for a `monospace` family, so a font much wider than Helvetica can overflow its boxes.

Inline, a web font of the page can be used: name it in the theme with `withFont()`. In an `<img>`, only the reader's installed fonts are available.

## Several diagrams on one page

Several inline SVGs can share a page. Each one sets its own colours in attributes, so their themes do not mix.

A theme with a background pattern defines it with an id fixed by its kind: `adi-bg-grid` or `adi-bg-dots`. Two inline diagrams with different grids on one page both draw the first one's; give them the same pattern, or use images. Pie hatches take ids derived from their colours and angle, so two equal ids always draw equal hatches.

## Caching

The same model and theme give the same SVG, byte for byte. Render once, and store the string or the file, keyed by a hash of the source and the theme you pass:

```php
use Atelier\Diagram\Diagram;

$cache = sys_get_temp_dir().'/diagrams';
is_dir($cache) || mkdir($cache);

$file = $cache.'/'.hash('xxh128', $source).'.svg';
if (!is_file($file)) {
    Diagram::fromMermaid($source)->saveSvg($file);
}
```

Clear the cache when you update the package: a new release can draw differently.
