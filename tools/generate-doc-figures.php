<?php

declare(strict_types=1);

/*
 * Regenerates docs/images/**.svg from tools/doc-figures.php, deletes the SVG
 * files there that no figure draws any more, and writes docs/gallery.md from
 * tools/doc-gallery.php.
 *
 *     php tools/generate-doc-figures.php
 */

require dirname(__DIR__).'/vendor/autoload.php';

/** @var array<string, Closure(): string> $figures */
$figures = require __DIR__.'/doc-figures.php';

$output = dirname(__DIR__).'/docs/images';
$written = [];
foreach ($figures as $slug => $draw) {
    $target = $output.'/'.$slug.'.svg';
    if (!is_dir(dirname($target)) && !mkdir(dirname($target), 0o755, true)) {
        throw new RuntimeException(sprintf('Could not create %s.', dirname($target)));
    }
    if (false === file_put_contents($target, $draw())) {
        throw new RuntimeException(sprintf('Could not write diagram figure: %s', $target));
    }
    $written[$target] = true;
}

$removed = 0;
$files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($output, FilesystemIterator::SKIP_DOTS));
foreach ($files as $file) {
    if ($file instanceof SplFileInfo && 'svg' === $file->getExtension() && !isset($written[$file->getPathname()])) {
        unlink($file->getPathname());
        ++$removed;
    }
}

$gallery = dirname(__DIR__).'/docs/gallery.md';
if (false === file_put_contents($gallery, require __DIR__.'/doc-gallery.php')) {
    throw new RuntimeException(sprintf('Could not write %s.', $gallery));
}

echo 'Wrote '.count($figures)." figures to {$output}".($removed > 0 ? " (removed {$removed})" : '').", and {$gallery}\n";
