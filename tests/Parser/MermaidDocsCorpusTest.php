<?php

declare(strict_types=1);

namespace Atelier\Diagram\Tests\Parser;

use Atelier\Diagram\Diagram;
use Atelier\Diagram\Exception\ParseException;
use Atelier\Diagram\Parser\MermaidParser;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Every example of Mermaid's syntax pages either reads (strictly, or once
 * the presentation statements are dropped), draws and writes back stably,
 * or fails on the line and with the message pinned in expected.php.
 */
#[CoversClass(MermaidParser::class)]
#[CoversClass(Diagram::class)]
final class MermaidDocsCorpusTest extends TestCase
{
    private const string DIR = __DIR__.'/Fixtures/mermaid/docs';

    /**
     * @param 'strict'|'lenient'|array{line: int, code: string, message: string} $expected
     */
    #[DataProvider('examples')]
    public function testMermaidDocsExample(string $source, string|array $expected): void
    {
        if (\is_array($expected)) {
            foreach ([true, false] as $strict) {
                try {
                    Diagram::fromMermaid($source, strict: $strict);
                    $this->fail('The example should be rejected.');
                } catch (ParseException $exception) {
                    $diagnostic = $exception->getDiagnostic();
                    $this->assertSame(
                        [$expected['line'], $expected['code'], $expected['message']],
                        [$exception->getLineNumber(), $diagnostic->code, $diagnostic->message],
                    );
                }
            }

            return;
        }

        $result = Diagram::tryFromMermaid($source);
        $this->assertSame('strict' === $expected, $result->isSuccess(), (string) $result->getException()?->getMessage());

        $diagram = Diagram::fromMermaid($source, strict: 'strict' === $expected);
        $this->assertStringContainsString('<svg', $diagram->toSvg());

        $mermaid = $diagram->toMermaid();
        $this->assertSame($mermaid, Diagram::fromMermaid($mermaid)->toMermaid());
    }

    public function testEveryExampleHasAnExpectation(): void
    {
        $files = array_map(
            static fn (string $path): string => basename(\dirname($path)).'/'.basename($path, '.mmd'),
            glob(self::DIR.'/*/*.mmd') ?: [],
        );

        $this->assertSame(array_keys(self::expectations()), $files);
    }

    /**
     * @return iterable<string, array{string, 'strict'|'lenient'|array{line: int, code: string, message: string}}>
     */
    public static function examples(): iterable
    {
        foreach (self::expectations() as $name => $expected) {
            yield $name => [(string) file_get_contents(self::DIR.'/'.$name.'.mmd'), $expected];
        }
    }

    /**
     * @return array<string, 'strict'|'lenient'|array{line: int, code: string, message: string}>
     */
    private static function expectations(): array
    {
        /* @var array<string, 'strict'|'lenient'|array{line: int, code: string, message: string}> */
        return require self::DIR.'/expected.php';
    }
}
