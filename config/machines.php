<?php

declare(strict_types=1);

/*
 * Machine presets, by machine id. A preset is applied only the first time a
 * machine is used; `make reset` deletes the stored machines.
 * Amounts are integer minor units (BR-01).
 */

$catalogue = [
    ['selector' => 'WATER', 'name' => 'Water', 'priceMinorUnits' => 65, 'quantity' => 10, 'capacity' => 10],
    ['selector' => 'JUICE', 'name' => 'Juice', 'priceMinorUnits' => 100, 'quantity' => 10, 'capacity' => 10],
    ['selector' => 'SODA', 'name' => 'Soda', 'priceMinorUnits' => 150, 'quantity' => 10, 'capacity' => 10],
];

return [
    // The coin set of the challenge: 1 is accepted but never given as change.
    'default' => [
        'denominations' => [
            ['minorUnits' => 5, 'dispensable' => true],
            ['minorUnits' => 10, 'dispensable' => true],
            ['minorUnits' => 25, 'dispensable' => true],
            ['minorUnits' => 100, 'dispensable' => false],
        ],
        'slots' => $catalogue,
        'coinTubes' => [
            ['minorUnits' => 5, 'count' => 10, 'capacity' => 50],
            ['minorUnits' => 10, 'count' => 10, 'capacity' => 50],
            ['minorUnits' => 25, 'count' => 10, 'capacity' => 50],
        ],
        'maximumBalanceMinorUnits' => 500,
    ],
    // The same machine with Euro coins, to show the coin set is configuration (BR-02).
    'euro' => [
        'denominations' => array_map(
            static fn(int $minorUnits): array => ['minorUnits' => $minorUnits, 'dispensable' => true],
            [5, 10, 20, 50, 100, 200],
        ),
        'slots' => $catalogue,
        'coinTubes' => array_map(
            static fn(int $minorUnits): array => ['minorUnits' => $minorUnits, 'count' => 10, 'capacity' => 50],
            [5, 10, 20, 50, 100, 200],
        ),
        'maximumBalanceMinorUnits' => 500,
    ],
];
