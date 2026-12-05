<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Dbal;

use App\Core\Component\Vending\Domain\Exception\CannotFindMachine;
use App\Core\Component\Vending\Domain\Exception\CannotLoadMachine;
use App\Core\Component\Vending\Domain\Exception\CannotSaveMachine;
use App\Core\Component\Vending\Domain\Exception\VendingMachineException;
use App\Core\Component\Vending\Domain\Machine\MachineId;
use App\Core\Component\Vending\Domain\Machine\SaveRefusal;
use App\Core\Component\Vending\Domain\Machine\VendingMachine;
use App\Core\Component\Vending\Domain\Machine\VendingMachineRepository;
use App\Infrastructure\Persistence\MachineStateDocument;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Exception as DatabaseFailure;
use Doctrine\DBAL\Tools\DsnParser;
use JsonException;
use PDO;
use UnexpectedValueException;

/**
 * One row per machine in a relational database, through Doctrine DBAL:
 * `vending_machines (id, version, state)`, the state as a JSON document and the
 * version in its own column.
 *
 * Each save is one autocommit statement that checks the version itself, so no
 * lock is held between reading and writing:
 * - a new machine: `INSERT … ON CONFLICT (id) DO NOTHING`;
 * - a loaded one: `UPDATE … WHERE id = ? AND version = ?`.
 * When no row changes, the stored version is read to name the refusal.
 *
 * The connection opens on first use, inside the adapter, so a database that
 * cannot be reached is a named storage failure, never an uncaught driver
 * exception. On SQLite the file's directory is created first, and a writer
 * waits at most the busy timeout for another writer's lock.
 */
final class DbalVendingMachineRepository implements VendingMachineRepository
{
    private ?Connection $connection = null;

    /**
     * @param string $databaseUrl for example `pdo-sqlite:////app/var/state/vending.sqlite`
     */
    public function __construct(
        private readonly string $databaseUrl,
        private readonly int $busyTimeoutSeconds = 5,
    ) {}

    public function get(MachineId $machineId): VendingMachine
    {
        try {
            $row = $this->connection()->fetchAssociative('SELECT version, state FROM vending_machines WHERE id = ?', [$machineId->toString()]);
        } catch (DatabaseFailure $problem) {
            throw CannotLoadMachine::becauseStorageIsUnavailable($machineId, $problem->getMessage());
        }
        if (false === $row) {
            throw CannotFindMachine::becauseItDoesNotExist($machineId);
        }

        try {
            $machine = self::machineFrom($row);
        } catch (JsonException|UnexpectedValueException|VendingMachineException $problem) {
            throw CannotLoadMachine::becauseStoredStateIsUnreadable($machineId, $problem->getMessage());
        }
        if (!$machine->id()->equals($machineId)) {
            throw CannotLoadMachine::becauseStoredStateIsUnreadable($machineId, 'the row holds another machine\'s state');
        }

        return $machine;
    }

    public function save(VendingMachine $machine): void
    {
        try {
            $refusal = $this->refusalAfterWriting($machine);
        } catch (DatabaseFailure $problem) {
            throw CannotSaveMachine::becauseStorageIsUnavailable($machine->id(), $problem->getMessage());
        } catch (UnexpectedValueException $problem) {
            throw CannotLoadMachine::becauseStoredStateIsUnreadable($machine->id(), $problem->getMessage());
        }
        if (null !== $refusal) {
            throw $refusal;
        }
    }

    /**
     * Writes the machine; when no row changed, names the refusal from the
     * version stored now.
     *
     * @throws DatabaseFailure|UnexpectedValueException|CannotSaveMachine
     */
    private function refusalAfterWriting(VendingMachine $machine): CannotSaveMachine|CannotFindMachine|null
    {
        if (1 === $this->write($machine)) {
            return null;
        }
        $storedVersion = $this->storedVersionOf($machine->id());

        // No rule applies only if the row changed again between the write and
        // the read (deleted, or saved back to the same version): still a
        // concurrent change, reported against 0 when the id is no longer stored.
        return SaveRefusal::for($machine, $storedVersion)
            ?? CannotSaveMachine::becauseItWasModifiedConcurrently($machine->id(), $machine->version(), $storedVersion ?? 0);
    }

    /**
     * @param array<string, mixed> $row
     *
     * @throws JsonException|UnexpectedValueException|VendingMachineException
     */
    private static function machineFrom(array $row): VendingMachine
    {
        $version = $row['version'] ?? null;
        $state = $row['state'] ?? null;
        if (!is_int($version)) {
            throw new UnexpectedValueException('the version is not an integer');
        }
        if (!is_string($state)) {
            throw new UnexpectedValueException('the state is not text');
        }
        $document = json_decode($state, true, 64, JSON_THROW_ON_ERROR);
        if (!is_array($document)) {
            throw new UnexpectedValueException('the state is not an object');
        }

        return MachineStateDocument::machineAtVersion($document, $version);
    }

    /**
     * @throws DatabaseFailure|CannotSaveMachine
     */
    private function write(VendingMachine $machine): int
    {
        try {
            $state = json_encode(MachineStateDocument::stateOf($machine), JSON_THROW_ON_ERROR);
        } catch (JsonException $problem) {
            throw CannotSaveMachine::becauseStorageIsUnavailable($machine->id(), 'the state cannot be encoded: ' . $problem->getMessage());
        }
        $isNew = 0 === $machine->version();

        return (int) match (true) {
            $isNew => $this->connection()->executeStatement(
                'INSERT INTO vending_machines (id, version, state) VALUES (?, 1, ?) ON CONFLICT (id) DO NOTHING',
                [$machine->id()->toString(), $state],
            ),
            default => $this->connection()->executeStatement(
                'UPDATE vending_machines SET version = version + 1, state = ? WHERE id = ? AND version = ?',
                [$state, $machine->id()->toString(), $machine->version()],
            ),
        };
    }

    /**
     * @throws DatabaseFailure|UnexpectedValueException
     */
    private function storedVersionOf(MachineId $machineId): ?int
    {
        $version = $this->connection()->fetchOne('SELECT version FROM vending_machines WHERE id = ?', [$machineId->toString()]);

        $isNotStored = false === $version;
        $isAnInteger = is_int($version);

        return match (true) {
            $isNotStored => null,
            $isAnInteger => $version,
            default => throw new UnexpectedValueException('the stored version is not an integer'),
        };
    }

    /**
     * @throws DatabaseFailure
     */
    private function connection(): Connection
    {
        if (null !== $this->connection) {
            return $this->connection;
        }
        $parameters = new DsnParser(['pdo-sqlite' => 'pdo_sqlite'])->parse($this->databaseUrl);
        $parameters['driverOptions'] = [PDO::ATTR_TIMEOUT => $this->busyTimeoutSeconds];
        $sqliteFile = $parameters['path'] ?? null;
        if (is_string($sqliteFile)) {
            // Silenced: if the directory cannot be created, opening the file
            // fails next and that failure is the one reported.
            @mkdir(dirname($sqliteFile), 0o775, true);
        }
        $connection = DriverManager::getConnection($parameters);
        $connection->executeStatement(
            'CREATE TABLE IF NOT EXISTS vending_machines (id VARCHAR(64) NOT NULL PRIMARY KEY, version INTEGER NOT NULL, state TEXT NOT NULL)',
        );

        return $this->connection = $connection;
    }
}
