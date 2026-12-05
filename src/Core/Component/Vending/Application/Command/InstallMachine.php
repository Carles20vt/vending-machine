<?php

declare(strict_types=1);

namespace App\Core\Component\Vending\Application\Command;

use App\Core\Port\Command;

/**
 * Puts a new machine into service from its configuration (BR-21).
 * Primitives only: the handler builds and validates the value objects.
 */
final readonly class InstallMachine implements Command
{
    /**
     * @param list<array{minorUnits: int, dispensable: bool}>                                                      $denominations
     * @param list<array{selector: string, name: string, priceMinorUnits: int, quantity: int, capacity: int}> $slots
     * @param list<array{minorUnits: int, count: int, capacity: int}>                                               $coinTubes
     */
    public function __construct(
        public string $machineId,
        public array $denominations,
        public array $slots,
        public array $coinTubes,
        public int $maximumBalanceMinorUnits,
    ) {}
}
