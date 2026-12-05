<?php

declare(strict_types=1);

namespace App\Core\Component\Vending\Domain\Exception;

use App\Core\Component\Vending\Domain\Machine\MachineId;

final class CannotSaveMachine extends VendingMachineException
{
    public static function becauseItAlreadyExists(MachineId $machineId): self
    {
        return new self(
            sprintf('A machine with the id %s already exists.', $machineId->toString()),
            'MACHINE_ALREADY_EXISTS',
            ['machineId' => $machineId->toString()],
        );
    }

    public static function becauseItWasModifiedConcurrently(MachineId $machineId, int $loadedVersion, int $storedVersion): self
    {
        return new self(
            sprintf(
                'The machine %s was loaded at version %d but is stored at version %d.',
                $machineId->toString(),
                $loadedVersion,
                $storedVersion,
            ),
            'MACHINE_WAS_MODIFIED_CONCURRENTLY',
            ['machineId' => $machineId->toString(), 'loadedVersion' => $loadedVersion, 'storedVersion' => $storedVersion],
        );
    }

    public static function becauseStorageIsUnavailable(MachineId $machineId, string $reason): self
    {
        return new self(
            sprintf('The machine %s cannot be stored: %s', $machineId->toString(), $reason),
            'STORAGE_IS_UNAVAILABLE',
            ['machineId' => $machineId->toString(), 'reason' => $reason],
        );
    }
}
