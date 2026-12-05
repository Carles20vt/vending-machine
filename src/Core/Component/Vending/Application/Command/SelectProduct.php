<?php

declare(strict_types=1);

namespace App\Core\Component\Vending\Application\Command;

use App\Core\Port\Command;

final readonly class SelectProduct implements Command
{
    public function __construct(
        public string $machineId,
        public string $selectorCode,
    ) {}
}
