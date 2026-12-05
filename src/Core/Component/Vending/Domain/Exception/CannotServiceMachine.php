<?php

declare(strict_types=1);

namespace App\Core\Component\Vending\Domain\Exception;

use App\Core\Component\Vending\Domain\Coin\Coin;
use App\Core\Component\Vending\Domain\Product\Selector;

final class CannotServiceMachine extends VendingMachineException
{
    public static function becauseUnitsAreNegative(Selector $selector, int $units): self
    {
        return new self(
            sprintf('The slot %s cannot be set to %d units.', $selector->describe(), $units),
            'SLOT_QUANTITY_IS_NEGATIVE',
            ['selector' => $selector->code(), 'units' => $units],
        );
    }

    public static function becauseCoinCountIsNegative(Coin $coin, int $count): self
    {
        return new self(
            sprintf('The tube of %s cannot be set to %d coins.', $coin->describe(), $count),
            'COIN_TUBE_COUNT_IS_NEGATIVE',
            ['coin' => $coin->minorUnits(), 'count' => $count],
        );
    }

    public static function becauseSelectorIsUnknown(Selector $selector): self
    {
        return new self(
            sprintf('The machine has no slot under the selector %s.', $selector->describe()),
            'SELECTOR_IS_UNKNOWN',
            ['selector' => $selector->code()],
        );
    }

    public static function becauseCoinHasNoTube(Coin $coin): self
    {
        return new self(
            sprintf('The machine has no coin tube for coins of %s.', $coin->describe()),
            'COIN_HAS_NO_TUBE',
            ['coin' => $coin->minorUnits()],
        );
    }

    public static function becauseUnitsExceedSlotCapacity(Selector $selector, int $units, int $capacity): self
    {
        return new self(
            sprintf('The slot %s holds at most %d units, %d given.', $selector->describe(), $capacity, $units),
            'SLOT_QUANTITY_EXCEEDS_CAPACITY',
            ['selector' => $selector->code(), 'units' => $units, 'capacity' => $capacity],
        );
    }

    public static function becauseCoinsExceedTubeCapacity(Coin $coin, int $count, int $capacity): self
    {
        return new self(
            sprintf('The tube of %s holds at most %d coins, %d given.', $coin->describe(), $capacity, $count),
            'COIN_TUBE_COUNT_EXCEEDS_CAPACITY',
            ['coin' => $coin->minorUnits(), 'count' => $count, 'capacity' => $capacity],
        );
    }
}
