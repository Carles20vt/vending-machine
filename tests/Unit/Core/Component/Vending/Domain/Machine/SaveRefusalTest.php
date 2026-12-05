<?php

declare(strict_types=1);

namespace App\Tests\Unit\Core\Component\Vending\Domain\Machine;

use App\Core\Component\Vending\Domain\Exception\CannotFindMachine;
use App\Core\Component\Vending\Domain\Exception\CannotSaveMachine;
use App\Core\Component\Vending\Domain\Machine\SaveRefusal;
use App\Core\Component\Vending\Domain\Machine\VendingMachine;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[Group('BR-22')]
final class SaveRefusalTest extends TestCase
{
    public function test_a_new_machine_whose_id_is_not_stored_can_be_saved(): void
    {
        self::assertNull(SaveRefusal::for(VendingMachineMother::installed(), null));
    }

    public function test_a_new_machine_whose_id_is_already_stored_is_refused(): void
    {
        $machine = VendingMachineMother::installed();

        self::assertEquals(CannotSaveMachine::becauseItAlreadyExists($machine->id()), SaveRefusal::for($machine, 3));
    }

    public function test_a_loaded_machine_whose_id_is_no_longer_stored_is_refused(): void
    {
        $machine = self::loadedAtVersion(2);

        self::assertEquals(CannotFindMachine::becauseItDoesNotExist($machine->id()), SaveRefusal::for($machine, null));
    }

    public function test_a_loaded_machine_at_the_stored_version_can_be_saved(): void
    {
        self::assertNull(SaveRefusal::for(self::loadedAtVersion(2), 2));
    }

    public function test_a_loaded_machine_behind_the_stored_version_is_refused(): void
    {
        $machine = self::loadedAtVersion(2);

        self::assertEquals(CannotSaveMachine::becauseItWasModifiedConcurrently($machine->id(), 2, 3), SaveRefusal::for($machine, 3));
    }

    public function test_a_loaded_machine_ahead_of_the_stored_version_is_refused(): void
    {
        $machine = self::loadedAtVersion(3);

        self::assertEquals(CannotSaveMachine::becauseItWasModifiedConcurrently($machine->id(), 3, 2), SaveRefusal::for($machine, 2));
    }

    private static function loadedAtVersion(int $version): VendingMachine
    {
        $installed = VendingMachineMother::installed();

        return VendingMachine::reconstitute(
            $installed->id(),
            $installed->coinSet(),
            $installed->inventory(),
            $installed->coinTubes(),
            $installed->cashBox(),
            $installed->insertedCoins(),
            $installed->maximumBalance(),
            $version,
        );
    }
}
