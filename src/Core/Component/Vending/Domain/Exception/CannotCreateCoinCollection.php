<?php

declare(strict_types=1);

namespace App\Core\Component\Vending\Domain\Exception;

use App\Core\Component\Vending\Domain\Coin\Coin;

final class CannotCreateCoinCollection extends VendingMachineException
{
    public static function becauseCountIsNegative(Coin $coin, int $count): self
    {
        return new self(
            sprintf('A collection cannot hold %d coins of %d minor units.', $count, $coin->minorUnits()),
            'COIN_COUNT_IS_NEGATIVE',
            ['coin' => $coin->minorUnits(), 'count' => $count],
        );
    }
}
