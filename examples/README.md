# Examples

Runnable scripts. Run them from the repository root after `composer install`; they write to
`examples/output/`, which git ignores.

| Script | What it does |
|---|---|
| `php examples/type-examples.php` | Draws the example of every diagram type page, from `docs/examples`, in the default and dark themes. |
| `php examples/mermaid-tour.php` | Reads every source in `examples/mermaid` in lenient mode, draws it, writes back its canonical Mermaid, and prints what lenient mode dropped. |
| `php examples/check-sources.php [folder]` | Checks a folder of `.mmd` files, as [Coming from Mermaid](../docs/coming-from-mermaid.md#check-your-sources) describes: failures and warnings, each with its line. |
| `php examples/theme-gallery.php` | Draws a few diagrams in every theme preset, side by side, in `examples/output/theme-gallery/index.html`. |

Each diagram type page quotes its example from `docs/examples`: `<type>.mmd` is the Mermaid
source, `<type>.php` the same diagram built in PHP. Those files are the place to start for one
type; the figures of the documentation are drawn from them.
