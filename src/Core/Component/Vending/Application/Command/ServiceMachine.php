<?php

declare(strict_types=1);

namespace App\Core\Component\Vending\Application\Command;

use App\Core\Port\Command;

/**
 * Sets the units of some slots and the coins of some tubes; the rest keep
 * their counts (BR-19). The cash box is emptied (BR-20).
 */
final readonly class ServiceMachine implements Command
{
    /**
     * Lists of pairs rather than maps: PHP would turn a key such as "11" into an
     * integer, so a map could not carry every input the domain must validate.
     *
     * @param list<array{selector: string, units: int}>  $slotUnits
     * @param list<array{minorUnits: int, count: int}> $coinTubeCounts
     */
    public function __construct(
        public string $machineId,
        public array $slotUnits,
        public array $coinTubeCounts,
    ) {}
}
