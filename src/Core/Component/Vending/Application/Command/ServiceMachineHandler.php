<?php

declare(strict_types=1);

namespace App\Core\Component\Vending\Application\Command;

use App\Core\Component\Vending\Domain\Coin\Coin;
use App\Core\Component\Vending\Domain\Machine\MachineId;
use App\Core\Component\Vending\Domain\Machine\ServiceInstructions;
use App\Core\Component\Vending\Domain\Machine\VendingMachineRepository;
use App\Core\Component\Vending\Domain\Product\Selector;
use App\Core\Port\EventBus;

final readonly class ServiceMachineHandler
{
    public function __construct(
        private VendingMachineRepository $repository,
        private EventBus $eventBus,
    ) {}

    public function __invoke(ServiceMachine $command): void
    {
        $machineId = MachineId::fromString($command->machineId);
        $instructions = ServiceInstructions::none();
        foreach ($command->unitsBySelectorCode as $selectorCode => $units) {
            $instructions = $instructions->withUnits(Selector::fromCode($selectorCode), $units);
        }
        foreach ($command->coinCountsByMinorUnits as $coinMinorUnits => $count) {
            $instructions = $instructions->withCoins(Coin::ofMinorUnits($coinMinorUnits), $count);
        }

        $machine = $this->repository->get($machineId);
        $machine->service($instructions);
        $events = $machine->pullDomainEvents();
        $this->repository->save($machine);
        $this->eventBus->publish(...$events);
    }
}
