<?php

declare(strict_types=1);

namespace App\Tests\Unit\Core\Component\Vending\Domain\Machine;

use App\Core\Component\Vending\Domain\Change\ChangeMaker;
use App\Core\Component\Vending\Domain\Change\FewestCoinsChangeMaker;
use App\Core\Component\Vending\Domain\Coin\Coin;
use App\Core\Component\Vending\Domain\Coin\CoinCollection;
use App\Core\Component\Vending\Domain\Event\ProductVended;
use App\Core\Component\Vending\Domain\Exception\CannotSellProduct;
use App\Core\Component\Vending\Domain\Machine\MachineId;
use App\Core\Component\Vending\Domain\Machine\VendingMachine;
use App\Core\Component\Vending\Domain\Money\Money;
use App\Core\Component\Vending\Domain\Product\Selector;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[Group('BR-14')]
final class VendingMachineSaleTest extends TestCase
{
    #[Group('AC-01')]
    public function test_an_exact_payment_vends_the_product_without_change(): void
    {
        $machine = VendingMachineMother::installed();
        VendingMachineMother::insertCoins($machine, 100, 25, 25);

        $this->buy($machine, 'SODA');

        self::assertEquals([$this->productVended('SODA', 150)], $machine->pullDomainEvents());
        self::assertSame(12, $this->coinsInTube($machine, 25));
        self::assertTrue($machine->cashBox()->coins()->equals(VendingMachineMother::coins(100)));
    }

    #[Group('BR-10')]
    #[Group('AC-03')]
    #[Group('AC-13')]
    public function test_a_sale_with_change_settles_stock_tubes_cash_box_and_balance(): void
    {
        $machine = VendingMachineMother::installed();
        VendingMachineMother::insertCoins($machine, 100);

        $this->buy($machine, 'WATER');

        self::assertEquals([$this->productVended('WATER', 65, 25, 10)], $machine->pullDomainEvents());
        self::assertSame(9, $machine->inventory()->findSlotFor(Selector::fromCode('WATER'))?->quantity());
        self::assertSame(9, $this->coinsInTube($machine, 25));
        self::assertSame(9, $this->coinsInTube($machine, 10));
        self::assertSame(10, $this->coinsInTube($machine, 5));
        self::assertTrue($machine->cashBox()->coins()->equals(VendingMachineMother::coins(100)));
        self::assertTrue($machine->balance()->isZero());
    }

    #[Group('BR-08')]
    public function test_the_last_unit_is_sold_and_the_next_selection_is_refused_as_sold_out(): void
    {
        $machine = VendingMachineMother::installed(unitsBySelector: ['WATER' => 1, 'JUICE' => 10, 'SODA' => 10]);
        VendingMachineMother::insertCoins($machine, 25, 25, 10, 5);

        $this->buy($machine, 'WATER');

        self::assertEquals([$this->productVended('WATER', 65)], $machine->pullDomainEvents());
        self::assertSame(0, $machine->inventory()->findSlotFor(Selector::fromCode('WATER'))?->quantity());
        VendingMachineMother::insertCoins($machine, 100);
        $this->expectExceptionObject(CannotSellProduct::becauseProductIsSoldOut(Selector::fromCode('WATER')));

        $this->buy($machine, 'WATER');
    }

    #[Group('BR-11')]
    #[Group('AC-08')]
    public function test_an_inserted_coin_can_be_given_back_as_change(): void
    {
        $machine = VendingMachineMother::installed(coinsInTubesByMinorUnits: [25 => 0, 10 => 0, 5 => 0]);
        VendingMachineMother::insertCoins($machine, 100, 10);

        $this->buy($machine, 'JUICE');

        self::assertEquals([$this->productVended('JUICE', 100, 10)], $machine->pullDomainEvents());
        self::assertSame(0, $this->coinsInTube($machine, 10));
        self::assertTrue($machine->cashBox()->coins()->equals(VendingMachineMother::coins(100)));
    }

    #[Group('BR-11')]
    public function test_change_is_netted_per_denomination_between_inserted_coins_and_tubes(): void
    {
        $machine = VendingMachineMother::installed(coinsInTubesByMinorUnits: [25 => 0, 10 => 1, 5 => 0]);
        VendingMachineMother::insertCoins($machine, 25, 25, 25, 25);

        $this->buy($machine, 'WATER');

        self::assertEquals([$this->productVended('WATER', 65, 25, 10)], $machine->pullDomainEvents());
        self::assertSame(3, $this->coinsInTube($machine, 25));
        self::assertSame(0, $this->coinsInTube($machine, 10));
        self::assertTrue($machine->cashBox()->coins()->isEmpty());
    }

    #[Group('BR-18')]
    #[Group('AC-18')]
    public function test_kept_coins_that_do_not_fit_in_their_tube_go_to_the_cash_box(): void
    {
        $machine = VendingMachineMother::installed(coinsInTubesByMinorUnits: [25 => VendingMachineMother::TUBE_CAPACITY, 10 => 10, 5 => 10]);
        VendingMachineMother::insertCoins($machine, 25, 25, 25);

        $this->buy($machine, 'WATER');

        self::assertEquals([$this->productVended('WATER', 65, 10)], $machine->pullDomainEvents());
        self::assertSame(VendingMachineMother::TUBE_CAPACITY, $this->coinsInTube($machine, 25));
        self::assertTrue($machine->cashBox()->coins()->equals(VendingMachineMother::coins(25, 25, 25)));
    }

    #[Group('BR-15')]
    public function test_change_is_dispensed_in_descending_order_of_value(): void
    {
        $machine = VendingMachineMother::installed();
        VendingMachineMother::insertCoins($machine, 100, 100);

        $this->buy($machine, 'WATER');

        $sale = $machine->pullDomainEvents()[0];
        self::assertInstanceOf(ProductVended::class, $sale);
        self::assertSame(
            [25, 25, 25, 25, 25, 10],
            array_map(static fn(Coin $coin): int => $coin->minorUnits(), $sale->change->inDescendingValue()),
        );
    }

    #[Group('AC-16')]
    public function test_a_machine_with_the_euro_coin_set_sells_with_change(): void
    {
        $machine = VendingMachine::install(
            MachineId::fromString('euro-machine'),
            VendingMachineMother::euroCoinSet(),
            VendingMachineMother::inventory(['WATER' => 10]),
            VendingMachineMother::coinTubes([200 => 5, 100 => 5, 50 => 5, 20 => 5, 10 => 5, 5 => 5]),
            Money::ofMinorUnits(500),
        );
        VendingMachineMother::insertCoins($machine, 50, 20);

        $machine->selectProduct(Selector::fromCode('WATER'), new FewestCoinsChangeMaker());

        self::assertEquals(
            [new ProductVended(MachineId::fromString('euro-machine'), Selector::fromCode('WATER'), Money::ofMinorUnits(65), VendingMachineMother::coins(5))],
            $machine->pullDomainEvents(),
        );
        self::assertSame(6, $machine->coinTubes()->findTubeFor(Coin::ofMinorUnits(50))?->count());
    }

    public function test_a_proposed_change_that_does_not_add_up_is_refused(): void
    {
        $machine = VendingMachineMother::installed();
        VendingMachineMother::insertCoins($machine, 100);

        $this->assertProposedChangeIsRefused($machine, VendingMachineMother::coins(25));
    }

    public function test_a_proposed_change_with_unavailable_coins_is_refused(): void
    {
        $machine = VendingMachineMother::installed(coinsInTubesByMinorUnits: [25 => 10, 10 => 10, 5 => 0]);
        VendingMachineMother::insertCoins($machine, 100);

        $this->assertProposedChangeIsRefused($machine, VendingMachineMother::coins(5, 5, 5, 5, 5, 5, 5));
    }

    private function buy(VendingMachine $machine, string $selectorCode): void
    {
        $machine->selectProduct(Selector::fromCode($selectorCode), new FewestCoinsChangeMaker());
    }

    private function productVended(string $selectorCode, int $price, int ...$change): ProductVended
    {
        return new ProductVended(
            MachineId::fromString('machine-1'),
            Selector::fromCode($selectorCode),
            Money::ofMinorUnits($price),
            VendingMachineMother::coins(...$change),
        );
    }

    private function coinsInTube(VendingMachine $machine, int $minorUnits): ?int
    {
        return $machine->coinTubes()->findTubeFor(Coin::ofMinorUnits($minorUnits))?->count();
    }

    private function assertProposedChangeIsRefused(VendingMachine $machine, CoinCollection $proposedChange): void
    {
        $machineBefore = clone $machine;
        $changeMaker = new readonly class ($proposedChange) implements ChangeMaker {
            public function __construct(private CoinCollection $proposedChange) {}

            public function makeChangeFor(Money $amount, CoinCollection $availableCoins): CoinCollection
            {
                return $this->proposedChange;
            }
        };

        try {
            $machine->selectProduct(Selector::fromCode('WATER'), $changeMaker);
            self::fail('The proposed change was expected to be refused.');
        } catch (CannotSellProduct $refusal) {
            self::assertSame('PROPOSED_CHANGE_IS_INVALID', $refusal->errorCode());
        }

        self::assertEquals($machineBefore, $machine);
        self::assertSame([], $machine->pullDomainEvents());
    }
}
