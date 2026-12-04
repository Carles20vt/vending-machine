<?php

declare(strict_types=1);

namespace App\Core\Component\Vending\Domain\Exception;

use App\Core\Component\Vending\Domain\Coin\Coin;

final class CannotDefineCoinSet extends VendingMachineException
{
    public static function becauseItIsEmpty(): self
    {
        return new self('A coin set needs at least one denomination.', 'COIN_SET_IS_EMPTY');
    }

    public static function becauseDenominationIsRepeated(Coin $coin): self
    {
        return new self(
            sprintf('The denomination of %d minor units appears more than once.', $coin->minorUnits()),
            'COIN_SET_DENOMINATION_IS_REPEATED',
            ['coin' => $coin->minorUnits()],
        );
    }
}
