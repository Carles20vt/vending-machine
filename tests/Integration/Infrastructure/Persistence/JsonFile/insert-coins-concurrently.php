<?php

declare(strict_types=1);

/*
 * A separate process that inserts coins into one stored machine, retrying on a
 * concurrency conflict like a client would. Used to prove that two processes
 * cannot lose each other's updates.
 *
 * Usage: php insert-coins-concurrently.php <state directory> <coins to insert>
 */

use App\Core\Component\Vending\Domain\Coin\Coin;
use App\Core\Component\Vending\Domain\Exception\CannotSaveMachine;
use App\Core\Component\Vending\Domain\Machine\MachineId;
use App\Infrastructure\Persistence\JsonFile\JsonFileVendingMachineRepository;

require dirname(__DIR__, 5) . '/vendor/autoload.php';

$repository = new JsonFileVendingMachineRepository($argv[1]);
$coinsToInsert = (int) $argv[2];

for ($inserted = 0; $inserted < $coinsToInsert;) {
    $machine = $repository->get(MachineId::fromString('machine-1'));
    $machine->insertCoin(Coin::ofMinorUnits(5));

    try {
        $repository->save($machine);
        ++$inserted;
    } catch (CannotSaveMachine) {
        // Another process saved first: load the new version and try again.
    }
}
