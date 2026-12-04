<?php

declare(strict_types=1);

namespace App\Core\Component\Vending\Application\Command;

final readonly class SelectProduct
{
    public function __construct(
        public string $machineId,
        public string $selectorCode,
    ) {}
}
