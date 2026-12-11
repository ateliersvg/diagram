<?php

declare(strict_types=1);

namespace Atelier\Diagram\Tests\Parser\Support;

use Atelier\Diagram\Exception\InvalidArgumentException;
use Atelier\Diagram\Parser\Line;
use Atelier\Diagram\Parser\Support\SourceSpan;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

require_once __DIR__.'/native_function_overrides.php';

#[CoversClass(SourceSpan::class)]
final class SourceSpanTest extends TestCase
{
    protected function tearDown(): void
    {
        NativeFunctions::reset();
    }

    public function testExposesPositiveSpanBounds(): void
    {
        $span = new SourceSpan(2, 1, 3, 5);

        $this->assertSame(2, $span->startLine);
        $this->assertSame(1, $span->startColumn);
        $this->assertSame(3, $span->endLine);
        $this->assertSame(5, $span->endColumn);
    }

    public function testRejectsNonPositiveLines(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Source span lines must be positive.');

        new SourceSpan(0, 1, 1, 1);
    }

    public function testRejectsNonPositiveColumns(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Source span columns must be positive.');

        new SourceSpan(1, 0, 1, 1);
    }

    public function testLineEndColumnCountsCharactersWithMbstring(): void
    {
        // mb_strlen('café') is 4 characters, so the end column is 5.
        $this->assertSame(5, SourceSpan::fromLine(new Line(3, 'café'))->endColumn);
    }

    public function testLineEndColumnFallsBackToByteLengthWithoutMbstring(): void
    {
        NativeFunctions::hide('mb_strlen');

        // strlen('café') is 5 bytes (é is two bytes), so the end column is 6.
        $this->assertSame(6, SourceSpan::fromLine(new Line(3, 'café'))->endColumn);
    }
}
