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
    public const int STORAGE_FAILURE = 1;
    public const int USAGE_ERROR = 2;

    private const array STORAGE_FAILURES = ['STORED_STATE_IS_UNREADABLE', 'STORAGE_IS_UNAVAILABLE'];
    private const array USAGE_ERRORS = ['MACHINE_HAS_NO_PRESET', 'SEQUENCE_IS_EMPTY', 'STORAGE_IS_UNKNOWN'];

    public function lineFor(VendingMachineException $refusal): string
    {
        return sprintf('! %s [%s]', $refusal->getMessage(), $refusal->errorCode());
    }

    /**
     * The exit code of a failure before the sequence runs, or null when the
     * failure is not the user's or the storage's: an invalid preset, which the
     * command rethrows.
     */
    public function exitCodeFor(VendingMachineException $failure): ?int
    {
        return match (true) {
            $this->isUsageError($failure) => self::USAGE_ERROR,
            $this->isStorageFailure($failure) => self::STORAGE_FAILURE,
            default => null,
        };
    }

    /**
     * A storage failure stops the run; any other refusal only stops its action.
     */
    public function isStorageFailure(VendingMachineException $refusal): bool
    {
        return in_array($refusal->errorCode(), self::STORAGE_FAILURES, true);
    }

    private function isUsageError(VendingMachineException $failure): bool
    {
        return in_array($failure->errorCode(), self::USAGE_ERRORS, true);
    }
}
