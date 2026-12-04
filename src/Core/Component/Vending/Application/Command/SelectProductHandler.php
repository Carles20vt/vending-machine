<?php

declare(strict_types=1);

namespace App\Core\Component\Vending\Application\Command;

use App\Core\Component\Vending\Domain\Change\ChangeMaker;
use App\Core\Component\Vending\Domain\Machine\MachineId;
use App\Core\Component\Vending\Domain\Machine\VendingMachineRepository;
use App\Core\Component\Vending\Domain\Product\Selector;
use App\Core\Port\EventBus;

/**
 * The events are pulled before the save and published after it: a sale that
 * fails to save dispenses nothing (ADR 0005).
 */
final readonly class SelectProductHandler
{
    public function __construct(
        private VendingMachineRepository $repository,
        private ChangeMaker $changeMaker,
        private EventBus $eventBus,
    ) {}

    public function __invoke(SelectProduct $command): void
    {
        $machineId = MachineId::fromString($command->machineId);
        $selector = Selector::fromCode($command->selectorCode);

        $machine = $this->repository->get($machineId);
        $machine->selectProduct($selector, $this->changeMaker);
        $events = $machine->pullDomainEvents();
        $this->repository->save($machine);
        $this->eventBus->publish(...$events);
    }
}
