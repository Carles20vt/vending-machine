<?php

declare(strict_types=1);

namespace App\Core\Component\Vending\Domain\Exception;

use App\Core\Component\Vending\Domain\Coin\Coin;

final class CannotDefineCoinTubes extends VendingMachineException
{
    public static function becauseCoinHasMoreThanOneTube(Coin $coin): self
    {
        return new self(
            sprintf('The coin of %s has more than one tube.', $coin->describe()),
            'COIN_TUBES_COIN_IS_REPEATED',
            ['coin' => $coin->minorUnits()],
        );
    }
}
