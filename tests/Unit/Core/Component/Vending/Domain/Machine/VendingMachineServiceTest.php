<?php

declare(strict_types=1);

namespace App\Tests\Unit\Core\Component\Vending\Domain\Machine;

use App\Core\Component\Vending\Domain\Cash\CashBox;
use App\Core\Component\Vending\Domain\Coin\Coin;
use App\Core\Component\Vending\Domain\Event\MachineServiced;
use App\Core\Component\Vending\Domain\Exception\CannotServiceMachine;
use App\Core\Component\Vending\Domain\Machine\MachineId;
use App\Core\Component\Vending\Domain\Machine\ServiceInstructions;
use App\Core\Component\Vending\Domain\Machine\VendingMachine;
use App\Core\Component\Vending\Domain\Money\Money;
use App\Core\Component\Vending\Domain\Product\Selector;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[Group('BR-19')]
final class VendingMachineServiceTest extends TestCase
{
    #[Group('BR-20')]
    #[Group('AC-10')]
    public function test_service_sets_the_counts_empties_the_cash_box_and_keeps_the_balance(): void
    {
        $machine = $this->machineWithCoinsInTheCashBox();

        $machine->service(ServiceInstructions::none()
            ->withUnits(Selector::fromCode('WATER'), 8)
            ->withUnits(Selector::fromCode('JUICE'), 0)
            ->withCoins(Coin::ofMinorUnits(25), 20)
            ->withCoins(Coin::ofMinorUnits(5), 0));

        self::assertSame(8, $this->unitsOf($machine, 'WATER'));
        self::assertSame(0, $this->unitsOf($machine, 'JUICE'));
        self::assertSame(20, $machine->coinTubes()->findTubeFor(Coin::ofMinorUnits(25))?->count());
        self::assertSame(0, $machine->coinTubes()->findTubeFor(Coin::ofMinorUnits(5))?->count());
        self::assertTrue($machine->cashBox()->coins()->isEmpty());
        self::assertTrue($machine->balance()->equals(Money::ofMinorUnits(10)));
        self::assertEquals(
            [new MachineServiced(MachineId::fromString('machine-1'), VendingMachineMother::coins(100, 100, 25))],
            $machine->pullDomainEvents(),
        );
    }

    public function test_slots_and_tubes_not_mentioned_keep_their_counts(): void
    {
        $machine = VendingMachineMother::installed();

        $machine->service(ServiceInstructions::none()->withUnits(Selector::fromCode('WATER'), 1));

        self::assertSame(10, $this->unitsOf($machine, 'SODA'));
        self::assertSame(10, $machine->coinTubes()->findTubeFor(Coin::ofMinorUnits(10))?->count());
    }

    #[Group('BR-17')]
    #[Group('AC-19')]
    public function test_units_above_the_slot_capacity_are_refused_and_nothing_changes(): void
    {
        $this->assertServiceIsRefusedWithoutChanges(
            ServiceInstructions::none()
                ->withCoins(Coin::ofMinorUnits(25), 1)
                ->withUnits(Selector::fromCode('WATER'), VendingMachineMother::SLOT_CAPACITY + 1),
            CannotServiceMachine::becauseUnitsExceedSlotCapacity(Selector::fromCode('WATER'), 11, 10),
        );
    }

    #[Group('BR-18')]
    public function test_coins_above_the_tube_capacity_are_refused_and_nothing_changes(): void
    {
        $this->assertServiceIsRefusedWithoutChanges(
            ServiceInstructions::none()
                ->withUnits(Selector::fromCode('WATER'), 1)
                ->withCoins(Coin::ofMinorUnits(10), VendingMachineMother::TUBE_CAPACITY + 1),
            CannotServiceMachine::becauseCoinsExceedTubeCapacity(Coin::ofMinorUnits(10), 51, 50),
        );
    }

    public function test_an_unknown_selector_is_refused(): void
    {
        $this->assertServiceIsRefusedWithoutChanges(
            ServiceInstructions::none()->withUnits(Selector::fromCode('COFFEE'), 1),
            CannotServiceMachine::becauseSelectorIsUnknown(Selector::fromCode('COFFEE')),
        );
    }

    public function test_a_coin_without_a_tube_is_refused(): void
    {
        $this->assertServiceIsRefusedWithoutChanges(
            ServiceInstructions::none()->withCoins(Coin::ofMinorUnits(100), 1),
            CannotServiceMachine::becauseCoinHasNoTube(Coin::ofMinorUnits(100)),
        );
    }

    private function machineWithCoinsInTheCashBox(): VendingMachine
    {
        return VendingMachine::reconstitute(
            MachineId::fromString('machine-1'),
            VendingMachineMother::challengeCoinSet(),
            VendingMachineMother::inventory(['WATER' => 2, 'JUICE' => 5, 'SODA' => 10]),
            VendingMachineMother::coinTubes([25 => 3, 10 => 3, 5 => 3]),
            CashBox::holding(VendingMachineMother::coins(100, 100, 25)),
            VendingMachineMother::coins(10),
            Money::ofMinorUnits(500),
            4,
        );
    }

    private function unitsOf(VendingMachine $machine, string $selectorCode): ?int
    {
        return $machine->inventory()->findSlotFor(Selector::fromCode($selectorCode))?->quantity();
    }

    private function assertServiceIsRefusedWithoutChanges(
        ServiceInstructions $instructions,
        CannotServiceMachine $expectedRefusal,
    ): void {
        $machine = $this->machineWithCoinsInTheCashBox();
        $machineBefore = clone $machine;

        try {
            $machine->service($instructions);
            self::fail('The service was expected to be refused.');
        } catch (CannotServiceMachine $refusal) {
            self::assertSame($expectedRefusal->errorCode(), $refusal->errorCode());
            self::assertSame($expectedRefusal->context(), $refusal->context());
        }

        self::assertEquals($machineBefore, $machine);
        self::assertSame([], $machine->pullDomainEvents());
    }
}
