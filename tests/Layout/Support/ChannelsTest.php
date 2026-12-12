<?php

declare(strict_types=1);

namespace Atelier\Diagram\Tests\Layout\Support;

use Atelier\Diagram\Layout\Support\Channels;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Channels::class)]
final class ChannelsTest extends TestCase
{
    public function testKeepsTheChannelsBetweenAndTheTwoNearestBeyondEachEnd(): void
    {
        $channels = [90.0, 10.0, 50.0, 20.0, 30.0, 70.0, 80.0, 0.0, 60.0, 40.0];

        $this->assertSame([20.0, 30.0, 40.0, 50.0, 60.0, 70.0], Channels::between($channels, 55.0, 35.0));
        $this->assertSame([80.0, 90.0], Channels::between($channels, 100.0, 120.0));
    }

    public function testTriesAFixedNumberOfChannelsForAShortLinkHoweverManyThereAre(): void
    {
        $channels = array_map(static fn (int $n): float => 10.0 * $n, range(0, 999));

        $this->assertSame([4990.0, 5000.0, 5010.0, 5020.0], Channels::between($channels, 5001.0, 5009.0));
    }
}
