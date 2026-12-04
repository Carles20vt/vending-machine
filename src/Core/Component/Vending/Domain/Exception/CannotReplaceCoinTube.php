<?php

declare(strict_types=1);

namespace App\Core\Component\Vending\Domain\Exception;

use App\Core\Component\Vending\Domain\Coin\Coin;

final class CannotReplaceCoinTube extends VendingMachineException
{
    public static function becauseCoinHasNoTube(Coin $coin): self
    {
        return new self(
            sprintf('There is no coin tube for coins of %d minor units to replace.', $coin->minorUnits()),
            'COIN_HAS_NO_TUBE',
            ['coin' => $coin->minorUnits()],
        );
    }
}
