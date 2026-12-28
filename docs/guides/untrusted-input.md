---
order: 33
title: Untrusted input
description: 'Drawing Mermaid that users write: tryFromMermaid(), strict or lenient mode, input limits, what the SVG can and cannot contain, and how to show errors.'
---
# Untrusted input

A wiki, a ticket tracker or a chat lets users write Mermaid. This page covers what to do with text you did not write.

```php
use Atelier\Diagram\Diagram;
use Atelier\Diagram\Parser\Support\ParserInputLimits;

$result = Diagram::tryFromMermaid($source, new ParserInputLimits(maxSourceBytes: 100_000, maxLineBytes: 4_096), strict: false);

if ($result->isFailure()) {
    $error = $result->getDiagnostic();
    echo '<p class="diagram-error">', htmlspecialchars($error->message.' at line '.$error->lineNumber()), '</p>';
} else {
    echo $result->getModel()->toSvg();
}
```

- [Catch failures](#catch-failures)
- [Strict or lenient](#strict-or-lenient)
- [Input limits](#input-limits)
- [What the SVG holds](#what-the-svg-holds)
- [Showing errors](#showing-errors)

## Catch failures

`Diagram::tryFromMermaid()` returns a `ParseResult` and does not throw on bad input: `isFailure()` says whether the text was rejected, `getDiagnostic()` why, and `getWarnings()` what a lenient parse dropped. [API](../reference/api.md#parseresult) lists every method.

`Diagram::fromMermaid()` throws a `ParseException` instead. Either way, every rejection of the text has a message, a code and a line; see [Diagnostic codes](../reference/diagnostic-codes.md).

## Strict or lenient

A strict parse (the default) rejects any statement it cannot read exactly. A lenient parse (`strict: false`) drops the statements that only change the look and that this package does not draw, such as `click` or a style with an unsupported property, and lists each one in `getWarnings()`.

For text written by users, lenient is usually the better choice: a source written for Mermaid draws, without its links and callbacks. Use strict when the author can fix the source and should know about every statement that does not draw, as in a docs build. A statement that changes the structure fails in both modes. See [lenient mode](../reference/mermaid.md#lenient-mode) for what each grammar drops.

## Input limits

The parser checks the size of the text before it reads it:

| Limit | Default | Error |
|---|---|---|
| `maxSourceBytes` | 1,000,000 (`ParserInputLimits::DEFAULT_MAX_SOURCE_BYTES`) | `Parser source exceeds maximum size of 100 bytes, got 300 bytes` (`parser.source_too_large`) |
| `maxLineBytes` | 16,384 (`ParserInputLimits::DEFAULT_MAX_LINE_BYTES`) | `Parser source line exceeds maximum length of 100 bytes` (`parser.line_too_long`) |

The errors above are for limits of 100 bytes. Pass your limits as the second argument of `fromMermaid()` or `tryFromMermaid()`; a limit that is not positive throws an `InvalidArgumentException`:

```php
use Atelier\Diagram\Diagram;
use Atelier\Diagram\Parser\Support\ParserInputLimits;

$result = Diagram::tryFromMermaid($source, new ParserInputLimits(maxSourceBytes: 250_000, maxLineBytes: 8_192));
```

`Parser\MermaidParser` takes the same limits, in its constructor or per call:

```php
use Atelier\Diagram\Parser\MermaidParser;
use Atelier\Diagram\Parser\Support\ParserInputLimits;

$parser = new MermaidParser(limits: new ParserInputLimits(maxSourceBytes: 250_000));

$model = $parser->parse($source);                                                     // the model, not a Diagram
$model = $parser->parse($source, new ParserInputLimits(maxSourceBytes: 1_000_000));   // per call, wins
```

Layout time grows with the diagram, and depends on its shape. On a laptop, with Xdebug off, a 1,000-link flowchart (17 KB of source) parses in 0.02s and draws in 0.1 to 0.25s; a 5,000-link one (95 KB) parses in under 0.1s and draws in 1 to 3s, a chain fastest, a tree or a random graph slower. Set limits that fit your pages, keep PHP's time and memory limits, and cache the SVG: the same text and theme always give the same SVG, byte for byte.

## What the SVG holds

The SVG is drawn from the model, not copied from the text:

- Every label is written as escaped text: `<script>` in a label is drawn as the characters `<script>`.
- There is no `<script>`, no `<foreignObject>`, no `<style>` element, no link and no reference to an outside file. `click`, `link` and `callback` statements are never drawn.
- Style statements accept six properties, and their values must match a strict pattern: colours are `#` and hex digits, or a word. Nothing else reaches an attribute.
- A theme named in the source can only select a preset. `themeVariables`, `fontFamily` and the other settings are ignored.

The SVG names a font family and relies on the viewer to draw it; it loads nothing.

The theme you pass is not checked the same way: its colours and font family are written as given. Do not build a `Theme` from user input without checking it.

## Showing errors

A diagnostic holds the message, the line, and an excerpt of the line, all taken from the user's text. Escape them before you put them in HTML:

```php
use Atelier\Diagram\Diagram;
use Atelier\Diagram\Parser\Support\ParserDiagnosticFormatter;

$result = Diagram::tryFromMermaid($source, strict: false);

if ($result->isFailure()) {
    echo '<pre class="diagram-error">', htmlspecialchars(ParserDiagnosticFormatter::format($result->getDiagnostic())), '</pre>';
}
```

`ParserDiagnosticFormatter::format()` prints the message, the code, the line number and the line with a caret under the error:

```text
Unsupported flowchart syntax: a link takes two dashes, as in "A --> B" [parser.unsupported_syntax] at line 2
2 | A -> B
  | ^^^^^^
```

Warnings have the same form. Show them to the author, or log them; they never stop the drawing.
