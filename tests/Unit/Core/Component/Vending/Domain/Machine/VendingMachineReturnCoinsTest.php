<?php

declare(strict_types=1);

namespace App\Tests\Unit\Core\Component\Vending\Domain\Machine;

use App\Core\Component\Vending\Domain\Event\CoinsReturned;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[Group('BR-06')]
final class VendingMachineReturnCoinsTest extends TestCase
{
    #[Group('AC-02')]
    public function test_it_returns_exactly_the_inserted_coins_and_clears_the_balance(): void
    {
        $machine = VendingMachineMother::installed();
        VendingMachineMother::insertCoins($machine, 10, 10);

        $machine->returnCoins();

        self::assertTrue($machine->balance()->isZero());
        self::assertEquals(
            [new CoinsReturned($machine->id(), VendingMachineMother::coins(10, 10))],
            $machine->pullDomainEvents(),
        );
    }

    #[Group('AC-09')]
    public function test_it_also_returns_coins_that_are_never_dispensed_as_change(): void
    {
        $machine = VendingMachineMother::installed();
        VendingMachineMother::insertCoins($machine, 100, 25);

        $machine->returnCoins();

        self::assertEquals(
            [new CoinsReturned($machine->id(), VendingMachineMother::coins(100, 25))],
            $machine->pullDomainEvents(),
        );
    }

    #[Group('AC-12')]
    public function test_with_an_empty_balance_nothing_is_returned(): void
    {
        $machine = VendingMachineMother::installed();

        $machine->returnCoins();

        self::assertSame([], $machine->pullDomainEvents());
    }

    public function test_returning_coins_leaves_the_tubes_and_the_cash_box_untouched(): void
    {
        $machine = VendingMachineMother::installed();
        $tubesBefore = $machine->coinTubes()->availableCoins();
        VendingMachineMother::insertCoins($machine, 25);

        $machine->returnCoins();

        self::assertTrue($machine->coinTubes()->availableCoins()->equals($tubesBefore));
        self::assertTrue($machine->cashBox()->coins()->isEmpty());
    }
}
