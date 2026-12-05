<?php

declare(strict_types=1);

namespace App\Core\Component\Vending\Domain\Exception;

use App\Core\Component\Vending\Domain\Product\Selector;

final class CannotCreateSlot extends VendingMachineException
{
    public static function becauseCapacityIsNotPositive(Selector $selector, int $capacity): self
    {
        return new self(
            sprintf('The slot %s needs a positive capacity, got %d.', $selector->describe(), $capacity),
            'SLOT_CAPACITY_IS_NOT_POSITIVE',
            ['selector' => $selector->code(), 'capacity' => $capacity],
        );
    }

    public static function becauseQuantityIsNegative(Selector $selector, int $quantity): self
    {
        return new self(
            sprintf('The slot %s cannot hold %d units.', $selector->describe(), $quantity),
            'SLOT_QUANTITY_IS_NEGATIVE',
            ['selector' => $selector->code(), 'quantity' => $quantity],
        );
    }

    public static function becauseQuantityExceedsCapacity(Selector $selector, int $quantity, int $capacity): self
    {
        return new self(
            sprintf('The slot %s holds at most %d units, got %d.', $selector->describe(), $capacity, $quantity),
            'SLOT_QUANTITY_EXCEEDS_CAPACITY',
            ['selector' => $selector->code(), 'quantity' => $quantity, 'capacity' => $capacity],
        );
    }
}
