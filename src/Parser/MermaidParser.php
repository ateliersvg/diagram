<?php

declare(strict_types=1);

namespace Atelier\Diagram\Parser;

use Atelier\Diagram\Exception\ParseException;
use Atelier\Diagram\Model\DiagramModel;
use Atelier\Diagram\Parser\Support\HeaderMatch;
use Atelier\Diagram\Parser\Support\HeaderParser;
use Atelier\Diagram\Parser\Support\ParserDiagnostic;
use Atelier\Diagram\Parser\Support\ParseResult;
use Atelier\Diagram\Parser\Support\ParserInputLimits;
use Atelier\Diagram\Parser\Support\Preamble;

/**
 * Dispatches Mermaid source to the grammar parser matching its header.
 *
 * The preamble (frontmatter, accessibility statements, comments, statement
 * terminators) is read first; the first significant line that remains
 * decides which registry entry parses the source.
 * Anything unknown (or empty input) throws a ParseException at line 1.
 * Diagram types without a Mermaid grammar (Venn) cannot be parsed.
 */
final class MermaidParser
{
    private readonly MermaidGrammarRegistry $registry;

    public function __construct(
        ?MermaidGrammarRegistry $registry = null,
        private readonly ?ParserInputLimits $limits = null,
    ) {
        $this->registry = $registry ?? MermaidGrammarRegistry::default();
    }

    /**
     * @param bool $strict false drops the presentation statements listed in docs/reference/mermaid.md and keeps parsing
     */
    public function parse(string $source, ?ParserInputLimits $limits = null, bool $strict = true): DiagramModel
    {
        $limits ??= $this->limits;

        return $this->read(Preamble::read($source, $limits, $strict), $limits, $strict)[0];
    }

    /**
     * Non-throwing form; a lenient parse reports what it left out as warnings.
     */
    public function tryParse(string $source, ?ParserInputLimits $limits = null, bool $strict = true): ParseResult
    {
        $limits ??= $this->limits;

        try {
            [$model, $preamble] = $this->read(Preamble::read($source, $limits, $strict), $limits, $strict);

            return ParseResult::success($model, $preamble->warnings);
        } catch (ParseException $exception) {
            return ParseResult::failure($exception);
        }
    }

    /**
     * A lenient parse drops each style statement the grammar rejects, then
     * reads the rest again. A strict parse that rejects a statement a
     * lenient one would drop says so.
     *
     * @return array{DiagramModel, Preamble}
     */
    private function read(Preamble $preamble, ?ParserInputLimits $limits, bool $strict): array
    {
        while (true) {
            $match = $this->registry->detect($preamble->source, $limits);
            $header = new HeaderMatch($match->header->line, $match->header->nextOffset, $preamble->title, $preamble->diagramSettings);

            try {
                return [$match->grammar->parseWithHeader($preamble->source, $header, $limits), $preamble];
            } catch (ParseException $exception) {
                $preamble = $preamble->withoutStyleAt($exception->getLineNumber())
                    ?? throw $strict && Preamble::isPresentation(rtrim(HeaderParser::keyword($match->header->line->content), ';'), $exception->getSourceLine()) ? self::lenientHint($exception) : $exception;
            }
        }
    }

    private static function lenientHint(ParseException $exception): ParseException
    {
        $diagnostic = $exception->getDiagnostic();
        $message = $diagnostic->message.'; it only changes the look: parse with strict: false to drop it';

        return new ParseException(
            $message,
            $exception->getLineNumber(),
            $exception->getSourceLine(),
            $exception,
            new ParserDiagnostic($message, $diagnostic->span, $diagnostic->severity, $diagnostic->code, $diagnostic->source),
        );
    }
}
