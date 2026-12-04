<?php

declare(strict_types=1);

namespace App\Tests\Integration\Core\Component\Vending\Application;

use App\Core\Component\Vending\Domain\Machine\MachineId;
use App\Core\Component\Vending\Domain\Machine\VendingMachine;
use App\Core\Component\Vending\Domain\Machine\VendingMachineRepository;

/**
 * Counts how many times a machine is loaded, to prove that invalid input is
 * refused before storage is touched.
 */
final class RepositoryCountingLoads implements VendingMachineRepository
{
    private int $loads = 0;

    public function __construct(private readonly VendingMachineRepository $repository) {}

    public function get(MachineId $machineId): VendingMachine
    {
        ++$this->loads;

        return $this->repository->get($machineId);
    }

    public function save(VendingMachine $machine): void
    {
        $this->repository->save($machine);
    }

    public function loads(): int
    {
        return $this->loads;
    }
}
