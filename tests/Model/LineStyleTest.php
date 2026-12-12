<?php

declare(strict_types=1);

namespace Atelier\Diagram\Tests\Model;

use Atelier\Diagram\Model\LineStyle;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(LineStyle::class)]
final class LineStyleTest extends TestCase
{
    public function testTheDashesScaleWithTheStroke(): void
    {
        $this->assertNull(LineStyle::Solid->dashes());
        $this->assertSame([6.0, 4.0], LineStyle::Dashed->dashes());
        $this->assertSame([3.0, 4.5], LineStyle::Dotted->dashes(1.5));
    }
}
