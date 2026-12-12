<?php

declare(strict_types=1);

namespace Atelier\Diagram\Tests\Docs;

use Atelier\Diagram\Diagram;
use Atelier\Diagram\Exception\ParseException;
use Atelier\Diagram\Parser\FlowchartParser;
use Atelier\Diagram\Parser\StateDiagramParser;
use Atelier\Diagram\Parser\Support\ParserDiagnostic;
use Atelier\Diagram\Parser\Support\ParserDiagnosticCode;
use Atelier\Diagram\Parser\Support\ParserDiagnosticFormatter;
use Atelier\Diagram\Parser\Support\ParserInputLimits;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * docs/reference/diagnostic-codes.md names every ParserDiagnosticCode, and
 * each example there prints exactly the message the page shows.
 */
#[CoversNothing]
final class DiagnosticCodesTest extends TestCase
{
    /**
     * A code's section: its heading, the source, and what format() prints.
     */
    private const string SECTION = '/^### `(parser\.[a-z_]+)`\n.*?^```text\n(.*?)^```\n\n```text\n(.*?)\n^```$/ms';

    public function testEveryCodeIsOnThePage(): void
    {
        $page = self::page();
        foreach (ParserDiagnosticCode::values() as $code) {
            $this->assertStringContainsString("`{$code}`", $page, "docs/reference/diagnostic-codes.md does not name {$code}");
        }
    }

    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function examples(): iterable
    {
        preg_match_all(self::SECTION, self::page(), $matches, \PREG_SET_ORDER);
        foreach ($matches as $match) {
            yield $match[1] => [$match[1], $match[2], $match[3]];
        }
    }

    #[DataProvider('examples')]
    public function testExamplePrintsItsMessage(string $code, string $source, string $printed): void
    {
        $diagnostic = self::diagnose($code, $source);

        $this->assertSame($code, $diagnostic->code);
        $this->assertSame($printed, ParserDiagnosticFormatter::format($diagnostic));
    }

    /**
     * Runs an example the way the page says it is run.
     */
    private static function diagnose(string $code, string $source): ParserDiagnostic
    {
        try {
            $diagnostic = match ($code) {
                'parser.ignored_statement' => Diagram::tryFromMermaid($source, strict: false)->getWarnings()[0] ?? null,
                'parser.line_too_long' => Diagram::tryFromMermaid($source, new ParserInputLimits(maxLineBytes: 12))->getDiagnostic(),
                'parser.source_too_large' => Diagram::tryFromMermaid($source, new ParserInputLimits(maxSourceBytes: 10))->getDiagnostic(),
                'parser.expected_header' => (new FlowchartParser())->parse($source),
                'parser.missing_header' => (new StateDiagramParser())->parse($source),
                default => Diagram::tryFromMermaid($source)->getDiagnostic(),
            };
        } catch (ParseException $exception) {
            $diagnostic = $exception->getDiagnostic();
        }
        self::assertInstanceOf(ParserDiagnostic::class, $diagnostic, "the example of {$code} raises nothing");

        return $diagnostic;
    }

    private static function page(): string
    {
        return (string) file_get_contents(\dirname(__DIR__, 2).'/docs/reference/diagnostic-codes.md');
    }
}
