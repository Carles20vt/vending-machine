<?php

declare(strict_types=1);

namespace App\Tests\Integration\Core\Component\Vending\Application;

use App\Core\Component\Vending\Domain\Machine\MachineId;
use App\Core\Component\Vending\Domain\Machine\VendingMachine;
use App\Core\Component\Vending\Domain\Machine\VendingMachineRepository;

/**
 * Simulates another operation saving the same machine while a handler holds
 * its copy, which a synchronous bus cannot produce on its own (AC-15).
 */
final class RepositoryModifiedBetweenLoadAndSave implements VendingMachineRepository
{
    private bool $isArmed = false;

    public function __construct(private readonly VendingMachineRepository $repository) {}

    public function arm(): void
    {
        $this->isArmed = true;
    }

    public function get(MachineId $machineId): VendingMachine
    {
        $machine = $this->repository->get($machineId);
        if ($this->isArmed) {
            $this->isArmed = false;
            $this->repository->save($this->repository->get($machineId));
        }

        return $machine;
    }

    public function save(VendingMachine $machine): void
    {
        $this->repository->save($machine);
    }
}
