<?php

declare(strict_types=1);

namespace App\Core\Component\Vending\Application\Command;

use App\Core\Component\Vending\Domain\Machine\MachineId;
use App\Core\Component\Vending\Domain\Machine\VendingMachineRepository;
use App\Core\Port\EventBus;

final readonly class ReturnCoinsHandler
{
    public function __construct(
        private VendingMachineRepository $repository,
        private EventBus $eventBus,
    ) {}

    public function __invoke(ReturnCoins $command): void
    {
        $machine = $this->repository->get(MachineId::fromString($command->machineId));
        $machine->returnCoins();
        $events = $machine->pullDomainEvents();
        $this->repository->save($machine);
        $this->eventBus->publish(...$events);
    }
}
