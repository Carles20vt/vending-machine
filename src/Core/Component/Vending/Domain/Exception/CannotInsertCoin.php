<?php

declare(strict_types=1);

namespace App\Core\Component\Vending\Domain\Exception;

use App\Core\Component\Vending\Domain\Coin\Coin;
use App\Core\Component\Vending\Domain\Money\Money;

final class CannotInsertCoin extends VendingMachineException
{
    public static function becauseDenominationIsNotAccepted(Coin $coin): self
    {
        return new self(
            sprintf('The machine does not accept coins of %d minor units.', $coin->minorUnits()),
            'COIN_DENOMINATION_IS_NOT_ACCEPTED',
            ['coin' => $coin->minorUnits()],
        );
    }

    public static function becauseMaximumBalanceWouldBeExceeded(Money $balance, Money $maximumBalance, Coin $coin): self
    {
        return new self(
            sprintf(
                'A coin of %d minor units would raise the balance of %d above the maximum of %d.',
                $coin->minorUnits(),
                $balance->minorUnits(),
                $maximumBalance->minorUnits(),
            ),
            'MAXIMUM_BALANCE_WOULD_BE_EXCEEDED',
            ['coin' => $coin->minorUnits(), 'balance' => $balance->minorUnits(), 'maximumBalance' => $maximumBalance->minorUnits()],
        );
    }
}
