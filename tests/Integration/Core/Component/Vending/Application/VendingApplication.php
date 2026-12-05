<?php

declare(strict_types=1);

namespace App\Tests\Integration\Core\Component\Vending\Application;

use App\Core\Component\Vending\Application\Command\InsertCoin;
use App\Core\Component\Vending\Application\Command\InsertCoinHandler;
use App\Core\Component\Vending\Application\Command\InstallMachine;
use App\Core\Component\Vending\Application\Command\InstallMachineHandler;
use App\Core\Component\Vending\Application\Command\ReturnCoins;
use App\Core\Component\Vending\Application\Command\ReturnCoinsHandler;
use App\Core\Component\Vending\Application\Command\SelectProduct;
use App\Core\Component\Vending\Application\Command\SelectProductHandler;
use App\Core\Component\Vending\Application\Command\ServiceMachine;
use App\Core\Component\Vending\Application\Command\ServiceMachineHandler;
use App\Core\Component\Vending\Application\Query\GetMachineStatus;
use App\Core\Component\Vending\Application\Query\GetMachineStatusHandler;
use App\Core\Component\Vending\Application\Subscriber\DispenseWhatLeavesTheMachine;
use App\Core\Component\Vending\Domain\Change\FewestCoinsChangeMaker;
use App\Core\Component\Vending\Domain\Event\CoinsReturned;
use App\Core\Component\Vending\Domain\Event\MachineServiced;
use App\Core\Component\Vending\Domain\Event\ProductVended;
use App\Core\Component\Vending\Domain\Machine\VendingMachineRepository;
use App\Core\Port\CommandBus;
use App\Core\Port\QueryBus;
use App\Infrastructure\Bus\Messenger\MessengerBusFactory;
use App\Infrastructure\Persistence\InMemory\InMemoryVendingMachineRepository;
use App\Tests\Double\DispenserSpy;

/**
 * The application composed like config/services.php composes it, with real
 * Messenger buses, but on the in-memory repository and a dispenser spy.
 */
final readonly class VendingApplication
{
    public const string MACHINE_ID = 'machine-1';

    public CommandBus $commandBus;
    public QueryBus $queryBus;
    public DispenserSpy $dispenser;

    public function __construct(public VendingMachineRepository $repository = new InMemoryVendingMachineRepository())
    {
        $this->dispenser = new DispenserSpy();
        $subscriber = new DispenseWhatLeavesTheMachine($this->dispenser);
        $eventBus = MessengerBusFactory::eventBus([
            ProductVended::class => [$subscriber->onProductVended(...)],
            CoinsReturned::class => [$subscriber->onCoinsReturned(...)],
            MachineServiced::class => [$subscriber->onMachineServiced(...)],
        ]);
        $this->commandBus = MessengerBusFactory::commandBus([
            InstallMachine::class => new InstallMachineHandler($repository),
            InsertCoin::class => new InsertCoinHandler($repository, $eventBus),
            SelectProduct::class => new SelectProductHandler($repository, new FewestCoinsChangeMaker(), $eventBus),
            ReturnCoins::class => new ReturnCoinsHandler($repository, $eventBus),
            ServiceMachine::class => new ServiceMachineHandler($repository, $eventBus),
        ]);
        $this->queryBus = MessengerBusFactory::queryBus([
            GetMachineStatus::class => new GetMachineStatusHandler($repository),
        ]);
    }

    /**
     * The challenge configuration: 0.05, 0.10, 0.25 dispensable, 1 not;
     * Water 0.65, Juice 1.00, Soda 1.50 in slots of 10; tubes of 50; maximum balance 5.00.
     *
     * @param array<string, int> $unitsBySelector
     * @param array<int, int>    $coinsInTubesByMinorUnits
     */
    public static function challengeMachine(
        array $unitsBySelector = ['WATER' => 10, 'JUICE' => 10, 'SODA' => 10],
        array $coinsInTubesByMinorUnits = [25 => 10, 10 => 10, 5 => 10],
    ): InstallMachine {
        $catalogue = ['WATER' => ['Water', 65], 'JUICE' => ['Juice', 100], 'SODA' => ['Soda', 150]];
        $slots = [];
        foreach ($unitsBySelector as $selector => $quantity) {
            [$name, $price] = $catalogue[$selector];
            $slots[] = ['selector' => $selector, 'name' => $name, 'priceMinorUnits' => $price, 'quantity' => $quantity, 'capacity' => 10];
        }
        $coinTubes = [];
        foreach ($coinsInTubesByMinorUnits as $minorUnits => $count) {
            $coinTubes[] = ['minorUnits' => $minorUnits, 'count' => $count, 'capacity' => 50];
        }

        return new InstallMachine(
            self::MACHINE_ID,
            [
                ['minorUnits' => 5, 'dispensable' => true],
                ['minorUnits' => 10, 'dispensable' => true],
                ['minorUnits' => 25, 'dispensable' => true],
                ['minorUnits' => 100, 'dispensable' => false],
            ],
            $slots,
            $coinTubes,
            500,
        );
    }

    public function insert(int ...$coinsInMinorUnits): void
    {
        foreach ($coinsInMinorUnits as $coinMinorUnits) {
            $this->commandBus->dispatch(new InsertCoin(self::MACHINE_ID, $coinMinorUnits));
        }
    }

    public function select(string $selectorCode): void
    {
        $this->commandBus->dispatch(new SelectProduct(self::MACHINE_ID, $selectorCode));
    }
}
