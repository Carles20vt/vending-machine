<?php

declare(strict_types=1);

namespace App\Core\Component\Vending\Domain\Exception;

use App\Core\Component\Vending\Domain\Machine\MachineId;

/**
 * The stored machine cannot be read back: its state is unreadable (a corrupt
 * file or row, an incompatible format, a state that breaks an invariant), or
 * the storage itself cannot be reached.
 */
final class CannotLoadMachine extends VendingMachineException
{
    public static function becauseStoredStateIsUnreadable(MachineId $machineId, string $reason): self
    {
        return new self(
            sprintf('The stored state of the machine %s cannot be read: %s', $machineId->describe(), $reason),
            'STORED_STATE_IS_UNREADABLE',
            ['machineId' => $machineId->toString(), 'reason' => $reason],
        );
    }

    public static function becauseStorageIsUnavailable(MachineId $machineId, string $reason): self
    {
        return new self(
            sprintf('The machine %s cannot be loaded: %s', $machineId->describe(), $reason),
            'STORAGE_IS_UNAVAILABLE',
            ['machineId' => $machineId->toString(), 'reason' => $reason],
        );
    }
}
