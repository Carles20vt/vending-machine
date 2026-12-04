<?php

declare(strict_types=1);

namespace App\Core\Component\Vending\Domain\Event;

use App\Core\Component\Vending\Domain\Coin\CoinCollection;
use App\Core\Component\Vending\Domain\Machine\MachineId;
use App\Core\Component\Vending\Domain\Money\Money;
use App\Core\Component\Vending\Domain\Product\Selector;
use App\Core\SharedKernel\DomainEvent;

/**
 * A product left the machine, followed by its change.
 * The change is dispensed in descending order of value (BR-15).
 */
final readonly class ProductVended implements DomainEvent
{
    public function __construct(
        public MachineId $machineId,
        public Selector $selector,
        public Money $price,
        public CoinCollection $change,
    ) {}
}
