<?php

declare(strict_types=1);

namespace App\Core\Component\Vending\Domain\Event;

use App\Core\Component\Vending\Domain\Coin\Coin;
use App\Core\Component\Vending\Domain\Machine\MachineId;
use App\Core\Component\Vending\Domain\Money\Money;
use App\Core\SharedKernel\DomainEvent;

final readonly class CoinInserted implements DomainEvent
{
    public function __construct(
        public MachineId $machineId,
        public Coin $coin,
        public Money $balance,
    ) {}
}
