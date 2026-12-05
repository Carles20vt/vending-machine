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
            sprintf('The machine has no product under the selector %s.', $selector->describe()),
            'SELECTOR_IS_UNKNOWN',
            ['selector' => $selector->code()],
        );
    }

    public static function becauseProductIsSoldOut(Selector $selector): self
    {
        return new self(
            sprintf('The product %s is sold out.', $selector->describe()),
            'PRODUCT_IS_SOLD_OUT',
            ['selector' => $selector->code()],
        );
    }

    public static function becauseFundsAreInsufficient(Money $balance, Money $price): self
    {
        return new self(
            sprintf('A balance of %s does not cover the price of %s.', $balance->describe(), $price->describe()),
            'FUNDS_ARE_INSUFFICIENT',
            ['balance' => $balance->minorUnits(), 'price' => $price->minorUnits()],
        );
    }

    public static function becauseExactChangeIsUnavailable(Money $changeDue): self
    {
        return new self(
            sprintf('The machine cannot make exact change of %s.', $changeDue->describe()),
            'EXACT_CHANGE_IS_UNAVAILABLE',
            ['changeDue' => $changeDue->minorUnits()],
        );
    }

    public static function becauseProposedChangeIsInvalid(Money $changeDue, CoinCollection $proposedChange): self
    {
        return new self(
            sprintf(
                'The proposed change of %s is not an available way to pay %s.',
                $proposedChange->total()->describe(),
                $changeDue->describe(),
            ),
            'PROPOSED_CHANGE_IS_INVALID',
            ['changeDue' => $changeDue->minorUnits(), 'proposedChange' => $proposedChange->total()->minorUnits()],
        );
    }
}
