<?php

declare(strict_types=1);

namespace App\Tests\Unit\Core\Component\Vending\Domain\Machine;

use App\Core\Component\Vending\Domain\Cash\CashBox;
use App\Core\Component\Vending\Domain\Cash\CoinTubes;
use App\Core\Component\Vending\Domain\Coin\Coin;
use App\Core\Component\Vending\Domain\Event\CoinInserted;
use App\Core\Component\Vending\Domain\Exception\CannotInsertCoin;
use App\Core\Component\Vending\Domain\Exception\CannotInstallMachine;
use App\Core\Component\Vending\Domain\Machine\MachineId;
use App\Core\Component\Vending\Domain\Machine\VendingMachine;
use App\Core\Component\Vending\Domain\Money\Money;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

final class VendingMachineInstallTest extends TestCase
{
    /**
     * Domain side of BR-21: the machine starts from the state it is given.
     * The presets that feed it (config/machines.php) are proven by the acceptance scenarios.
     */
    #[Group('BR-21')]
    public function test_a_new_machine_starts_with_no_balance_an_empty_cash_box_and_version_zero(): void
    {
        $machine = VendingMachineMother::installed();

        self::assertTrue($machine->balance()->isZero());
        self::assertTrue($machine->cashBox()->coins()->isEmpty());
        self::assertSame(0, $machine->version());
        self::assertSame('machine-1', $machine->id()->toString());
    }

    public function test_every_dispensable_coin_needs_a_tube(): void
    {
        $this->expectExceptionObject(CannotInstallMachine::becauseCoinHasNoTube(Coin::ofMinorUnits(5)));

        $this->install(VendingMachineMother::coinTubes([25 => 0, 10 => 0]));
    }

    public function test_a_coin_that_cannot_be_dispensed_has_no_tube(): void
    {
        $this->expectExceptionObject(CannotInstallMachine::becauseCoinIsNotDispensable(Coin::ofMinorUnits(100)));

        $this->install(VendingMachineMother::coinTubes([100 => 0, 25 => 0, 10 => 0, 5 => 0]));
    }

    public function test_the_maximum_balance_must_be_positive(): void
    {
        $this->expectExceptionObject(CannotInstallMachine::becauseMaximumBalanceIsNotPositive());

        $this->install(VendingMachineMother::coinTubes([25 => 0, 10 => 0, 5 => 0]), Money::zero());
    }

    public function test_reconstituting_restores_the_whole_state_without_recording_events(): void
    {
        $machine = VendingMachine::reconstitute(
            MachineId::fromString('machine-1'),
            VendingMachineMother::challengeCoinSet(),
            VendingMachineMother::inventory(['WATER' => 3]),
            VendingMachineMother::coinTubes([25 => 1, 10 => 2, 5 => 3]),
            CashBox::holding(VendingMachineMother::coins(100)),
            VendingMachineMother::coins(25, 25),
            Money::ofMinorUnits(500),
            7,
        );

        self::assertSame(7, $machine->version());
        self::assertTrue($machine->balance()->equals(Money::ofMinorUnits(50)));
        self::assertTrue($machine->cashBox()->coins()->equals(VendingMachineMother::coins(100)));
        self::assertSame([], $machine->pullDomainEvents());
    }

    #[Group('BR-05')]
    public function test_each_accepted_coin_adds_to_the_balance(): void
    {
        $machine = VendingMachineMother::installed();

        $machine->insertCoin(Coin::ofMinorUnits(100));
        $machine->insertCoin(Coin::ofMinorUnits(25));

        self::assertTrue($machine->balance()->equals(Money::ofMinorUnits(125)));
        self::assertTrue($machine->insertedCoins()->equals(VendingMachineMother::coins(100, 25)));
        self::assertEquals(
            [
                new CoinInserted($machine->id(), Coin::ofMinorUnits(100), Money::ofMinorUnits(100)),
                new CoinInserted($machine->id(), Coin::ofMinorUnits(25), Money::ofMinorUnits(125)),
            ],
            $machine->pullDomainEvents(),
        );
    }

    #[Group('BR-02')]
    #[Group('AC-11')]
    public function test_a_coin_outside_the_coin_set_is_rejected_and_the_state_does_not_change(): void
    {
        $machine = VendingMachineMother::installed();
        VendingMachineMother::insertCoins($machine, 10);

        try {
            $machine->insertCoin(Coin::ofMinorUnits(1));
            self::fail('The coin should have been rejected.');
        } catch (CannotInsertCoin $refusal) {
            self::assertSame('COIN_DENOMINATION_IS_NOT_ACCEPTED', $refusal->errorCode());
        }

        self::assertTrue($machine->balance()->equals(Money::ofMinorUnits(10)));
        self::assertSame([], $machine->pullDomainEvents());
    }

    #[Group('BR-16')]
    #[Group('AC-17')]
    public function test_a_coin_that_would_exceed_the_maximum_balance_is_rejected(): void
    {
        $machine = VendingMachineMother::installed(maximumBalance: 500);
        VendingMachineMother::insertCoins($machine, 100, 100, 100, 100, 25, 25);

        $this->expectExceptionObject(CannotInsertCoin::becauseMaximumBalanceWouldBeExceeded(
            Money::ofMinorUnits(450),
            Money::ofMinorUnits(500),
            Coin::ofMinorUnits(100),
        ));

        try {
            $machine->insertCoin(Coin::ofMinorUnits(100));
        } finally {
            self::assertTrue($machine->balance()->equals(Money::ofMinorUnits(450)));
        }
    }

    private function install(CoinTubes $coinTubes, ?Money $maximumBalance = null): VendingMachine
    {
        return VendingMachine::install(
            MachineId::fromString('machine-1'),
            VendingMachineMother::challengeCoinSet(),
            VendingMachineMother::inventory(['WATER' => 10]),
            $coinTubes,
            $maximumBalance ?? Money::ofMinorUnits(500),
        );
    }
}
