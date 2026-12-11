<?php

declare(strict_types=1);

namespace Atelier\Diagram\Tests\Model;

use Atelier\Diagram\Exception\InvalidDiagramException;
use Atelier\Diagram\Git\GitGraphBuilder;
use Atelier\Diagram\Model\Direction;
use Atelier\Diagram\State\StateDiagramBuilder;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(Direction::class)]
#[CoversClass(GitGraphBuilder::class)]
#[CoversClass(StateDiagramBuilder::class)]
final class DirectionTest extends TestCase
{
    public function testEveryDirectionRoundTripsThroughItsMermaidKeyword(): void
    {
        foreach (Direction::cases() as $direction) {
            $this->assertSame($direction, Direction::fromKeyword($direction->keyword()));
        }
        $this->assertSame(Direction::TopToBottom, Direction::fromKeyword('TD'));
        $this->assertNull(Direction::fromKeyword('XX'));
    }

    public function testAReversedDirectionKeepsTheAxisOfItsCounterpart(): void
    {
        $this->assertTrue(Direction::RightToLeft->isHorizontal());
        $this->assertTrue(Direction::RightToLeft->isReversed());
        $this->assertFalse(Direction::TopToBottom->isHorizontal());
        $this->assertFalse(Direction::LeftToRight->isReversed());
        $this->assertTrue(Direction::BottomToTop->isReversed());
    }

    #[DataProvider('diagramsWithoutReversedDirections')]
    public function testADiagramThatCannotFlowBackwardsRefusesAReversedDirection(\Closure $direction): void
    {
        $this->expectException(InvalidDiagramException::class);

        $direction(Direction::BottomToTop);
    }

    /**
     * @return iterable<string, array{\Closure(Direction): mixed}>
     */
    public static function diagramsWithoutReversedDirections(): iterable
    {
        yield 'git graph' => [static fn (Direction $direction): GitGraphBuilder => (new GitGraphBuilder())->direction($direction)];
        yield 'state diagram' => [static fn (Direction $direction): StateDiagramBuilder => (new StateDiagramBuilder())->direction($direction)];
    }
}
