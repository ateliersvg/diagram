<?php

declare(strict_types=1);

namespace Atelier\Diagram\Parser\Support;

use Atelier\Diagram\Exception\ParseException;

/**
 * Non-throwing parse outcome for CLI/editor integrations.
 */
final readonly class ParseResult
{
    /**
     * @param list<ParserDiagnostic> $warnings
     */
    private function __construct(
        private ?object $model,
        private ?ParserDiagnostic $diagnostic,
        private ?ParseException $exception,
        private array $warnings = [],
    ) {
    }

    /**
     * @param list<ParserDiagnostic> $warnings statements a lenient parse left out
     */
    public static function success(object $model, array $warnings = []): self
    {
        return new self($model, null, null, $warnings);
    }

    public static function failure(ParseException $exception): self
    {
        return new self(null, $exception->getDiagnostic(), $exception);
    }

    public function isSuccess(): bool
    {
        return null !== $this->model;
    }

    public function isFailure(): bool
    {
        return null !== $this->diagnostic;
    }

    public function getModel(): ?object
    {
        return $this->model;
    }

    public function getDiagnostic(): ?ParserDiagnostic
    {
        return $this->diagnostic;
    }

    /**
     * @return list<ParserDiagnostic>
     */
    public function getWarnings(): array
    {
        return $this->warnings;
    }

    public function getException(): ?ParseException
    {
        return $this->exception;
    }
}
