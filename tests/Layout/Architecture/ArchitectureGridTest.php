<?php

declare(strict_types=1);

namespace Atelier\Diagram\Tests\Layout\Architecture;

use Atelier\Diagram\Layout\Architecture\ArchitectureGrid;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ArchitectureGrid::class)]
final class ArchitectureGridTest extends TestCase
{
    public function testAServiceTakesTheCellAskedForOrTheNearestFreeOne(): void
    {
        $grid = new ArchitectureGrid(['a' => null, 'b' => null, 'c' => null]);
        $this->assertSame([0, 0], $grid->middle());
        $this->assertSame([], $grid->cells());

        $grid->take('a', 3, 3);
        $grid->take('b', 3, 3);
        $grid->take('c', 3, 3);

        // The cells beside come before the corners, the one above first.
        $this->assertSame(3, $grid->count());
        $this->assertTrue($grid->has('b'));
        $this->assertSame([3, 3], $grid->cell('a'));
        $this->assertSame([3, 2], $grid->cell('b'));
        $this->assertSame([2, 3], $grid->cell('c'));
        $this->assertSame([2, 2], $grid->middle());
        $this->assertSame(['a' => [1, 1], 'b' => [1, 0], 'c' => [0, 1]], $grid->cells());
    }

    public function testAFrameHoldsNoOtherService(): void
    {
        $grid = new ArchitectureGrid(['a' => 'g', 'b' => 'g', 'x' => null, 'y' => 'h']);
        $grid->take('a', 0, 0);
        $grid->take('x', 1, 0);
        // b asks for the cell beyond x: there the frame of g would take x in, so b goes by a.
        $grid->take('b', 2, 0);
        $grid->take('y', 0, 1);

        $this->assertSame([0, -1], $grid->cell('b'));
        $this->assertSame(['a' => [0, 1], 'x' => [1, 1], 'b' => [0, 0], 'y' => [0, 2]], $grid->cells());
    }

    public function testAGroupNeverWidensItsFrameOverAnother(): void
    {
        $grid = new ArchitectureGrid(['a' => 'g', 'b' => 'g', 'c' => 'h']);
        $grid->take('a', 0, 0);
        $grid->take('c', 0, 1);
        // Below c the frame of g would cover h's: b stays beside a.
        $grid->take('b', 0, 2);

        $this->assertSame([[0, 0], [0, 1]], [$grid->cell('a'), $grid->cell('c')]);
        $this->assertSame(0, $grid->cell('b')[1]);
    }

    public function testAServiceTakesNoFreeCellInsideAnotherGroupsFrame(): void
    {
        $grid = new ArchitectureGrid(['a' => 'g', 'b' => 'g', 'x' => null]);
        $grid->take('a', 0, 0);
        $grid->take('b', 1, 1);
        // The frame of g runs from 0, 0 to 1, 1: its free cell 1, 0 is not for x.
        $grid->take('x', 1, 0);

        $this->assertSame([1, -1], $grid->cell('x'));
    }

    public function testAHemmedInGroupOpensAColumnRightOfItsFrame(): void
    {
        $groups = ['a' => 'g', 'b' => 'g'];
        foreach (range(1, 24) as $n) {
            $groups['x'.$n] = null;
        }
        $grid = new ArchitectureGrid($groups);
        $grid->take('a', 0, 0);
        // Loose services all round a, two cells deep.
        foreach (range(1, 24) as $n) {
            $grid->take('x'.$n, 0, 0);
        }
        $this->assertSame([[0, -1], [1, 0]], [$grid->cell('x1'), $grid->cell('x3')]);
        $grid->take('b', 0, 0);

        $this->assertSame([1, 0], $grid->cell('b'));
        $this->assertSame([[0, -1], [2, 0]], [$grid->cell('x1'), $grid->cell('x3')]);
        $this->assertCount(26, array_unique(array_map(static fn (array $cell): string => implode(',', $cell), $grid->cells())));
    }
}
