<?php

declare(strict_types=1);

namespace App\Core\Component\Vending\Domain\Machine;

use App\Core\Component\Vending\Domain\Exception\CannotFindMachine;
use App\Core\Component\Vending\Domain\Exception\CannotSaveMachine;

/**
 * The collection of machines. It owns the version (BR-22): `save` compares the
 * version the machine was loaded at with the stored one, rejects a mismatch
 * and stores the next version. Adapters arrive in VM-3.
 */
interface VendingMachineRepository
{
    /**
     * @throws CannotFindMachine
     */
    public function get(MachineId $machineId): VendingMachine;

    /**
     * @throws CannotSaveMachine
     */
    public function save(VendingMachine $machine): void;
}
