<?php

declare(strict_types=1);

namespace App\Core\Component\Vending\Domain\Exception;

final class CannotCreateMoney extends VendingMachineException
{
    public static function becauseAmountIsNegative(int $minorUnits): self
    {
        return new self(
            sprintf('Money cannot be negative, got %d minor units.', $minorUnits),
            'MONEY_AMOUNT_IS_NEGATIVE',
            ['minorUnits' => $minorUnits],
        );
    }
}
