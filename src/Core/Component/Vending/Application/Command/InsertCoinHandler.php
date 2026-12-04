<?php

declare(strict_types=1);

namespace App\Core\Component\Vending\Application\Command;

use App\Core\Component\Vending\Domain\Coin\Coin;
use App\Core\Component\Vending\Domain\Machine\MachineId;
use App\Core\Component\Vending\Domain\Machine\VendingMachineRepository;
use App\Core\Port\EventBus;

final readonly class InsertCoinHandler
{
    public function __construct(
        private VendingMachineRepository $repository,
        private EventBus $eventBus,
    ) {}

    public function __invoke(InsertCoin $command): void
    {
        $machineId = MachineId::fromString($command->machineId);
        $coin = Coin::ofMinorUnits($command->coinMinorUnits);

        $machine = $this->repository->get($machineId);
        $machine->insertCoin($coin);
        $events = $machine->pullDomainEvents();
        $this->repository->save($machine);
        $this->eventBus->publish(...$events);
    }
}
