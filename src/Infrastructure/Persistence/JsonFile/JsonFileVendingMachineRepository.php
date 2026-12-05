<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\JsonFile;

use App\Core\Component\Vending\Domain\Exception\CannotFindMachine;
use App\Core\Component\Vending\Domain\Exception\CannotLoadMachine;
use App\Core\Component\Vending\Domain\Exception\CannotSaveMachine;
use App\Core\Component\Vending\Domain\Exception\VendingMachineException;
use App\Core\Component\Vending\Domain\Machine\MachineId;
use App\Core\Component\Vending\Domain\Machine\VendingMachine;
use App\Core\Component\Vending\Domain\Machine\VendingMachineRepository;
use JsonException;
use UnexpectedValueException;

/**
 * One JSON file per machine, so the state survives between console runs.
 *
 * Saving is serialised by an exclusive lock on a separate `<id>.lock` file,
 * which is never renamed: locking the data file itself would be lost when the
 * new version is renamed over it. Under the lock the stored version is read,
 * the repository rules are applied, and the new state is written to a
 * temporary file and renamed into place, so a reader never sees half a file.
 */
final readonly class JsonFileVendingMachineRepository implements VendingMachineRepository
{
    public function __construct(private string $stateDirectory) {}

    public function get(MachineId $machineId): VendingMachine
    {
        $file = $this->stateFileOf($machineId);
        if (!is_file($file)) {
            throw CannotFindMachine::becauseItDoesNotExist($machineId);
        }
        error_clear_last();
        $contents = @file_get_contents($file);
        if (false === $contents) {
            throw CannotLoadMachine::becauseStoredStateIsUnreadable($machineId, self::becauseOfLastError('the file cannot be read'));
        }

        try {
            $document = json_decode($contents, true, 64, JSON_THROW_ON_ERROR);
            if (!is_array($document)) {
                throw new UnexpectedValueException('the document is not an object');
            }
            $machine = MachineStateDocument::machineFrom($document);
        } catch (JsonException|UnexpectedValueException|VendingMachineException $problem) {
            throw CannotLoadMachine::becauseStoredStateIsUnreadable($machineId, $problem->getMessage());
        }
        if (!$machine->id()->equals($machineId)) {
            throw CannotLoadMachine::becauseStoredStateIsUnreadable($machineId, 'the file belongs to another machine');
        }

        return $machine;
    }

    public function save(VendingMachine $machine): void
    {
        $machineId = $machine->id();
        $this->ensureStateDirectoryExists($machineId);
        error_clear_last();
        $lock = @fopen($this->stateDirectory . '/' . $machineId->toString() . '.lock', 'c');
        if (false === $lock) {
            throw CannotSaveMachine::becauseStorageIsUnavailable($machineId, self::becauseOfLastError('the lock file cannot be opened'));
        }

        try {
            if (!flock($lock, LOCK_EX)) {
                throw CannotSaveMachine::becauseStorageIsUnavailable($machineId, 'the lock cannot be taken');
            }
            $this->assertMachineCanBeSaved($machine);
            $this->writeAtomically($machineId, MachineStateDocument::of($machine, $machine->version() + 1));
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    /**
     * The same rules as every repository (VendingMachineRepository): version 0
     * is a new machine, any other must match the stored version.
     *
     * @throws CannotFindMachine|CannotLoadMachine|CannotSaveMachine
     */
    private function assertMachineCanBeSaved(VendingMachine $machine): void
    {
        $storedVersion = is_file($this->stateFileOf($machine->id())) ? $this->get($machine->id())->version() : null;
        $isNewButAlreadyStored = 0 === $machine->version() && null !== $storedVersion;
        $isKnownButMissing = 0 !== $machine->version() && null === $storedVersion;
        $wasModifiedSinceLoaded = null !== $storedVersion && $storedVersion !== $machine->version();
        if ($isNewButAlreadyStored) {
            throw CannotSaveMachine::becauseItAlreadyExists($machine->id());
        }
        if ($isKnownButMissing) {
            throw CannotFindMachine::becauseItDoesNotExist($machine->id());
        }
        if ($wasModifiedSinceLoaded) {
            throw CannotSaveMachine::becauseItWasModifiedConcurrently($machine->id(), $machine->version(), $storedVersion);
        }
    }

    /**
     * Called under the exclusive lock, so one writer at a time owns the
     * temporary file and a fixed name is enough.
     *
     * @param array<string, mixed> $document
     *
     * @throws CannotSaveMachine
     */
    private function writeAtomically(MachineId $machineId, array $document): void
    {
        $temporaryFile = $this->stateFileOf($machineId) . '.tmp';
        $json = self::encoded($machineId, $document);
        error_clear_last();
        if (false === @file_put_contents($temporaryFile, $json . "\n")) {
            $reason = self::becauseOfLastError('the state cannot be written');
            @unlink($temporaryFile);

            throw CannotSaveMachine::becauseStorageIsUnavailable($machineId, $reason);
        }
        if (!@rename($temporaryFile, $this->stateFileOf($machineId))) {
            $reason = self::becauseOfLastError('the state cannot be put in place');
            @unlink($temporaryFile);

            throw CannotSaveMachine::becauseStorageIsUnavailable($machineId, $reason);
        }
    }

    /**
     * @param array<string, mixed> $document
     *
     * @throws CannotSaveMachine
     */
    private static function encoded(MachineId $machineId, array $document): string
    {
        try {
            return json_encode($document, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR);
        } catch (JsonException $problem) {
            throw CannotSaveMachine::becauseStorageIsUnavailable($machineId, 'the state cannot be encoded: ' . $problem->getMessage());
        }
    }

    /**
     * @throws CannotSaveMachine
     */
    private function ensureStateDirectoryExists(MachineId $machineId): void
    {
        error_clear_last();
        // Another process may create it between the check and mkdir: look again.
        $directoryExists = is_dir($this->stateDirectory) || @mkdir($this->stateDirectory, 0o775, true) || is_dir($this->stateDirectory);
        if (!$directoryExists) {
            throw CannotSaveMachine::becauseStorageIsUnavailable($machineId, self::becauseOfLastError(sprintf('the directory %s cannot be created', $this->stateDirectory)));
        }
    }

    private function stateFileOf(MachineId $machineId): string
    {
        return $this->stateDirectory . '/' . $machineId->toString() . '.json';
    }

    /**
     * File functions are silenced with @ so that no PHP warning leaks out; the
     * warning they raised is kept as the cause in the named exception instead.
     */
    private static function becauseOfLastError(string $what): string
    {
        $lastError = error_get_last();

        return null === $lastError ? $what : $what . ': ' . $lastError['message'];
    }
}
