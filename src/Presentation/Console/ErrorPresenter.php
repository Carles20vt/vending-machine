<?php

declare(strict_types=1);

namespace App\Presentation\Console;

use App\Core\Component\Vending\Domain\Exception\VendingMachineException;

/**
 * The single place where a named exception becomes console output (ADR 0002,
 * rule 6). It reads the stable error code, never the message, to decide.
 */
final class ErrorPresenter
{
    private const array STORAGE_FAILURES = ['STORED_STATE_IS_UNREADABLE', 'STORAGE_IS_UNAVAILABLE'];

    public function lineFor(VendingMachineException $refusal): string
    {
        return sprintf('! %s [%s]', $refusal->getMessage(), $refusal->errorCode());
    }

    /**
     * A storage failure stops the run; any other refusal only stops its action.
     */
    public function isStorageFailure(VendingMachineException $refusal): bool
    {
        return in_array($refusal->errorCode(), self::STORAGE_FAILURES, true);
    }
}
