<?php

declare(strict_types=1);

namespace App\Core\Component\Vending\Domain\Exception;

use App\Core\Component\Vending\Domain\Coin\Coin;

final class CannotInstallMachine extends VendingMachineException
{
    public static function becauseCoinHasNoTube(Coin $coin): self
    {
        return new self(
            sprintf('The coin of %d minor units can be dispensed as change but has no coin tube.', $coin->minorUnits()),
            'MACHINE_COIN_HAS_NO_TUBE',
            ['coin' => $coin->minorUnits()],
        );
    }

    public static function becauseCoinIsNotDispensable(Coin $coin): self
    {
        return new self(
            sprintf('The coin of %d minor units has a tube but the coin set does not dispense it as change.', $coin->minorUnits()),
            'MACHINE_COIN_IS_NOT_DISPENSABLE',
            ['coin' => $coin->minorUnits()],
        );
    }

    public static function becauseMaximumBalanceIsNotPositive(): self
    {
        return new self('The maximum balance of a machine must be positive.', 'MACHINE_MAXIMUM_BALANCE_IS_NOT_POSITIVE');
    }
}
