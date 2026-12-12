<?php

declare(strict_types=1);

namespace Atelier\Diagram\Tests\Docs;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Every relative link of the README and docs/ reaches a file, and every
 * anchor a heading of its page, as GitHub writes heading anchors.
 */
#[CoversNothing]
final class DocLinksTest extends TestCase
{
    /**
     * A Markdown link or an HTML href or src, outside code.
     */
    private const string LINK = '~\]\(([^)\s]+)\)|(?:href|src|srcset)="([^"]+)"~';

    /**
     * @return iterable<string, array{string}>
     */
    public static function pages(): iterable
    {
        $root = self::root();
        yield 'README.md' => [$root.'/README.md'];
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root.'/docs', \FilesystemIterator::SKIP_DOTS));
        $pages = [];
        foreach ($files as $file) {
            // The template's links are placeholders.
            if ($file instanceof \SplFileInfo && 'md' === $file->getExtension() && !str_contains($file->getPathname(), '/_template/')) {
                $pages[] = $file->getPathname();
            }
        }
        sort($pages);
        foreach ($pages as $page) {
            yield substr($page, \strlen($root) + 1) => [$page];
        }
    }

    #[DataProvider('pages')]
    public function testRelativeLinksResolve(string $page): void
    {
        $content = self::withoutCode((string) file_get_contents($page));
        preg_match_all(self::LINK, $content, $matches, \PREG_SET_ORDER);

        foreach ($matches as $match) {
            $link = '' !== $match[1] ? $match[1] : ($match[2] ?? '');
            if (1 === preg_match('~^(?:[a-z]+:|//)~i', $link)) {
                continue;
            }
            [$path, $anchor] = array_pad(explode('#', $link, 2), 2, null);
            $target = '' === $path ? $page : \dirname($page).'/'.$path;
            $this->assertFileExists($target, basename($page)." links a missing file: {$link}");
            if (null !== $anchor && str_ends_with($target, '.md')) {
                $this->assertContains($anchor, self::anchors($target), basename($page)." links a missing heading: {$link}");
            }
        }

        $this->addToAssertionCount(1);
    }

    /**
     * The anchors GitHub gives the headings of a page.
     *
     * @return list<string>
     */
    private static function anchors(string $page): array
    {
        preg_match_all('/^#{1,6} (.+)$/m', (string) preg_replace('/^```.*?^```$/ms', '', (string) file_get_contents($page)), $matches);
        $anchors = [];
        $seen = [];
        foreach ($matches[1] as $heading) {
            $slug = strtolower(trim($heading));
            $slug = (string) preg_replace('/[^\p{L}\p{N}\s_-]/u', '', $slug);
            $slug = str_replace(' ', '-', $slug);
            $count = $seen[$slug] ?? 0;
            $seen[$slug] = $count + 1;
            $anchors[] = 0 === $count ? $slug : $slug.'-'.$count;
        }

        return $anchors;
    }

    /**
     * The page without its code blocks and code spans, which hold no links.
     */
    private static function withoutCode(string $content): string
    {
        return (string) preg_replace(['/^```.*?^```$/ms', '/`[^`\n]*`/'], '', $content);
    }

    private static function root(): string
    {
        return \dirname(__DIR__, 2);
    }
}
