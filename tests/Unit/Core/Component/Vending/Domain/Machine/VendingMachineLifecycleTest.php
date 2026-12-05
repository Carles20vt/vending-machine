<?php

declare(strict_types=1);

namespace App\Tests\Unit\Core\Component\Vending\Domain\Machine;

use App\Core\Component\Vending\Domain\Change\FewestCoinsChangeMaker;
use App\Core\Component\Vending\Domain\Coin\Coin;
use App\Core\Component\Vending\Domain\Event\CoinInserted;
use App\Core\Component\Vending\Domain\Event\CoinsReturned;
use App\Core\Component\Vending\Domain\Event\MachineServiced;
use App\Core\Component\Vending\Domain\Event\ProductVended;
use App\Core\Component\Vending\Domain\Machine\ServiceInstructions;
use App\Core\Component\Vending\Domain\Product\Selector;
use App\Core\SharedKernel\DomainEvent;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

final class VendingMachineLifecycleTest extends TestCase
{
    public function test_every_operation_records_its_event_in_the_order_it_happened(): void
    {
        $machine = VendingMachineMother::installed();

        $machine->insertCoin(Coin::ofMinorUnits(100));
        $machine->selectProduct(Selector::fromCode('WATER'), new FewestCoinsChangeMaker());
        $machine->insertCoin(Coin::ofMinorUnits(10));
        $machine->returnCoins();
        $machine->service(ServiceInstructions::none());

        self::assertSame(
            [CoinInserted::class, ProductVended::class, CoinInserted::class, CoinsReturned::class, MachineServiced::class],
            array_map(static fn(DomainEvent $event): string => $event::class, $machine->pullDomainEvents()),
        );
        self::assertSame([], $machine->pullDomainEvents());
    }

    /**
     * Domain side of BR-22. The repository compares and advances the version (AC-15).
     */
    #[Group('BR-22')]
    public function test_commands_keep_the_version_the_machine_was_loaded_at(): void
    {
        $machine = VendingMachineMother::installed();

        $machine->insertCoin(Coin::ofMinorUnits(100));
        $machine->selectProduct(Selector::fromCode('WATER'), new FewestCoinsChangeMaker());
        $machine->service(ServiceInstructions::none());

        self::assertSame(0, $machine->version());
    }
}
