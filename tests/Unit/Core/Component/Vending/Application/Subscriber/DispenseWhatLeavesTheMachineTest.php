<?php

declare(strict_types=1);

namespace App\Tests\Unit\Core\Component\Vending\Application\Subscriber;

use App\Core\Component\Vending\Application\Subscriber\DispenseWhatLeavesTheMachine;
use App\Core\Component\Vending\Domain\Coin\CoinCollection;
use App\Core\Component\Vending\Domain\Event\CoinsReturned;
use App\Core\Component\Vending\Domain\Event\MachineServiced;
use App\Core\Component\Vending\Domain\Event\ProductVended;
use App\Core\Component\Vending\Domain\Machine\MachineId;
use App\Core\Component\Vending\Domain\Money\Money;
use App\Core\Component\Vending\Domain\Product\Selector;
use App\Tests\Double\DispenserSpy;
use App\Tests\Unit\Core\Component\Vending\Domain\Machine\VendingMachineMother;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

final class DispenseWhatLeavesTheMachineTest extends TestCase
{
    private DispenserSpy $dispenser;
    private DispenseWhatLeavesTheMachine $subscriber;

    protected function setUp(): void
    {
        $this->dispenser = new DispenserSpy();
        $this->subscriber = new DispenseWhatLeavesTheMachine($this->dispenser);
    }

    #[Group('BR-15')]
    public function test_a_sale_dispenses_the_product_then_the_change_from_the_most_valuable_coin(): void
    {
        $this->subscriber->onProductVended(new ProductVended(
            MachineId::fromString('machine-1'),
            Selector::fromCode('WATER'),
            Money::ofMinorUnits(65),
            VendingMachineMother::coins(10, 25, 5, 25),
        ));

        self::assertSame(['product WATER', 'coin 25', 'coin 25', 'coin 10', 'coin 5'], $this->dispenser->handedOut());
    }

    #[Group('BR-06')]
    public function test_returned_coins_are_dispensed(): void
    {
        $this->subscriber->onCoinsReturned(new CoinsReturned(MachineId::fromString('machine-1'), VendingMachineMother::coins(10, 100)));

        self::assertSame(['coin 100', 'coin 10'], $this->dispenser->handedOut());
    }

    #[Group('BR-20')]
    public function test_the_collected_cash_is_handed_over(): void
    {
        $this->subscriber->onMachineServiced(new MachineServiced(MachineId::fromString('machine-1'), VendingMachineMother::coins(100, 25)));

        self::assertSame(['collected cash 125'], $this->dispenser->handedOut());
    }

    public function test_a_sale_without_change_dispenses_only_the_product(): void
    {
        $this->subscriber->onProductVended(new ProductVended(
            MachineId::fromString('machine-1'),
            Selector::fromCode('SODA'),
            Money::ofMinorUnits(150),
            CoinCollection::empty(),
        ));

        self::assertSame(['product SODA'], $this->dispenser->handedOut());
    }
}
