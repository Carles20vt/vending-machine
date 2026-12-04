<?php

declare(strict_types=1);

namespace App\Tests\Unit\Core\Component\Vending\Domain\Cash;

use App\Core\Component\Vending\Domain\Cash\CoinTube;
use App\Core\Component\Vending\Domain\Cash\CoinTubes;
use App\Core\Component\Vending\Domain\Coin\Coin;
use App\Core\Component\Vending\Domain\Coin\CoinCollection;
use App\Core\Component\Vending\Domain\Exception\CannotDefineCoinTubes;
use App\Core\Component\Vending\Domain\Exception\CannotRemoveCoins;
use App\Core\Component\Vending\Domain\Exception\CannotReplaceCoinTube;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

final class CoinTubesTest extends TestCase
{
    public function test_the_available_coins_are_the_content_of_every_tube(): void
    {
        $tubes = CoinTubes::of($this->tube(25, 2), $this->tube(10, 1));

        self::assertTrue($tubes->availableCoins()->equals($this->coins(25, 25, 10)));
    }

    public function test_withdrawing_takes_the_coins_out_of_their_tubes(): void
    {
        $tubes = CoinTubes::of($this->tube(25, 2), $this->tube(10, 3))->withdraw($this->coins(25, 10, 10));

        self::assertSame(1, $tubes->findTubeFor(Coin::ofMinorUnits(25))?->count());
        self::assertSame(1, $tubes->findTubeFor(Coin::ofMinorUnits(10))?->count());
    }

    public function test_withdrawing_coins_the_tubes_do_not_hold_is_refused(): void
    {
        $this->expectExceptionObject(CannotRemoveCoins::becauseTheyAreNotInTheCollection($this->coins(10, 10)));

        CoinTubes::of($this->tube(10, 1))->withdraw($this->coins(10, 10));
    }

    #[Group('BR-18')]
    public function test_depositing_fills_each_tube_and_returns_what_does_not_fit(): void
    {
        $deposit = CoinTubes::of($this->tube(25, 49, capacity: 50), $this->tube(10, 0))
            ->deposit($this->coins(25, 25, 25, 10, 100));

        self::assertSame(50, $deposit->coinTubes()->findTubeFor(Coin::ofMinorUnits(25))?->count());
        self::assertSame(1, $deposit->coinTubes()->findTubeFor(Coin::ofMinorUnits(10))?->count());
        self::assertTrue($deposit->overflow()->equals($this->coins(100, 25, 25)));
    }

    public function test_a_coin_cannot_have_two_tubes(): void
    {
        $this->expectExceptionObject(CannotDefineCoinTubes::becauseCoinHasMoreThanOneTube(Coin::ofMinorUnits(25)));

        CoinTubes::of($this->tube(25, 1), $this->tube(25, 2));
    }

    private function tube(int $minorUnits, int $count, int $capacity = 50): CoinTube
    {
        return CoinTube::holding(Coin::ofMinorUnits($minorUnits), $count, $capacity);
    }

    private function coins(int ...$minorUnits): CoinCollection
    {
        return CoinCollection::of(...array_map(Coin::ofMinorUnits(...), $minorUnits));
    }

    public function test_replacing_a_tube_keeps_the_order_of_the_tubes(): void
    {
        $tubes = CoinTubes::of(
            CoinTube::holding(Coin::ofMinorUnits(25), 1, 50),
            CoinTube::holding(Coin::ofMinorUnits(5), 1, 50),
        )->with(CoinTube::holding(Coin::ofMinorUnits(5), 9, 50));

        self::assertSame(9, $tubes->findTubeFor(Coin::ofMinorUnits(5))?->count());
        self::assertSame(
            [25, 5],
            array_map(static fn(CoinTube $tube): int => $tube->coin()->minorUnits(), array_values($tubes->tubes())),
        );
    }

    public function test_a_tube_cannot_be_replaced_when_the_coin_has_none(): void
    {
        $this->expectExceptionObject(CannotReplaceCoinTube::becauseCoinHasNoTube(Coin::ofMinorUnits(10)));

        CoinTubes::of(CoinTube::holding(Coin::ofMinorUnits(25), 1, 50))
            ->with(CoinTube::holding(Coin::ofMinorUnits(10), 1, 50));
    }
}
