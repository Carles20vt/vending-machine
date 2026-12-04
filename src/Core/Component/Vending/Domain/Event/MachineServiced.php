<?php

declare(strict_types=1);

namespace App\Core\Component\Vending\Domain\Event;

use App\Core\Component\Vending\Domain\Coin\CoinCollection;
use App\Core\Component\Vending\Domain\Machine\MachineId;
use App\Core\SharedKernel\DomainEvent;

final readonly class MachineServiced implements DomainEvent
{
    public function __construct(
        public MachineId $machineId,
        public CoinCollection $collectedCash,
    ) {}
}
