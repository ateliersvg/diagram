<?php

declare(strict_types=1);

namespace Atelier\Diagram\Tests\Parser\Support;

use Atelier\Diagram\Parser\Support\IdentifierPattern;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(IdentifierPattern::class)]
final class IdentifierPatternTest extends TestCase
{
    public function testConstructorIsPrivateStaticOnlyHelper(): void
    {
        $class = new \ReflectionClass(IdentifierPattern::class);
        $constructor = $class->getConstructor();

        $this->assertNotNull($constructor);
        $this->assertTrue($constructor->isPrivate());

        // Invoke the guarded constructor body to confirm it is inert.
        $instance = $class->newInstanceWithoutConstructor();
        $constructor->invoke($instance);
        $this->assertInstanceOf(IdentifierPattern::class, $instance);
    }

    public function testStrictAcceptsAsciiIdentifiersOnly(): void
    {
        $strict = '/^'.IdentifierPattern::STRICT.'$/';

        $this->assertSame(1, preg_match($strict, '_order2'));
        $this->assertSame(0, preg_match($strict, '2order'));
        $this->assertSame(0, preg_match($strict, 'order-id'));
    }

    public function testTokenAcceptsAnyRunWithoutWhitespace(): void
    {
        $token = '/^'.IdentifierPattern::TOKEN.'$/';

        $this->assertSame(1, preg_match($token, 'varchar(255)'));
        $this->assertSame(0, preg_match($token, 'var char'));
    }
}
