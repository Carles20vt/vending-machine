<?php

declare(strict_types=1);

namespace App\Tests\Unit\Core\Component\Vending\Domain\Machine;

use App\Core\Component\Vending\Domain\Cash\CashBox;
use App\Core\Component\Vending\Domain\Cash\CoinTubes;
use App\Core\Component\Vending\Domain\Coin\Coin;
use App\Core\Component\Vending\Domain\Coin\CoinCollection;
use App\Core\Component\Vending\Domain\Exception\CannotReconstituteMachine;
use App\Core\Component\Vending\Domain\Machine\MachineId;
use App\Core\Component\Vending\Domain\Machine\VendingMachine;
use App\Core\Component\Vending\Domain\Money\Money;
use PHPUnit\Framework\TestCase;

/**
 * Every machine is loaded through reconstitute (VM-3), so stored state is
 * checked against the same invariants as a new installation, plus the ones
 * only a running machine has: inserted coins, balance and version.
 */
final class VendingMachineReconstituteTest extends TestCase
{
    public function test_a_coin_that_is_never_dispensed_cannot_have_a_tube(): void
    {
        $this->expectExceptionObject(CannotReconstituteMachine::becauseCoinIsNotDispensable(Coin::ofMinorUnits(100)));

        $this->reconstitute(coinTubes: VendingMachineMother::coinTubes([100 => 5, 25 => 0, 10 => 0, 5 => 0]));
    }

    public function test_every_dispensable_coin_needs_a_tube(): void
    {
        $this->expectExceptionObject(CannotReconstituteMachine::becauseCoinHasNoTube(Coin::ofMinorUnits(5)));

        $this->reconstitute(coinTubes: VendingMachineMother::coinTubes([25 => 0, 10 => 0]));
    }

    public function test_the_maximum_balance_must_be_positive(): void
    {
        $this->expectExceptionObject(CannotReconstituteMachine::becauseMaximumBalanceIsNotPositive());

        $this->reconstitute(maximumBalance: 0);
    }

    public function test_inserted_coins_must_belong_to_the_coin_set(): void
    {
        $this->expectExceptionObject(CannotReconstituteMachine::becauseInsertedCoinIsNotAccepted(Coin::ofMinorUnits(200)));

        $this->reconstitute(insertedCoins: VendingMachineMother::coins(25, 200));
    }

    public function test_the_balance_cannot_exceed_the_maximum(): void
    {
        $this->expectExceptionObject(CannotReconstituteMachine::becauseBalanceExceedsMaximum(Money::ofMinorUnits(200), Money::ofMinorUnits(100)));

        $this->reconstitute(insertedCoins: VendingMachineMother::coins(100, 100), maximumBalance: 100);
    }

    public function test_the_version_cannot_be_negative(): void
    {
        $this->expectExceptionObject(CannotReconstituteMachine::becauseVersionIsNegative(-1));

        $this->reconstitute(version: -1);
    }

    public function test_a_consistent_state_is_restored(): void
    {
        $machine = $this->reconstitute(insertedCoins: VendingMachineMother::coins(100, 25), version: 2);

        self::assertTrue($machine->balance()->equals(Money::ofMinorUnits(125)));
        self::assertSame(2, $machine->version());
    }

    private function reconstitute(
        ?CoinTubes $coinTubes = null,
        ?CoinCollection $insertedCoins = null,
        int $maximumBalance = 500,
        int $version = 0,
    ): VendingMachine {
        return VendingMachine::reconstitute(
            MachineId::fromString('machine-1'),
            VendingMachineMother::challengeCoinSet(),
            VendingMachineMother::inventory(['WATER' => 1]),
            $coinTubes ?? VendingMachineMother::coinTubes([25 => 0, 10 => 0, 5 => 0]),
            CashBox::empty(),
            $insertedCoins ?? CoinCollection::empty(),
            Money::ofMinorUnits($maximumBalance),
            $version,
        );
    }
}
