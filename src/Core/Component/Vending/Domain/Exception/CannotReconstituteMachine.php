<?php

declare(strict_types=1);

namespace App\Core\Component\Vending\Domain\Exception;

use App\Core\Component\Vending\Domain\Coin\Coin;
use App\Core\Component\Vending\Domain\Money\Money;

/**
 * Stored state that breaks an invariant of the machine. It points to corrupt
 * or hand-edited storage, never to a customer action.
 */
final class CannotReconstituteMachine extends VendingMachineException
{
    public static function becauseCoinHasNoTube(Coin $coin): self
    {
        return new self(
            sprintf('The coin of %d minor units can be dispensed as change but has no coin tube.', $coin->minorUnits()),
            'COIN_HAS_NO_TUBE',
            ['coin' => $coin->minorUnits()],
        );
    }

    public static function becauseCoinIsNotDispensable(Coin $coin): self
    {
        return new self(
            sprintf('The coin of %d minor units has a tube but the coin set does not dispense it as change.', $coin->minorUnits()),
            'COIN_IS_NOT_DISPENSABLE',
            ['coin' => $coin->minorUnits()],
        );
    }

    public static function becauseMaximumBalanceIsNotPositive(): self
    {
        return new self('The maximum balance of a machine must be positive.', 'MAXIMUM_BALANCE_IS_NOT_POSITIVE');
    }

    public static function becauseInsertedCoinIsNotAccepted(Coin $coin): self
    {
        return new self(
            sprintf('An inserted coin of %d minor units is not in the coin set.', $coin->minorUnits()),
            'COIN_DENOMINATION_IS_NOT_ACCEPTED',
            ['coin' => $coin->minorUnits()],
        );
    }

    public static function becauseBalanceExceedsMaximum(Money $balance, Money $maximumBalance): self
    {
        return new self(
            sprintf('A balance of %d minor units is above the maximum of %d.', $balance->minorUnits(), $maximumBalance->minorUnits()),
            'BALANCE_EXCEEDS_MAXIMUM',
            ['balance' => $balance->minorUnits(), 'maximumBalance' => $maximumBalance->minorUnits()],
        );
    }

    public static function becauseVersionIsNegative(int $version): self
    {
        return new self(
            sprintf('A machine version cannot be negative, %d given.', $version),
            'VERSION_IS_NEGATIVE',
            ['version' => $version],
        );
    }
}
