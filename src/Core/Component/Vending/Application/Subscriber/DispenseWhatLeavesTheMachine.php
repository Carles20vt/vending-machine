<?php

declare(strict_types=1);

namespace App\Core\Component\Vending\Application\Subscriber;

use App\Core\Component\Vending\Application\Port\Dispenser;
use App\Core\Component\Vending\Domain\Event\CoinsReturned;
use App\Core\Component\Vending\Domain\Event\MachineServiced;
use App\Core\Component\Vending\Domain\Event\ProductVended;

/**
 * Drives the dispenser from the events of a saved machine (ADR 0005), so a
 * machine that fails to save hands out nothing.
 */
final readonly class DispenseWhatLeavesTheMachine
{
    public function __construct(private Dispenser $dispenser) {}

    /**
     * The product first, then the change from the most valuable coin (BR-15).
     */
    public function onProductVended(ProductVended $event): void
    {
        $this->dispenser->dispenseProduct($event->selector);
        $this->dispenser->dispenseCoins(...$event->change->inDescendingValue());
    }

    public function onCoinsReturned(CoinsReturned $event): void
    {
        $this->dispenser->dispenseCoins(...$event->coins->inDescendingValue());
    }

    public function onMachineServiced(MachineServiced $event): void
    {
        $this->dispenser->handOverCollectedCash($event->collectedCash);
    }
}
