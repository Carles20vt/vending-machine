<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\InMemory;

use App\Core\Component\Vending\Domain\Exception\CannotFindMachine;
use App\Core\Component\Vending\Domain\Exception\CannotSaveMachine;
use App\Core\Component\Vending\Domain\Machine\MachineId;
use App\Core\Component\Vending\Domain\Machine\VendingMachine;
use App\Core\Component\Vending\Domain\Machine\VendingMachineRepository;

/**
 * Keeps each machine as a snapshot of its state, never as the instance it was
 * given: every `get` rebuilds a fresh machine, so no instance or pending event
 * is shared between operations and a version conflict can really happen.
 */
final class InMemoryVendingMachineRepository implements VendingMachineRepository
{
    /** @var array<string, VendingMachine> snapshots at their stored version */
    private array $snapshotsById = [];

    public function get(MachineId $machineId): VendingMachine
    {
        $snapshot = $this->snapshotsById[$machineId->toString()]
            ?? throw CannotFindMachine::becauseItDoesNotExist($machineId);

        return self::asStored($snapshot, $snapshot->version());
    }

    public function save(VendingMachine $machine): void
    {
        $stored = $this->snapshotsById[$machine->id()->toString()] ?? null;
        $storedVersion = $stored?->version();
        $isNewButAlreadyStored = 0 === $machine->version() && null !== $storedVersion;
        $isKnownButMissing = 0 !== $machine->version() && null === $storedVersion;
        $wasModifiedSinceLoaded = null !== $storedVersion && $storedVersion !== $machine->version();
        if ($isNewButAlreadyStored) {
            throw CannotSaveMachine::becauseItAlreadyExists($machine->id());
        }
        if ($isKnownButMissing) {
            throw CannotFindMachine::becauseItDoesNotExist($machine->id());
        }
        if ($wasModifiedSinceLoaded) {
            throw CannotSaveMachine::becauseItWasModifiedConcurrently($machine->id(), $machine->version(), $storedVersion);
        }

        $this->snapshotsById[$machine->id()->toString()] = self::asStored($machine, $machine->version() + 1);
    }

    /**
     * The in-memory equivalent of writing the state and reading it back: the
     * stored machine shares nothing mutable with the caller's, and keeps no
     * pending events, as a machine loaded from any store. The state is made
     * of immutable value objects, so those are shared safely.
     */
    private static function asStored(VendingMachine $machine, int $version): VendingMachine
    {
        return VendingMachine::reconstitute(
            $machine->id(),
            $machine->coinSet(),
            $machine->inventory(),
            $machine->coinTubes(),
            $machine->cashBox(),
            $machine->insertedCoins(),
            $machine->maximumBalance(),
            $version,
        );
    }
}
