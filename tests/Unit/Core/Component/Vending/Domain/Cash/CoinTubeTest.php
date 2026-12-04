<?php

declare(strict_types=1);

namespace App\Tests\Unit\Core\Component\Vending\Domain\Cash;

use App\Core\Component\Vending\Domain\Cash\CoinTube;
use App\Core\Component\Vending\Domain\Coin\Coin;
use App\Core\Component\Vending\Domain\Coin\CoinCollection;
use App\Core\Component\Vending\Domain\Exception\CannotCreateCoinTube;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

final class CoinTubeTest extends TestCase
{
    public function test_it_holds_coins_of_one_denomination_up_to_its_capacity(): void
    {
        $tube = CoinTube::holding(Coin::ofMinorUnits(25), 3, 50);

        self::assertSame(3, $tube->count());
        self::assertSame(47, $tube->roomLeft());
        self::assertTrue($tube->coins()->equals(CoinCollection::ofCount(Coin::ofMinorUnits(25), 3)));
    }

    #[Group('BR-18')]
    public function test_it_never_holds_more_coins_than_its_capacity(): void
    {
        $this->expectExceptionObject(CannotCreateCoinTube::becauseCountExceedsCapacity(Coin::ofMinorUnits(25), 51, 50));

        CoinTube::holding(Coin::ofMinorUnits(25), 50, 50)->withCount(51);
    }

    public function test_its_count_cannot_be_negative(): void
    {
        $this->expectExceptionObject(CannotCreateCoinTube::becauseCountIsNegative(Coin::ofMinorUnits(25), -1));

        CoinTube::holding(Coin::ofMinorUnits(25), -1, 50);
    }

    public function test_its_capacity_must_be_positive(): void
    {
        $this->expectExceptionObject(CannotCreateCoinTube::becauseCapacityIsNotPositive(Coin::ofMinorUnits(25), 0));

        CoinTube::holding(Coin::ofMinorUnits(25), 0, 0);
    }
}
