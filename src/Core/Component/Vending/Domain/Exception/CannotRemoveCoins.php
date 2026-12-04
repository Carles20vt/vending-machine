<?php

declare(strict_types=1);

namespace App\Core\Component\Vending\Domain\Exception;

use App\Core\Component\Vending\Domain\Coin\CoinCollection;

final class CannotRemoveCoins extends VendingMachineException
{
    public static function becauseTheyAreNotInTheCollection(CoinCollection $coinsToRemove): self
    {
        return new self(
            sprintf(
                'Cannot remove %d coins worth %d minor units: they are not all in the collection.',
                $coinsToRemove->count(),
                $coinsToRemove->total()->minorUnits(),
            ),
            'COINS_ARE_NOT_IN_THE_COLLECTION',
            ['count' => $coinsToRemove->count(), 'totalMinorUnits' => $coinsToRemove->total()->minorUnits()],
        );
    }
}
