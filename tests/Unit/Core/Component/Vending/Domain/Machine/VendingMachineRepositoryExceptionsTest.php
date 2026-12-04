<?php

declare(strict_types=1);

namespace App\Tests\Unit\Core\Component\Vending\Domain\Machine;

use App\Core\Component\Vending\Domain\Exception\CannotFindMachine;
use App\Core\Component\Vending\Domain\Exception\CannotSaveMachine;
use App\Core\Component\Vending\Domain\Exception\VendingMachineException;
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

        self::assertInstanceOf(VendingMachineException::class, $exception);
        self::assertSame('MACHINE_DOES_NOT_EXIST', $exception->errorCode());
        self::assertSame(['machineId' => 'machine-9'], $exception->context());
    }

    #[Group('BR-22')]
    public function test_a_concurrent_modification_names_both_versions(): void
    {
        $exception = CannotSaveMachine::becauseItWasModifiedConcurrently(MachineId::fromString('machine-1'), 3, 4);

        self::assertInstanceOf(VendingMachineException::class, $exception);
        self::assertSame('MACHINE_WAS_MODIFIED_CONCURRENTLY', $exception->errorCode());
        self::assertSame(['machineId' => 'machine-1', 'loadedVersion' => 3, 'storedVersion' => 4], $exception->context());
    }
}
