<?php

declare(strict_types=1);

namespace App\Tests\Unit\Core\Component\Vending\Domain\Machine;

use App\Core\Component\Vending\Domain\Cash\CashBox;
use App\Core\Component\Vending\Domain\Change\FewestCoinsChangeMaker;
use App\Core\Component\Vending\Domain\Coin\CoinCollection;
use App\Core\Component\Vending\Domain\Exception\CannotSellProduct;
use App\Core\Component\Vending\Domain\Machine\MachineId;
use App\Core\Component\Vending\Domain\Machine\VendingMachine;
use App\Core\Component\Vending\Domain\Money\Money;
use App\Core\Component\Vending\Domain\Product\Selector;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Every refusal leaves the whole machine untouched (BR-14) and records no event.
 * Refusal order (AR-13): unknown selector, sold out, insufficient funds, exact change.
 */
#[Group('BR-14')]
final class VendingMachineSaleRefusalTest extends TestCase
{
    public function test_an_unknown_selector_is_refused(): void
    {
        $machine = VendingMachineMother::installed();
        VendingMachineMother::insertCoins($machine, 100);

        $this->assertSaleIsRefusedWithoutChanges(
            $machine,
            'COFFEE',
            CannotSellProduct::becauseSelectorIsUnknown(Selector::fromCode('COFFEE')),
        );
    }

    #[Group('BR-08')]
    #[Group('AC-04')]
    public function test_a_sold_out_product_is_refused_and_the_balance_is_kept(): void
    {
        $machine = VendingMachineMother::installed(unitsBySelector: ['WATER' => 10, 'JUICE' => 0, 'SODA' => 10]);
        VendingMachineMother::insertCoins($machine, 100);

        $this->assertSaleIsRefusedWithoutChanges(
            $machine,
            'JUICE',
            CannotSellProduct::becauseProductIsSoldOut(Selector::fromCode('JUICE')),
        );
        self::assertTrue($machine->balance()->equals(Money::ofMinorUnits(100)));
    }

    #[Group('BR-09')]
    #[Group('AC-05')]
    public function test_insufficient_funds_are_refused_and_the_balance_is_kept(): void
    {
        $machine = VendingMachineMother::installed();
        VendingMachineMother::insertCoins($machine, 25, 25);

        $this->assertSaleIsRefusedWithoutChanges(
            $machine,
            'WATER',
            CannotSellProduct::becauseFundsAreInsufficient(Money::ofMinorUnits(50), Money::ofMinorUnits(65)),
        );
        self::assertTrue($machine->balance()->equals(Money::ofMinorUnits(50)));
    }

    #[Group('BR-13')]
    #[Group('AC-06')]
    public function test_a_sale_without_exact_change_is_refused_and_nothing_is_vended(): void
    {
        $machine = VendingMachineMother::installed(coinsInTubesByMinorUnits: [25 => 1, 10 => 0, 5 => 0]);
        VendingMachineMother::insertCoins($machine, 100);

        $this->assertSaleIsRefusedWithoutChanges(
            $machine,
            'WATER',
            CannotSellProduct::becauseExactChangeIsUnavailable(Money::ofMinorUnits(35)),
        );
        self::assertSame(10, $machine->inventory()->findSlotFor(Selector::fromCode('WATER'))?->quantity());
        self::assertTrue($machine->balance()->equals(Money::ofMinorUnits(100)));
    }

    #[Group('BR-11')]
    #[Group('AC-20')]
    public function test_coins_in_the_cash_box_are_never_used_as_change(): void
    {
        $machine = VendingMachine::reconstitute(
            MachineId::fromString('machine-1'),
            VendingMachineMother::challengeCoinSet(),
            VendingMachineMother::inventory(['WATER' => 10]),
            VendingMachineMother::coinTubes([25 => 0, 10 => 0, 5 => 0]),
            CashBox::holding(VendingMachineMother::coins(25, 10)),
            VendingMachineMother::coins(100),
            Money::ofMinorUnits(500),
            3,
        );

        $this->assertSaleIsRefusedWithoutChanges(
            $machine,
            'WATER',
            CannotSellProduct::becauseExactChangeIsUnavailable(Money::ofMinorUnits(35)),
        );
    }

    public function test_sold_out_is_reported_before_insufficient_funds(): void
    {
        $machine = VendingMachineMother::installed(unitsBySelector: ['SODA' => 0]);
        VendingMachineMother::insertCoins($machine, 25);

        $this->assertSaleIsRefusedWithoutChanges(
            $machine,
            'SODA',
            CannotSellProduct::becauseProductIsSoldOut(Selector::fromCode('SODA')),
        );
    }

    public function test_insufficient_funds_are_reported_before_missing_change(): void
    {
        $machine = VendingMachineMother::installed(coinsInTubesByMinorUnits: [25 => 0, 10 => 0, 5 => 0]);

        $this->assertSaleIsRefusedWithoutChanges(
            $machine,
            'WATER',
            CannotSellProduct::becauseFundsAreInsufficient(Money::zero(), Money::ofMinorUnits(65)),
        );
        self::assertTrue($machine->insertedCoins()->equals(CoinCollection::empty()));
    }

    private function assertSaleIsRefusedWithoutChanges(
        VendingMachine $machine,
        string $selectorCode,
        CannotSellProduct $expectedRefusal,
    ): void {
        $machineBefore = clone $machine;

        try {
            $machine->selectProduct(Selector::fromCode($selectorCode), new FewestCoinsChangeMaker());
            self::fail('The sale was expected to be refused.');
        } catch (CannotSellProduct $refusal) {
            self::assertSame($expectedRefusal->errorCode(), $refusal->errorCode());
            self::assertSame($expectedRefusal->context(), $refusal->context());
            self::assertSame($expectedRefusal->getMessage(), $refusal->getMessage());
        }

        self::assertEquals($machineBefore, $machine);
        self::assertSame([], $machine->pullDomainEvents());
    }
}
