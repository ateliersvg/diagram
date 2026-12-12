<?php

declare(strict_types=1);

namespace Atelier\Diagram\Tests\Docs;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The committed figures are exactly what tools/doc-figures.php draws from
 * docs/examples, and docs/gallery.md what tools/doc-gallery.php writes: run
 * `php tools/generate-doc-figures.php` after changing an example, a figure,
 * or the rendering.
 */
#[CoversNothing]
final class DocFiguresTest extends TestCase
{
    /**
     * @return iterable<string, array{string}>
     */
    public static function figures(): iterable
    {
        foreach (array_keys(self::draw()) as $slug) {
            yield $slug => [$slug];
        }
    }

    #[DataProvider('figures')]
    public function testFigureIsUpToDate(string $slug): void
    {
        $file = self::images().'/'.$slug.'.svg';
        $this->assertFileExists($file, "docs/images/{$slug}.svg is missing: run php tools/generate-doc-figures.php");
        $this->assertSame((self::draw()[$slug])(), file_get_contents($file), "docs/images/{$slug}.svg is stale: run php tools/generate-doc-figures.php");
    }

    public function testNoFigureIsLeftOver(): void
    {
        $figures = self::draw();
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(self::images(), \FilesystemIterator::SKIP_DOTS));
        foreach ($iterator as $file) {
            if ($file instanceof \SplFileInfo && 'svg' === $file->getExtension()) {
                $slug = substr($file->getPathname(), \strlen(self::images()) + 1, -4);
                $this->assertArrayHasKey($slug, $figures, "docs/images/{$slug}.svg is drawn by no figure");
            }
        }
    }

    public function testGalleryIsUpToDate(): void
    {
        $this->assertSame(require \dirname(__DIR__, 2).'/tools/doc-gallery.php', file_get_contents(\dirname(__DIR__, 2).'/docs/gallery.md'), 'docs/gallery.md is stale: run php tools/generate-doc-figures.php');
    }

    /**
     * @return array<string, \Closure(): string>
     */
    private static function draw(): array
    {
        static $figures = null;

        /** @var array<string, \Closure(): string> $figures */
        $figures ??= require \dirname(__DIR__, 2).'/tools/doc-figures.php';

        return $figures;
    }

    private static function images(): string
    {
        return \dirname(__DIR__, 2).'/docs/images';
    }
}
