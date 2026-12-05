<?php

declare(strict_types=1);

namespace App\Tests\Integration\Infrastructure\Persistence\Dbal;

use App\Core\Component\Vending\Domain\Exception\CannotLoadMachine;
use App\Core\Component\Vending\Domain\Exception\CannotSaveMachine;
use App\Core\Component\Vending\Domain\Machine\MachineId;
use App\Core\Component\Vending\Domain\Machine\VendingMachineRepository;
use App\Infrastructure\Persistence\Dbal\DbalVendingMachineRepository;
use App\Tests\Integration\Infrastructure\Persistence\VendingMachineRepositoryContract;
use App\Tests\Unit\Core\Component\Vending\Domain\Machine\VendingMachineMother;
use PDO;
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

        try {
            self::assertSame(1, $repository->get(MachineId::fromString('machine-1'))->version());
            $startedAt = microtime(true);
            $repository->save($machine);
            self::fail('The save should wait for the lock and give up.');
        } catch (CannotSaveMachine $failure) {
            self::assertSame('STORAGE_IS_UNAVAILABLE', $failure->errorCode());
            self::assertStringContainsString('database is locked', $failure->getMessage());
            self::assertLessThan(3.0, microtime(true) - $startedAt, 'The save waits the busy timeout, not the driver default.');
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
                    self::assertStringContainsString('unable to open database file', $failure->getMessage());
                }
            }
        } finally {
            unlink($this->stateDirectory . '-file');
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

    private function databaseUrl(): string
    {
        return 'pdo-sqlite:///' . $this->databaseFile();
    }

    private function databaseFile(): string
    {
        return $this->stateDirectory . '/vending.sqlite';
    }
}
