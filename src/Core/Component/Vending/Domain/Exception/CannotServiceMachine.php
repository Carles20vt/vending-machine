<?php

declare(strict_types=1);

namespace App\Core\Component\Vending\Domain\Exception;

use App\Core\Component\Vending\Domain\Coin\Coin;
use App\Core\Component\Vending\Domain\Product\Selector;

final class CannotServiceMachine extends VendingMachineException
{
    public static function becauseCountIsNegative(int $count): self
    {
        return new self(
            sprintf('A service count cannot be negative, %d given.', $count),
            'SERVICE_COUNT_IS_NEGATIVE',
            ['count' => $count],
        );
    }

    public static function becauseSelectorIsUnknown(Selector $selector): self
    {
        return new self(
            sprintf('The machine has no slot under the selector %s.', $selector->code()),
            'SERVICE_SELECTOR_IS_UNKNOWN',
            ['selector' => $selector->code()],
        );
    }

    public static function becauseCoinHasNoTube(Coin $coin): self
    {
        return new self(
            sprintf('The machine has no coin tube for coins of %d minor units.', $coin->minorUnits()),
            'SERVICE_COIN_HAS_NO_TUBE',
            ['coin' => $coin->minorUnits()],
        );
    }

    public static function becauseUnitsExceedSlotCapacity(Selector $selector, int $units, int $capacity): self
    {
        return new self(
            sprintf('The slot %s holds at most %d units, %d given.', $selector->code(), $capacity, $units),
            'UNITS_EXCEED_SLOT_CAPACITY',
            ['selector' => $selector->code(), 'units' => $units, 'capacity' => $capacity],
        );
    }

    public static function becauseCoinsExceedTubeCapacity(Coin $coin, int $count, int $capacity): self
    {
        return new self(
            sprintf('The tube of %d minor units holds at most %d coins, %d given.', $coin->minorUnits(), $capacity, $count),
            'COINS_EXCEED_TUBE_CAPACITY',
            ['coin' => $coin->minorUnits(), 'count' => $count, 'capacity' => $capacity],
        );
    }
}
