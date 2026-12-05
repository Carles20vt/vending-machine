<?php

declare(strict_types=1);

namespace App\Tests\Integration\Infrastructure\Persistence;

use App\Core\Component\Vending\Domain\Cash\CashBox;
use App\Core\Component\Vending\Domain\Change\FewestCoinsChangeMaker;
use App\Core\Component\Vending\Domain\Coin\Coin;
use App\Core\Component\Vending\Domain\Coin\CoinCollection;
use App\Core\Component\Vending\Domain\Exception\CannotFindMachine;
use App\Core\Component\Vending\Domain\Exception\CannotSaveMachine;
use App\Core\Component\Vending\Domain\Machine\MachineId;
use App\Core\Component\Vending\Domain\Machine\VendingMachine;
use App\Core\Component\Vending\Domain\Machine\VendingMachineRepository;
use App\Core\Component\Vending\Domain\Money\Money;
use App\Core\Component\Vending\Domain\Product\Selector;
use App\Tests\Unit\Core\Component\Vending\Domain\Machine\VendingMachineMother;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * The behaviour every VendingMachineRepository adapter must share (BR-22).
 * Each adapter's test extends it, provides a fresh, empty repository and
 * carries the BR-22 group (PHPUnit does not inherit class-level groups yet).
 */
abstract class VendingMachineRepositoryContract extends TestCase
{
    private VendingMachineRepository $repository;

    abstract protected function emptyRepository(): VendingMachineRepository;

    protected function setUp(): void
    {
        $this->repository = $this->emptyRepository();
    }

    public function test_an_unknown_machine_cannot_be_found(): void
    {
        $this->expectExceptionObject(CannotFindMachine::becauseItDoesNotExist(MachineId::fromString('machine-9')));

        $this->repository->get(MachineId::fromString('machine-9'));
    }

    public function test_a_new_machine_is_stored_at_version_one(): void
    {
        $this->repository->save(VendingMachineMother::installed());

        $machine = $this->repository->get(MachineId::fromString('machine-1'));

        self::assertSame(1, $machine->version());
        $installed = VendingMachineMother::installed();
        self::assertTrue($machine->coinTubes()->availableCoins()->equals($installed->coinTubes()->availableCoins()));
        self::assertEquals($installed->inventory(), $machine->inventory());
        self::assertEquals($installed->coinSet(), $machine->coinSet());
        self::assertTrue($machine->maximumBalance()->equals($installed->maximumBalance()));
    }

    public function test_a_new_machine_cannot_reuse_a_stored_id(): void
    {
        $this->repository->save(VendingMachineMother::installed());

        $this->expectExceptionObject(CannotSaveMachine::becauseItAlreadyExists(MachineId::fromString('machine-1')));

        $this->repository->save(VendingMachineMother::installed());
    }

    public function test_saving_a_loaded_machine_stores_its_changes_at_the_next_version(): void
    {
        $this->repository->save(VendingMachineMother::installed());
        $machine = $this->repository->get(MachineId::fromString('machine-1'));
        $machine->insertCoin(Coin::ofMinorUnits(25));

        $this->repository->save($machine);

        $reloaded = $this->repository->get(MachineId::fromString('machine-1'));
        self::assertSame(2, $reloaded->version());
        self::assertTrue($reloaded->balance()->equals(Money::ofMinorUnits(25)));
    }

    #[Group('AC-15')]
    public function test_a_machine_loaded_before_another_save_is_rejected(): void
    {
        $this->repository->save(VendingMachineMother::installed());
        $first = $this->repository->get(MachineId::fromString('machine-1'));
        $second = $this->repository->get(MachineId::fromString('machine-1'));
        $first->insertCoin(Coin::ofMinorUnits(25));
        $second->insertCoin(Coin::ofMinorUnits(10));
        $this->repository->save($first);

        $this->expectExceptionObject(CannotSaveMachine::becauseItWasModifiedConcurrently(MachineId::fromString('machine-1'), 1, 2));

        $this->repository->save($second);
    }

    public function test_every_load_is_a_fresh_instance_without_events(): void
    {
        $machine = VendingMachineMother::installed();
        $machine->insertCoin(Coin::ofMinorUnits(25));
        $this->repository->save($machine);

        $loaded = $this->repository->get(MachineId::fromString('machine-1'));
        $loaded->insertCoin(Coin::ofMinorUnits(10));

        self::assertNotSame($machine, $loaded);
        self::assertSame([], $this->repository->get(MachineId::fromString('machine-1'))->pullDomainEvents());
        self::assertTrue($this->repository->get(MachineId::fromString('machine-1'))->balance()->equals(Money::ofMinorUnits(25)));
    }

    public function test_a_loaded_machine_whose_id_is_not_stored_cannot_be_saved(): void
    {
        $machineFromElsewhere = VendingMachine::reconstitute(
            MachineId::fromString('machine-7'),
            VendingMachineMother::challengeCoinSet(),
            VendingMachineMother::inventory(['WATER' => 1]),
            VendingMachineMother::coinTubes([25 => 0, 10 => 0, 5 => 0]),
            CashBox::empty(),
            CoinCollection::empty(),
            Money::ofMinorUnits(500),
            7,
        );

        $this->expectExceptionObject(CannotFindMachine::becauseItDoesNotExist(MachineId::fromString('machine-7')));

        $this->repository->save($machineFromElsewhere);
    }

    public function test_the_whole_state_survives_a_round_trip(): void
    {
        $this->repository->save(VendingMachineMother::installed());
        $machine = $this->repository->get(MachineId::fromString('machine-1'));
        $machine->insertCoin(Coin::ofMinorUnits(100));
        $machine->selectProduct(Selector::fromCode('WATER'), new FewestCoinsChangeMaker());
        $machine->insertCoin(Coin::ofMinorUnits(25));
        $this->repository->save($machine);

        $reloaded = $this->repository->get(MachineId::fromString('machine-1'));

        self::assertEquals($machine->inventory(), $reloaded->inventory());
        self::assertTrue($machine->coinTubes()->availableCoins()->equals($reloaded->coinTubes()->availableCoins()));
        self::assertTrue($machine->cashBox()->coins()->equals($reloaded->cashBox()->coins()));
        self::assertTrue($machine->insertedCoins()->equals($reloaded->insertedCoins()));
        self::assertEquals($machine->coinSet(), $reloaded->coinSet());
    }
}
