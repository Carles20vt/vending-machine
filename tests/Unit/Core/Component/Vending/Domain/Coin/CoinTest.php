<?php

declare(strict_types=1);

namespace App\Tests\Unit\Core\Component\Vending\Domain\Coin;

use App\Core\Component\Vending\Domain\Coin\Coin;
use App\Core\Component\Vending\Domain\Exception\CannotCreateCoin;
use App\Core\Component\Vending\Domain\Money\Money;
use PHPUnit\Framework\TestCase;

final class CoinTest extends TestCase
{
    public function test_a_coin_is_identified_by_its_value(): void
    {
        self::assertTrue(Coin::ofMinorUnits(25)->equals(Coin::ofMinorUnits(25)));
        self::assertFalse(Coin::ofMinorUnits(25)->equals(Coin::ofMinorUnits(10)));
        self::assertTrue(Coin::ofMinorUnits(25)->value()->equals(Money::ofMinorUnits(25)));
    }

    public function test_a_coin_without_value_cannot_exist(): void
    {
        $this->expectExceptionObject(CannotCreateCoin::becauseValueIsNotPositive(0));

        Coin::ofMinorUnits(0);
    }

    public function test_it_describes_itself_by_its_value(): void
    {
        self::assertSame('0.25', Coin::ofMinorUnits(25)->describe());
    }
}
