<?php

declare(strict_types=1);

namespace App\Tests\Unit\Core\Component\Vending\Domain\Coin;

use App\Core\Component\Vending\Domain\Coin\Coin;
use App\Core\Component\Vending\Domain\Coin\CoinSet;
use App\Core\Component\Vending\Domain\Coin\Denomination;
use App\Core\Component\Vending\Domain\Exception\CannotDefineCoinSet;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

final class CoinSetTest extends TestCase
{
    #[Group('BR-02')]
    public function test_it_accepts_only_its_denominations(): void
    {
        $coinSet = $this->challengeCoinSet();

        self::assertTrue($coinSet->accepts(Coin::ofMinorUnits(25)));
        self::assertTrue($coinSet->accepts(Coin::ofMinorUnits(100)));
        self::assertFalse($coinSet->accepts(Coin::ofMinorUnits(1)));
        self::assertFalse($coinSet->accepts(Coin::ofMinorUnits(200)));
    }

    #[Group('BR-04')]
    public function test_each_denomination_states_whether_it_can_be_dispensed_as_change(): void
    {
        $coinSet = $this->challengeCoinSet();

        self::assertTrue($coinSet->isDispensableAsChange(Coin::ofMinorUnits(5)));
        self::assertFalse($coinSet->isDispensableAsChange(Coin::ofMinorUnits(100)));
        self::assertFalse($coinSet->isDispensableAsChange(Coin::ofMinorUnits(20)));
    }

    public function test_it_lists_the_dispensable_coins_from_the_most_valuable(): void
    {
        self::assertEquals(
            [Coin::ofMinorUnits(25), Coin::ofMinorUnits(10), Coin::ofMinorUnits(5)],
            $this->challengeCoinSet()->dispensableCoins(),
        );
    }

    #[Group('BR-03')]
    public function test_another_coin_set_is_only_another_configuration(): void
    {
        $euroCoinSet = CoinSet::of(
            ...array_map(
                static fn(int $minorUnits): Denomination => Denomination::dispensable(Coin::ofMinorUnits($minorUnits)),
                [5, 10, 20, 50, 100, 200],
            ),
        );

        self::assertTrue($euroCoinSet->accepts(Coin::ofMinorUnits(20)));
        self::assertFalse($euroCoinSet->accepts(Coin::ofMinorUnits(25)));
        self::assertTrue($euroCoinSet->isDispensableAsChange(Coin::ofMinorUnits(200)));
    }

    public function test_it_lists_its_denominations_from_the_most_valuable(): void
    {
        $quarter = Denomination::dispensable(Coin::ofMinorUnits(25));
        $unit = Denomination::notDispensable(Coin::ofMinorUnits(100));

        self::assertEquals([$unit, $quarter], CoinSet::of($quarter, $unit)->denominations());
    }

    public function test_it_cannot_be_empty(): void
    {
        $this->expectExceptionObject(CannotDefineCoinSet::becauseItIsEmpty());

        CoinSet::of();
    }

    public function test_it_cannot_repeat_a_denomination(): void
    {
        $this->expectExceptionObject(CannotDefineCoinSet::becauseDenominationIsRepeated(Coin::ofMinorUnits(10)));

        CoinSet::of(
            Denomination::dispensable(Coin::ofMinorUnits(10)),
            Denomination::notDispensable(Coin::ofMinorUnits(10)),
        );
    }

    private function challengeCoinSet(): CoinSet
    {
        return CoinSet::of(
            Denomination::dispensable(Coin::ofMinorUnits(5)),
            Denomination::dispensable(Coin::ofMinorUnits(10)),
            Denomination::dispensable(Coin::ofMinorUnits(25)),
            Denomination::notDispensable(Coin::ofMinorUnits(100)),
        );
    }
}
