<?php

declare(strict_types=1);

namespace App\Core\Component\Vending\Domain\Exception;

use App\Core\Component\Vending\Domain\Coin\CoinCollection;
use App\Core\Component\Vending\Domain\Money\Money;
use App\Core\Component\Vending\Domain\Product\Selector;

final class CannotSellProduct extends VendingMachineException
{
    public static function becauseSelectorIsUnknown(Selector $selector): self
    {
        return new self(
            sprintf('The machine has no product under the selector %s.', $selector->code()),
            'SELECTOR_IS_UNKNOWN',
            ['selector' => $selector->code()],
        );
    }

    public static function becauseProductIsSoldOut(Selector $selector): self
    {
        return new self(
            sprintf('The product %s is sold out.', $selector->code()),
            'PRODUCT_IS_SOLD_OUT',
            ['selector' => $selector->code()],
        );
    }

    public static function becauseFundsAreInsufficient(Money $balance, Money $price): self
    {
        return new self(
            sprintf('A balance of %d minor units does not cover the price of %d.', $balance->minorUnits(), $price->minorUnits()),
            'FUNDS_ARE_INSUFFICIENT',
            ['balance' => $balance->minorUnits(), 'price' => $price->minorUnits()],
        );
    }

    public static function becauseExactChangeIsUnavailable(Money $changeDue): self
    {
        return new self(
            sprintf('The machine cannot make exact change of %d minor units.', $changeDue->minorUnits()),
            'EXACT_CHANGE_IS_UNAVAILABLE',
            ['changeDue' => $changeDue->minorUnits()],
        );
    }

    public static function becauseProposedChangeIsInvalid(Money $changeDue, CoinCollection $proposedChange): self
    {
        return new self(
            sprintf(
                'The proposed change of %d minor units is not an available way to pay %d.',
                $proposedChange->total()->minorUnits(),
                $changeDue->minorUnits(),
            ),
            'PROPOSED_CHANGE_IS_INVALID',
            ['changeDue' => $changeDue->minorUnits(), 'proposedChange' => $proposedChange->total()->minorUnits()],
        );
    }
}
