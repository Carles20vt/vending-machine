<?php

declare(strict_types=1);

namespace App\Core\Component\Vending\Domain\Machine;

use App\Core\Component\Vending\Domain\Exception\CannotFindMachine;
use App\Core\Component\Vending\Domain\Exception\CannotLoadMachine;
use App\Core\Component\Vending\Domain\Exception\CannotSaveMachine;

/**
 * The collection of machines. It owns the version (BR-22). On `save`:
 * - a machine at version 0 is new, and its id must not be stored yet;
 * - otherwise its id must be stored, and the version it was loaded at must
 *   equal the stored one;
 * - the state is stored at the next version.
 * Every `get` returns a fresh instance rebuilt with `reconstitute`.
 */
interface VendingMachineRepository
{
    /**
     * @throws CannotFindMachine
     * @throws CannotLoadMachine when the stored state cannot be read back
     */
    public function get(MachineId $machineId): VendingMachine;

    /**
     * @throws CannotSaveMachine
     * @throws CannotFindMachine when a loaded machine's id is no longer stored
     * @throws CannotLoadMachine when the stored state needed to check the version cannot be read back
     */
    public function save(VendingMachine $machine): void;
}
