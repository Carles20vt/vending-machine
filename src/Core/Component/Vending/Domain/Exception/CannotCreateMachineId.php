<?php

declare(strict_types=1);

namespace App\Core\Component\Vending\Domain\Exception;

final class CannotCreateMachineId extends VendingMachineException
{
    public static function becauseFormatIsInvalid(string $value): self
    {
        return new self(
            sprintf('"%s" is not a valid machine id: use 1 to 64 lower-case letters, digits and dashes.', $value),
            'MACHINE_ID_FORMAT_IS_INVALID',
            ['machineId' => $value],
        );
    }
}
