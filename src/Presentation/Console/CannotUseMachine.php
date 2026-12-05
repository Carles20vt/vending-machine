<?php

declare(strict_types=1);

namespace App\Presentation\Console;

use App\Core\Component\Vending\Domain\Exception\VendingMachineException;

/**
 * The console was asked for a machine it cannot install: a usage error.
 */
final class CannotUseMachine extends VendingMachineException
{
    public static function becauseItHasNoPreset(string $machineId): self
    {
        return new self(
            sprintf('There is no machine "%s" to install.', $machineId),
            'MACHINE_HAS_NO_PRESET',
            ['machineId' => $machineId],
        );
    }
}
