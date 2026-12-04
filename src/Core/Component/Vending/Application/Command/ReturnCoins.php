<?php

declare(strict_types=1);

namespace App\Core\Component\Vending\Application\Command;

final readonly class ReturnCoins
{
    public function __construct(public string $machineId) {}
}
