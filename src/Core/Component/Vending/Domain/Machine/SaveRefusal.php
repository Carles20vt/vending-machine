<?php

declare(strict_types=1);

namespace App\Core\Component\Vending\Domain\Machine;

use App\Core\Component\Vending\Domain\Exception\CannotFindMachine;
use App\Core\Component\Vending\Domain\Exception\CannotSaveMachine;

/**
 * The version rule of `VendingMachineRepository::save` (BR-22), written once
 * for every adapter: given the version stored under the machine's id (null
 * when the id is not stored), the refusal to throw, or null when the machine
 * can be saved. Adapters read the stored version their own way; a store that
 * checks the version in its write statement asks the rule only to name the
 * refusal after the write changed nothing.
 */
final class SaveRefusal
{
    public static function for(VendingMachine $machine, ?int $storedVersion): CannotSaveMachine|CannotFindMachine|null
    {
        $isNewButAlreadyStored = 0 === $machine->version() && null !== $storedVersion;
        $isKnownButMissing = 0 !== $machine->version() && null === $storedVersion;
        $wasModifiedSinceLoaded = null !== $storedVersion && $storedVersion !== $machine->version();

        return match (true) {
            $isNewButAlreadyStored => CannotSaveMachine::becauseItAlreadyExists($machine->id()),
            $isKnownButMissing => CannotFindMachine::becauseItDoesNotExist($machine->id()),
            $wasModifiedSinceLoaded => CannotSaveMachine::becauseItWasModifiedConcurrently($machine->id(), $machine->version(), $storedVersion),
            default => null,
        };
    }
}
