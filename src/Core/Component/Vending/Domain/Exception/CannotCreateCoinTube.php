<?php

declare(strict_types=1);

namespace App\Core\Component\Vending\Domain\Exception;

use App\Core\Component\Vending\Domain\Coin\Coin;

final class CannotCreateCoinTube extends VendingMachineException
{
    public static function becauseCapacityIsNotPositive(Coin $coin, int $capacity): self
    {
        return new self(
            sprintf('The coin tube for %d minor units needs a positive capacity, got %d.', $coin->minorUnits(), $capacity),
            'COIN_TUBE_CAPACITY_IS_NOT_POSITIVE',
            ['coin' => $coin->minorUnits(), 'capacity' => $capacity],
        );
    }

    public static function becauseCountIsNegative(Coin $coin, int $count): self
    {
        return new self(
            sprintf('The coin tube for %d minor units cannot hold %d coins.', $coin->minorUnits(), $count),
            'COIN_TUBE_COUNT_IS_NEGATIVE',
            ['coin' => $coin->minorUnits(), 'count' => $count],
        );
    }

    public static function becauseCountExceedsCapacity(Coin $coin, int $count, int $capacity): self
    {
        return new self(
            sprintf('The coin tube for %d minor units holds at most %d coins, got %d.', $coin->minorUnits(), $capacity, $count),
            'COIN_TUBE_COUNT_EXCEEDS_CAPACITY',
            ['coin' => $coin->minorUnits(), 'count' => $count, 'capacity' => $capacity],
        );
    }
}
