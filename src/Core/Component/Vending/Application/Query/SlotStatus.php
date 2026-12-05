<?php

declare(strict_types=1);

namespace App\Core\Component\Vending\Application\Query;

final readonly class SlotStatus
{
    public function __construct(
        public string $selector,
        public string $productName,
        public int $priceMinorUnits,
        public int $quantity,
        public int $capacity,
        public bool $soldOut,
    ) {}
}
