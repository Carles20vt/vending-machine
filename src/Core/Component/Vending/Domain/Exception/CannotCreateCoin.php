<?php

declare(strict_types=1);

namespace App\Core\Component\Vending\Domain\Exception;

final class CannotCreateCoin extends VendingMachineException
{
    public static function becauseValueIsNotPositive(int $minorUnits): self
    {
        return new self(
            sprintf('A coin must have a positive value, got %d minor units.', $minorUnits),
            'COIN_VALUE_IS_NOT_POSITIVE',
            ['minorUnits' => $minorUnits],
        );
    }
}
