<?php

declare(strict_types=1);

namespace App\Core\Component\Vending\Application\Command;

final readonly class InsertCoin
{
    public function __construct(
        public string $machineId,
        public int $coinMinorUnits,
    ) {}
}
