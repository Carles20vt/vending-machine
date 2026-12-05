<?php

declare(strict_types=1);

/*
 * A separate process that inserts coins into one stored machine, retrying on a
 * concurrency conflict like a client would. Used to prove that two processes
 * cannot lose each other's updates. Only a concurrency conflict is retried:
 * any other refusal (a locked database, for one) ends the process with a
 * failure, so the test cannot pass by hiding it.
 *
 * Usage: php insert-coins-concurrently.php <json|database> <state directory or database URL> <coins to insert>
 */

use App\Core\Component\Vending\Domain\Coin\Coin;
use App\Core\Component\Vending\Domain\Exception\CannotSaveMachine;
use App\Core\Component\Vending\Domain\Machine\MachineId;
use App\Infrastructure\Persistence\Dbal\DbalVendingMachineRepository;
use App\Infrastructure\Persistence\JsonFile\JsonFileVendingMachineRepository;

require dirname(__DIR__, 4) . '/vendor/autoload.php';

$repository = 'database' === $argv[1]
    ? new DbalVendingMachineRepository($argv[2])
    : new JsonFileVendingMachineRepository($argv[2]);
$coinsToInsert = (int) $argv[3];

for ($inserted = 0; $inserted < $coinsToInsert;) {
    $machine = $repository->get(MachineId::fromString('machine-1'));
    $machine->insertCoin(Coin::ofMinorUnits(5));

    try {
        $repository->save($machine);
        ++$inserted;
    } catch (CannotSaveMachine $refusal) {
        if ('MACHINE_WAS_MODIFIED_CONCURRENTLY' !== $refusal->errorCode()) {
            fwrite(STDERR, $refusal->getMessage() . "\n");

            exit(1);
        }
        // Another process saved first: load the new version and try again.
    }
}
