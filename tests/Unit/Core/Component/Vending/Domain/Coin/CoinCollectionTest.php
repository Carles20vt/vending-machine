<?php

declare(strict_types=1);

namespace App\Tests\Unit\Core\Component\Vending\Domain\Coin;

use App\Core\Component\Vending\Domain\Coin\Coin;
use App\Core\Component\Vending\Domain\Coin\CoinCollection;
use App\Core\Component\Vending\Domain\Exception\CannotCreateCoinCollection;
use App\Core\Component\Vending\Domain\Exception\CannotRemoveCoins;
use App\Core\Component\Vending\Domain\Money\Money;
use PHPUnit\Framework\TestCase;

final class CoinCollectionTest extends TestCase
{
    public function test_an_empty_collection_has_no_coins_and_no_value(): void
    {
        $noCoins = CoinCollection::empty();

        self::assertTrue($noCoins->isEmpty());
        self::assertSame(0, $noCoins->count());
        self::assertTrue($noCoins->total()->isZero());
    }

    public function test_it_counts_coins_and_adds_up_their_value(): void
    {
        $coins = $this->coins(100, 25, 25, 10);

        self::assertSame(4, $coins->count());
        self::assertSame(2, $coins->countOf(Coin::ofMinorUnits(25)));
        self::assertSame(0, $coins->countOf(Coin::ofMinorUnits(5)));
        self::assertTrue($coins->total()->equals(Money::ofMinorUnits(160)));
    }

    public function test_adding_coins_returns_a_new_collection(): void
    {
        $original = $this->coins(10);

        $withMore = $original->with(Coin::ofMinorUnits(25))->withAll($this->coins(5, 5));

        self::assertSame(1, $original->count());
        self::assertTrue($withMore->equals($this->coins(25, 10, 5, 5)));
    }

    public function test_it_removes_coins_it_contains(): void
    {
        $remaining = $this->coins(25, 10, 10, 5)->without($this->coins(10, 5));

        self::assertTrue($remaining->equals($this->coins(25, 10)));
    }

    public function test_it_tells_whether_it_contains_other_coins(): void
    {
        $coins = $this->coins(25, 10, 10);

        self::assertTrue($coins->contains($this->coins(10, 10)));
        self::assertFalse($coins->contains($this->coins(10, 10, 10)));
        self::assertFalse($coins->contains($this->coins(5)));
    }

    public function test_removing_coins_it_does_not_contain_is_refused(): void
    {
        $this->expectExceptionObject(CannotRemoveCoins::becauseTheyAreNotInTheCollection($this->coins(10, 10)));

        $this->coins(10)->without($this->coins(10, 10));
    }

    public function test_it_lists_the_coins_from_the_most_valuable(): void
    {
        self::assertEquals(
            [Coin::ofMinorUnits(25), Coin::ofMinorUnits(10), Coin::ofMinorUnits(10), Coin::ofMinorUnits(5)],
            $this->coins(10, 5, 25, 10)->inDescendingValue(),
        );
    }

    public function test_it_keeps_only_the_coins_that_satisfy_a_condition(): void
    {
        $smallCoins = $this->coins(100, 25, 10)->filter(
            static fn(Coin $coin): bool => $coin->minorUnits() < 100,
        );

        self::assertTrue($smallCoins->equals($this->coins(25, 10)));
    }

    private function coins(int ...$minorUnits): CoinCollection
    {
        return CoinCollection::of(...array_map(Coin::ofMinorUnits(...), $minorUnits));
    }

    public function test_a_negative_count_of_a_coin_is_refused(): void
    {
        $this->expectExceptionObject(CannotCreateCoinCollection::becauseCountIsNegative(Coin::ofMinorUnits(10), -1));

        CoinCollection::ofCount(Coin::ofMinorUnits(10), -1);
    }

    public function test_a_zero_count_of_a_coin_is_an_empty_collection(): void
    {
        self::assertTrue(CoinCollection::ofCount(Coin::ofMinorUnits(10), 0)->isEmpty());
    }
}
