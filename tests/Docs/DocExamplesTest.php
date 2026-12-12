<?php

declare(strict_types=1);

namespace Atelier\Diagram\Tests\Docs;

use Atelier\Diagram\Diagram;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Holds the documentation to one source per example.
 *
 * A page quotes an example file with a comment on the line above the fence:
 *
 *     <!-- example: ../examples/flowchart.mmd -->
 *     ```mermaid
 *
 * The block must equal the file. A PHP example file is the quoted block
 * between an opening "<?php" and a closing "return $diagram;", so it runs on
 * its own and returns the Diagram it builds. Each type page quotes its own
 * Mermaid source and its builder, and the two build the same diagram.
 */
#[CoversNothing]
final class DocExamplesTest extends TestCase
{
    private const string MARKER = '~^<!-- example: (\S+) -->\n```(\w+)\n(.*?)^```$~ms';

    private const string PHP_OPEN = "<?php\n\n";

    private const string PHP_CLOSE = "\nreturn \$diagram;\n";

    /**
     * @return iterable<string, array{string}>
     */
    public static function pages(): iterable
    {
        foreach (self::markdownFiles() as $file) {
            if (1 !== preg_match(self::MARKER, (string) file_get_contents($file))) {
                continue;
            }
            yield substr($file, \strlen(self::root()) + 1) => [$file];
        }
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function typePages(): iterable
    {
        foreach (glob(self::root().'/docs/diagrams/*.md') ?: [] as $file) {
            if ('overview.md' !== basename($file)) {
                yield basename($file, '.md') => [basename($file, '.md')];
            }
        }
    }

    #[DataProvider('pages')]
    public function testQuotedExamplesEqualTheirFile(string $page): void
    {
        foreach ($this->quotes($page) as [$target, $language, $block]) {
            $file = \dirname($page).'/'.$target;
            $this->assertFileExists($file, "{$page} quotes a missing example: {$target}");
            $this->assertSame($this->expectedBlock($file, $language), $block, "{$page}: the block quoting {$target} differs from the file");
        }
    }

    #[DataProvider('typePages')]
    public function testTypePageQuotesItsExample(string $type): void
    {
        $page = self::root().'/docs/diagrams/'.$type.'.md';
        $quoted = array_map(static fn (array $quote): string => $quote[0], $this->quotes($page));

        if (is_file(self::root().'/docs/examples/'.$type.'.mmd')) {
            $this->assertContains('../examples/'.$type.'.mmd', $quoted, "docs/diagrams/{$type}.md does not quote its Mermaid example");
        }
        $this->assertContains('../examples/'.$type.'.php', $quoted, "docs/diagrams/{$type}.md does not quote its builder example");
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function examplePairs(): iterable
    {
        yield from self::typePages();
        yield 'getting-started' => ['getting-started'];
    }

    #[DataProvider('examplePairs')]
    public function testMermaidAndBuilderExamplesBuildTheSameDiagram(string $type): void
    {
        $diagram = $this->runExample(self::root().'/docs/examples/'.$type.'.php');
        $mermaid = self::root().'/docs/examples/'.$type.'.mmd';
        if (!is_file($mermaid)) {
            $this->assertNotSame('', $diagram->toSvg());

            return;
        }

        $this->assertSame(Diagram::fromMermaid((string) file_get_contents($mermaid))->toMermaid(), $diagram->toMermaid());
    }

    public function testEveryExampleFileIsQuoted(): void
    {
        $quoted = [];
        foreach (self::markdownFiles() as $page) {
            foreach ($this->quotes($page) as [$target]) {
                $quoted[realpath(\dirname($page).'/'.$target)] = true;
            }
        }

        foreach (glob(self::root().'/docs/examples/*') ?: [] as $file) {
            $this->assertArrayHasKey(realpath($file), $quoted, 'No page quotes docs/examples/'.basename($file));
        }
    }

    public function testEveryPhpExampleRunsOnItsOwn(): void
    {
        foreach (glob(self::root().'/docs/examples/*.php') ?: [] as $file) {
            $this->assertInstanceOf(Diagram::class, $this->runExample($file), basename($file));
        }
    }

    /**
     * @return list<array{string, string, string}> target, language, block
     */
    private function quotes(string $page): array
    {
        $content = (string) file_get_contents($page);
        preg_match_all(self::MARKER, $content, $matches, \PREG_SET_ORDER);

        return array_map(static fn (array $match): array => [$match[1], $match[2], $match[3]], $matches);
    }

    private function expectedBlock(string $file, string $language): string
    {
        $content = (string) file_get_contents($file);
        if ('php' !== $language) {
            return $content;
        }

        $this->assertStringStartsWith(self::PHP_OPEN, $content, basename($file).' must start with "<?php" and a blank line');
        $this->assertStringEndsWith(self::PHP_CLOSE, $content, basename($file).' must end with "return $diagram;"');

        return substr($content, \strlen(self::PHP_OPEN), -\strlen(self::PHP_CLOSE));
    }

    private function runExample(string $file): Diagram
    {
        $diagram = (static fn (string $file): mixed => require $file)($file);
        $this->assertInstanceOf(Diagram::class, $diagram, basename($file).' must return a Diagram');

        return $diagram;
    }

    /**
     * @return list<string>
     */
    private static function markdownFiles(): array
    {
        $files = [self::root().'/README.md'];
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(self::root().'/docs', \FilesystemIterator::SKIP_DOTS));
        foreach ($iterator as $file) {
            if ($file instanceof \SplFileInfo && 'md' === $file->getExtension()) {
                $files[] = $file->getPathname();
            }
        }
        sort($files);

        return $files;
    }

    private static function root(): string
    {
        return \dirname(__DIR__, 2);
    }
}
