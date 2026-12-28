---
order: 10
title: Getting started
description: Install the package, build a first diagram in PHP or read it from Mermaid, render it to SVG, handle errors, and find where to go next.
---
# Getting started

`atelier/diagram` draws diagrams as SVG, in PHP, without a browser. You describe a diagram with a PHP builder or in Mermaid text, then render it.

## Install

```bash
composer require atelier/diagram
```

PHP 8.3 or later.

## A first diagram

<!-- example: examples/getting-started.php -->
```php
use Atelier\Diagram\Diagram;
use Atelier\Diagram\Model\Direction;

$diagram = Diagram::flowchart()
    ->direction(Direction::LeftToRight)
    ->edge('Cart', 'Payment', 'checkout')
    ->edge('Payment', 'Receipt')
    ->diagram();
```

`Diagram::flowchart()` returns a builder. Each call adds to the diagram; `edge()` declares the nodes it names, and the flow runs left to right instead of top down. `diagram()` checks the whole and returns a `Diagram`, ready to render:

```php
$diagram->save('checkout.svg');
```

<picture>
  <source media="(prefers-color-scheme: dark)" srcset="images/getting-started-dark.svg">
  <img src="images/getting-started.svg" alt="Flowchart, left to right: Cart leads to Payment on checkout, and Payment to Receipt.">
</picture>

## The same from Mermaid

<!-- example: examples/getting-started.mmd -->
```mermaid
flowchart LR
    Cart -->|checkout| Payment
    Payment --> Receipt
```

```php
use Atelier\Diagram\Diagram;

$diagram = Diagram::fromMermaid(<<<'MERMAID'
    flowchart LR
        Cart -->|checkout| Payment
        Payment --> Receipt
    MERMAID);
```

The first line names the type. Both diagrams are the same: `$diagram->toMermaid()` writes either one back as the same canonical Mermaid.

## Render

```php
use Atelier\Diagram\Theme\Theme;

$svg = $diagram->toSvg();                        // a string
$dark = $diagram->toSvg(Theme::dark());          // another theme
$mermaid = $diagram->toMermaid();                // canonical Mermaid
```

Use the extension to choose the [file format](reference/renderers.md#save-to-a-file).
Each call returns the same diagram.

```php
$diagram
    ->save('checkout.svg', Theme::dark())
    ->save('checkout.mmd')
    ->save('checkout.md');
```

## When the source is wrong

`fromMermaid()` throws a `ParseException` with the line and a message that says what to write instead when it can:

```php
use Atelier\Diagram\Diagram;
use Atelier\Diagram\Exception\ParseException;

try {
    Diagram::fromMermaid("flowchart LR\n    Cart -> Payment\n");
} catch (ParseException $e) {
    echo $e->getMessage();
    // Unsupported flowchart syntax: a link takes two dashes, as in "A --> B" at line 2: "Cart -> Payment"
}
```

`Diagram::tryFromMermaid()` returns a result instead of throwing, and `strict: false` drops the statements that only change the look, such as `click`.

## Next steps

- [Diagram types](diagrams/overview.md): choose one of the seventeen; each page has an example, the Mermaid syntax and the builder API.
- [Coming from Mermaid](coming-from-mermaid.md): check sources written for Mermaid.
- [Theming](guides/theming.md) and [Styling](guides/styling.md): colours, fonts, and single elements.
- [Embedding](guides/embedding.md): put the SVG in a page.
- [Untrusted input](guides/untrusted-input.md): draw Mermaid that users write.
- [Troubleshooting](guides/troubleshooting.md): parse errors and drawings that look wrong.
- [Gallery](gallery.md): every type in the five presets.
- [API](reference/api.md): every public class.
- [Examples](../examples/README.md): runnable scripts, such as one that draws every type's example.
