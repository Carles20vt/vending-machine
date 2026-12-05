<?php

declare(strict_types=1);

namespace App\Core\Component\Vending\Domain\Exception;

use App\Core\Component\Vending\Domain\Machine\MachineId;

/**
 * The stored machine exists but cannot be read back: a corrupt file, an
 * incompatible format or a state that breaks an invariant.
 */
final class CannotLoadMachine extends VendingMachineException
{
    public static function becauseStoredStateIsUnreadable(MachineId $machineId, string $reason): self
    {
        return new self(
            sprintf('The stored state of the machine %s cannot be read: %s', $machineId->toString(), $reason),
            'STORED_STATE_IS_UNREADABLE',
            ['machineId' => $machineId->toString(), 'reason' => $reason],
        );
    }
}
