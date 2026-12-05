<?php

declare(strict_types=1);

namespace App\Tests\Integration\Infrastructure\Persistence\Dbal;

use App\Core\Component\Vending\Domain\Exception\CannotFindMachine;
use App\Core\Component\Vending\Domain\Exception\CannotLoadMachine;
use App\Core\Component\Vending\Domain\Exception\CannotSaveMachine;
use App\Core\Component\Vending\Domain\Machine\MachineId;
use App\Core\Component\Vending\Domain\Machine\VendingMachine;
use App\Core\Component\Vending\Domain\Machine\VendingMachineRepository;
use App\Core\Component\Vending\Domain\Money\Money;
use App\Core\Component\Vending\Domain\Product\Inventory;
use App\Core\Component\Vending\Domain\Product\Product;
use App\Core\Component\Vending\Domain\Product\Selector;
use App\Core\Component\Vending\Domain\Product\Slot;
use App\Infrastructure\Persistence\Dbal\DbalVendingMachineRepository;
use App\Infrastructure\Persistence\MachineStateDocument;
use App\Tests\Integration\Infrastructure\Persistence\VendingMachineRepositoryContract;
use App\Tests\Unit\Core\Component\Vending\Domain\Machine\VendingMachineMother;
use PDO;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * The relational adapter on an SQLite file: the repository contract, plus
 * what only a shared database can show (a held lock, two processes).
 */
#[Group('BR-22')]
final class DbalVendingMachineRepositoryTest extends VendingMachineRepositoryContract
{
    private string $stateDirectory;

    protected function setUp(): void
    {
        $this->stateDirectory = sys_get_temp_dir() . '/vending-' . bin2hex(random_bytes(6));
        parent::setUp();
    }

    protected function tearDown(): void
    {
        $files = glob($this->stateDirectory . '/*');
        foreach (false === $files ? [] : $files as $file) {
            unlink($file);
        }
        if (is_dir($this->stateDirectory)) {
            rmdir($this->stateDirectory);
        }
    }

    protected function emptyRepository(): VendingMachineRepository
    {
        return new DbalVendingMachineRepository($this->databaseUrl());
    }

    public function test_a_save_that_waits_longer_than_the_busy_timeout_is_reported_and_reads_still_work(): void
    {
        $this->emptyRepository()->save(VendingMachineMother::installed());
        $repository = new DbalVendingMachineRepository($this->databaseUrl(), busyTimeoutSeconds: 1);
        $machine = $repository->get(MachineId::fromString('machine-1'));
        $otherWriter = new PDO('sqlite:' . $this->databaseFile());
        $otherWriter->exec('BEGIN IMMEDIATE');
        $startedAt = 0.0;

        try {
            self::assertSame(1, $repository->get(MachineId::fromString('machine-1'))->version());
            $startedAt = microtime(true);
            $repository->save($machine);
            self::fail('The save should wait for the lock and give up.');
        } catch (CannotSaveMachine $failure) {
            self::assertSame('STORAGE_IS_UNAVAILABLE', $failure->errorCode());
            self::assertStringContainsString('database is locked', $failure->getMessage());
            $waited = microtime(true) - $startedAt;
            self::assertGreaterThanOrEqual(0.9, $waited, 'The save waits for the lock before it gives up.');
            self::assertLessThan(3.0, $waited, 'The save waits the busy timeout, not the driver default.');
        } finally {
            $otherWriter->exec('ROLLBACK');
        }
    }

    public function test_a_database_that_cannot_be_opened_is_unavailable_storage_for_both_reads_and_saves(): void
    {
        touch($this->stateDirectory . '-file');
        $repository = new DbalVendingMachineRepository('pdo-sqlite:///' . $this->stateDirectory . '-file/vending.sqlite');

        try {
            foreach ([static fn() => $repository->get(MachineId::fromString('machine-1')), static fn() => $repository->save(VendingMachineMother::installed())] as $operation) {
                try {
                    $operation();
                    self::fail('The operation should report the storage as unavailable.');
                } catch (CannotLoadMachine|CannotSaveMachine $failure) {
                    self::assertSame('STORAGE_IS_UNAVAILABLE', $failure->errorCode());
                }
            }
        } finally {
            unlink($this->stateDirectory . '-file');
        }
    }

    public function test_a_state_that_cannot_be_encoded_is_reported_and_stores_nothing(): void
    {
        $machine = VendingMachine::install(
            MachineId::fromString('machine-1'),
            VendingMachineMother::challengeCoinSet(),
            Inventory::of(Slot::holding(Selector::fromCode('WATER'), Product::named("Agua \xB1", Money::ofMinorUnits(65)), 1, 10)),
            VendingMachineMother::coinTubes([25 => 0, 10 => 0, 5 => 0]),
            Money::ofMinorUnits(500),
        );

        try {
            $this->emptyRepository()->save($machine);
            self::fail('A product name that is not UTF-8 was expected to be refused by the store.');
        } catch (CannotSaveMachine $failure) {
            self::assertSame('STORAGE_IS_UNAVAILABLE', $failure->errorCode());
            self::assertStringContainsString('the state cannot be encoded', (string) $failure->context()['reason']);
        }
        $this->expectExceptionObject(CannotFindMachine::becauseItDoesNotExist(MachineId::fromString('machine-1')));
        $this->emptyRepository()->get(MachineId::fromString('machine-1'));
    }

    /**
     * @return iterable<string, array{string, int|string, string, string}>
     */
    public static function unreadableRows(): iterable
    {
        yield 'state is not JSON' => ['machine-1', 1, '{not json', 'Syntax error'];
        yield 'state is not an object' => ['machine-1', 1, '"text"', 'the state is not an object'];
        yield 'state misses a field' => ['machine-1', 1, '{"machineId": "machine-1"}', '"denominations" must be a list.'];
        yield 'version is not an integer' => ['machine-1', 'one', '{}', 'the version is not an integer'];
        yield 'state of another machine' => ['machine-2', 1, '', "the row holds another machine's state"];
    }

    #[DataProvider('unreadableRows')]
    public function test_an_unreadable_row_is_reported_as_an_unreadable_state(string $stateOf, int|string $version, string $state, string $reason): void
    {
        $this->emptyRepository()->save(VendingMachineMother::installed());
        $database = new PDO('sqlite:' . $this->databaseFile());
        $statement = $database->prepare('UPDATE vending_machines SET version = ?, state = ?');
        $statement->execute([$version, '' === $state ? self::stateOfAnotherMachine($stateOf) : $state]);

        try {
            $this->emptyRepository()->get(MachineId::fromString('machine-1'));
            self::fail('The row was expected to be unreadable.');
        } catch (CannotLoadMachine $failure) {
            self::assertSame('STORED_STATE_IS_UNREADABLE', $failure->errorCode());
            self::assertStringContainsString($reason, (string) $failure->context()['reason']);
        }
    }

    public function test_a_stored_version_that_is_not_an_integer_is_an_unreadable_state_on_save_too(): void
    {
        $this->emptyRepository()->save(VendingMachineMother::installed());
        $loaded = $this->emptyRepository()->get(MachineId::fromString('machine-1'));
        new PDO('sqlite:' . $this->databaseFile())->exec("UPDATE vending_machines SET version = 'one'");

        try {
            $this->emptyRepository()->save($loaded);
            self::fail('The stored version was expected to be unreadable.');
        } catch (CannotLoadMachine $failure) {
            self::assertSame('STORED_STATE_IS_UNREADABLE', $failure->errorCode());
            self::assertStringContainsString('the stored version is not an integer', (string) $failure->context()['reason']);
        }
    }

    #[Group('AC-15')]
    public function test_two_processes_saving_the_same_machine_lose_no_update(): void
    {
        $this->emptyRepository()->save(VendingMachineMother::installed());
        $coinsPerProcess = 40;

        $processes = [];
        for ($process = 0; $process < 2; ++$process) {
            $processes[] = proc_open(
                [PHP_BINARY, dirname(__DIR__) . '/insert-coins-concurrently.php', 'database', $this->databaseUrl(), (string) $coinsPerProcess],
                [],
                $pipes,
            );
        }
        foreach ($processes as $process) {
            self::assertIsResource($process);
            self::assertSame(0, proc_close($process));
        }

        $machine = $this->emptyRepository()->get(MachineId::fromString('machine-1'));
        self::assertSame(2 * $coinsPerProcess * 5, $machine->balance()->minorUnits());
        self::assertSame(1 + 2 * $coinsPerProcess, $machine->version());
    }

    private static function stateOfAnotherMachine(string $machineId): string
    {
        $machine = VendingMachine::install(
            MachineId::fromString($machineId),
            VendingMachineMother::challengeCoinSet(),
            VendingMachineMother::inventory(['WATER' => 1]),
            VendingMachineMother::coinTubes([25 => 0, 10 => 0, 5 => 0]),
            Money::ofMinorUnits(500),
        );

        return json_encode(MachineStateDocument::stateOf($machine), JSON_THROW_ON_ERROR);
    }

    private function databaseUrl(): string
    {
        return 'pdo-sqlite:///' . $this->databaseFile();
    }

    private function databaseFile(): string
    {
        return $this->stateDirectory . '/vending.sqlite';
    }
}
