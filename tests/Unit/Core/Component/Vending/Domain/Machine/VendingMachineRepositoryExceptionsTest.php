<?php

declare(strict_types=1);

namespace App\Tests\Unit\Core\Component\Vending\Domain\Machine;

use App\Core\Component\Vending\Domain\Exception\CannotFindMachine;
use App\Core\Component\Vending\Domain\Exception\CannotLoadMachine;
use App\Core\Component\Vending\Domain\Exception\CannotSaveMachine;
use App\Core\Component\Vending\Domain\Machine\MachineId;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * The repository contract lives in the Domain (ADR 0001), so its refusals do too (ADR 0002).
 */
final class VendingMachineRepositoryExceptionsTest extends TestCase
{
    public function test_a_missing_machine_names_its_id(): void
    {
        $exception = CannotFindMachine::becauseItDoesNotExist(MachineId::fromString('machine-9'));

        self::assertSame('MACHINE_DOES_NOT_EXIST', $exception->errorCode());
        self::assertSame(['machineId' => 'machine-9'], $exception->context());
    }

    /**
     * Domain side of BR-22: the refusal every repository raises (AC-15).
     */
    #[Group('BR-22')]
    public function test_a_concurrent_modification_names_both_versions(): void
    {
        $exception = CannotSaveMachine::becauseItWasModifiedConcurrently(MachineId::fromString('machine-1'), 3, 4);

        self::assertSame('MACHINE_WAS_MODIFIED_CONCURRENTLY', $exception->errorCode());
        self::assertSame(['machineId' => 'machine-1', 'loadedVersion' => 3, 'storedVersion' => 4], $exception->context());
    }

    public function test_installing_an_id_that_is_already_stored_names_the_machine(): void
    {
        $exception = CannotSaveMachine::becauseItAlreadyExists(MachineId::fromString('machine-1'));

        self::assertSame('MACHINE_ALREADY_EXISTS', $exception->errorCode());
        self::assertSame(['machineId' => 'machine-1'], $exception->context());
    }

    public function test_an_unreadable_stored_state_names_the_machine_and_the_reason(): void
    {
        $exception = CannotLoadMachine::becauseStoredStateIsUnreadable(MachineId::fromString('machine-1'), 'Syntax error');

        self::assertSame('STORED_STATE_IS_UNREADABLE', $exception->errorCode());
        self::assertSame(['machineId' => 'machine-1', 'reason' => 'Syntax error'], $exception->context());
    }

    public function test_an_unavailable_storage_names_the_machine_and_the_reason(): void
    {
        $exception = CannotSaveMachine::becauseStorageIsUnavailable(MachineId::fromString('machine-1'), 'Permission denied');

        self::assertSame('STORAGE_IS_UNAVAILABLE', $exception->errorCode());
        self::assertSame(['machineId' => 'machine-1', 'reason' => 'Permission denied'], $exception->context());
    }

    public function test_a_storage_unavailable_on_load_has_the_same_code_as_on_save(): void
    {
        $exception = CannotLoadMachine::becauseStorageIsUnavailable(MachineId::fromString('machine-1'), 'unable to open database file');

        self::assertSame('STORAGE_IS_UNAVAILABLE', $exception->errorCode());
        self::assertSame('The machine machine-1 cannot be loaded: unable to open database file', $exception->getMessage());
        self::assertSame(['machineId' => 'machine-1', 'reason' => 'unable to open database file'], $exception->context());
    }
}
