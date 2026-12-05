<?php

declare(strict_types=1);

namespace App\Presentation\Console;

use App\Core\Component\Vending\Domain\Exception\VendingMachineException;

/**
 * `VENDING_STORAGE` names a storage the console does not have: a usage error.
 */
final class CannotChooseStorage extends VendingMachineException
{
    public static function becauseItIsUnknown(string $storage): self
    {
        return new self(
            sprintf('There is no storage "%s"; use "database" or "json".', $storage),
            'STORAGE_IS_UNKNOWN',
            ['storage' => $storage],
        );
    }
}
