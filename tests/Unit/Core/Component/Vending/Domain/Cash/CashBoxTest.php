<?php

declare(strict_types=1);

namespace App\Tests\Unit\Core\Component\Vending\Domain\Cash;

use App\Core\Component\Vending\Domain\Cash\CashBox;
use App\Core\Component\Vending\Domain\Coin\Coin;
use App\Core\Component\Vending\Domain\Coin\CoinCollection;
use PHPUnit\Framework\TestCase;

final class CashBoxTest extends TestCase
{
    public function test_it_collects_coins(): void
    {
        $cashBox = CashBox::empty()
            ->withCoins(CoinCollection::of(Coin::ofMinorUnits(100)))
            ->withCoins(CoinCollection::of(Coin::ofMinorUnits(25)));

        self::assertTrue($cashBox->coins()->equals(CoinCollection::of(Coin::ofMinorUnits(100), Coin::ofMinorUnits(25))));
    }

    public function test_emptying_it_leaves_no_coins(): void
    {
        $cashBox = CashBox::holding(CoinCollection::of(Coin::ofMinorUnits(100)))->emptied();

        self::assertTrue($cashBox->coins()->isEmpty());
    }
}
