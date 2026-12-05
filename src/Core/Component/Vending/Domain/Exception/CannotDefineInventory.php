<?php

declare(strict_types=1);

namespace App\Core\Component\Vending\Domain\Exception;

use App\Core\Component\Vending\Domain\Product\Selector;

final class CannotDefineInventory extends VendingMachineException
{
    public static function becauseSelectorIsRepeated(Selector $selector): self
    {
        return new self(
            sprintf('The selector %s appears in more than one slot.', $selector->describe()),
            'INVENTORY_SELECTOR_IS_REPEATED',
            ['selector' => $selector->code()],
        );
    }
}
