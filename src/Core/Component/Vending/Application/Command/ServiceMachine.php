<?php

declare(strict_types=1);

namespace App\Core\Component\Vending\Application\Command;

/**
 * Sets the units of some slots and the coins of some tubes; the rest keep
 * their counts (BR-19). The cash box is emptied (BR-20).
 */
final readonly class ServiceMachine
{
    /**
     * @param array<string, int> $unitsBySelectorCode
     * @param array<int, int>    $coinCountsByMinorUnits
     */
    public function __construct(
        public string $machineId,
        public array $unitsBySelectorCode,
        public array $coinCountsByMinorUnits,
    ) {}
}
