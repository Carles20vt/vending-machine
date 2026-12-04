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

        return self::copyOf($snapshot, $snapshot->version());
    }

    public function save(VendingMachine $machine): void
    {
        $stored = $this->snapshotsById[$machine->id()->toString()] ?? null;
        if (0 === $machine->version() && null !== $stored) {
            throw CannotSaveMachine::becauseItAlreadyExists($machine->id());
        }
        if (0 !== $machine->version() && null === $stored) {
            throw CannotFindMachine::becauseItDoesNotExist($machine->id());
        }
        if (null !== $stored && $stored->version() !== $machine->version()) {
            throw CannotSaveMachine::becauseItWasModifiedConcurrently($machine->id(), $machine->version(), $stored->version());
        }

        $this->snapshotsById[$machine->id()->toString()] = self::copyOf($machine, $machine->version() + 1);
    }

    /**
     * The state is made of immutable value objects, so sharing them is safe.
     */
    private static function copyOf(VendingMachine $machine, int $version): VendingMachine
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
