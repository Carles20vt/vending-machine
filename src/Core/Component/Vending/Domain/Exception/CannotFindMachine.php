<?php

declare(strict_types=1);

namespace App\Core\Component\Vending\Domain\Exception;

use App\Core\Component\Vending\Domain\Machine\MachineId;

final class CannotFindMachine extends VendingMachineException
{
    public static function becauseItDoesNotExist(MachineId $machineId): self
    {
        return new self(
            sprintf('There is no machine with the id %s.', $machineId->toString()),
            'MACHINE_DOES_NOT_EXIST',
            ['machineId' => $machineId->toString()],
        );
    }
}
