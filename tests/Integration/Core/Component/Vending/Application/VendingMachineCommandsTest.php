<?php

declare(strict_types=1);

namespace App\Tests\Integration\Core\Component\Vending\Application;

use App\Core\Component\Vending\Application\Command\InsertCoin;
use App\Core\Component\Vending\Application\Command\InstallMachine;
use App\Core\Component\Vending\Application\Command\ReturnCoins;
use App\Core\Component\Vending\Application\Command\SelectProduct;
use App\Core\Component\Vending\Application\Command\ServiceMachine;
use App\Core\Component\Vending\Domain\Coin\Coin;
use App\Core\Component\Vending\Domain\Exception\CannotCreateCoin;
use App\Core\Component\Vending\Domain\Exception\CannotCreateMachineId;
use App\Core\Component\Vending\Domain\Exception\CannotCreateSelector;
use App\Core\Component\Vending\Domain\Exception\CannotInsertCoin;
use App\Core\Component\Vending\Domain\Exception\CannotSaveMachine;
use App\Core\Component\Vending\Domain\Exception\CannotSellProduct;
use App\Core\Component\Vending\Domain\Exception\CannotServiceMachine;
use App\Core\Component\Vending\Domain\Machine\MachineId;
use App\Core\Component\Vending\Domain\Machine\VendingMachine;
use App\Core\Component\Vending\Domain\Machine\VendingMachineRepository;
use App\Core\Component\Vending\Domain\Product\Selector;
use App\Core\Port\Command;
use App\Infrastructure\Persistence\InMemory\InMemoryVendingMachineRepository;
use Closure;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Throwable;

/**
 * What the application adds to the domain: commands go through the buses, the
 * machine is saved, and only a saved machine dispenses.
 */
final class VendingMachineCommandsTest extends TestCase
{
    #[Group('BR-21')]
    public function test_a_machine_is_installed_from_its_configuration(): void
    {
        $application = new VendingApplication();

        $application->commandBus->dispatch(VendingApplication::challengeMachine());

        $machine = $this->storedMachine($application);
        self::assertSame(1, $machine->version());
        self::assertSame(10, $machine->inventory()->findSlotFor(Selector::fromCode('WATER'))?->quantity());
        self::assertTrue($machine->balance()->isZero());
    }

    public function test_an_id_cannot_be_installed_twice(): void
    {
        $application = $this->installedApplication();

        $this->expectExceptionObject(CannotSaveMachine::becauseItAlreadyExists(MachineId::fromString(VendingApplication::MACHINE_ID)));

        $application->commandBus->dispatch(VendingApplication::challengeMachine());
    }

    #[Group('AC-01')]
    public function test_an_exact_payment_dispenses_only_the_product(): void
    {
        $application = $this->installedApplication();

        $application->insert(100, 25, 25);
        $application->select('SODA');

        self::assertSame(['product SODA'], $application->dispenser->handedOut());
        self::assertTrue($this->storedMachine($application)->balance()->isZero());
    }

    #[Group('AC-03')]
    #[Group('BR-15')]
    public function test_a_sale_dispenses_the_product_and_then_the_change(): void
    {
        $application = $this->installedApplication();

        $application->insert(100);
        $application->select('WATER');

        self::assertSame(['product WATER', 'coin 25', 'coin 10'], $application->dispenser->handedOut());
        self::assertSame(9, $this->storedMachine($application)->inventory()->findSlotFor(Selector::fromCode('WATER'))?->quantity());
    }

    #[Group('AC-02')]
    public function test_returning_coins_dispenses_them(): void
    {
        $application = $this->installedApplication();

        $application->insert(10, 10);
        $application->commandBus->dispatch(new ReturnCoins(VendingApplication::MACHINE_ID));

        self::assertSame(['coin 10', 'coin 10'], $application->dispenser->handedOut());
        self::assertTrue($this->storedMachine($application)->balance()->isZero());
    }

    #[Group('AC-10')]
    public function test_a_service_sets_the_counts_and_hands_over_the_cash_box(): void
    {
        $application = $this->installedApplication();
        $application->insert(100);
        $application->select('WATER');

        $application->commandBus->dispatch(new ServiceMachine(
            VendingApplication::MACHINE_ID,
            [['selector' => 'WATER', 'units' => 10]],
            [['minorUnits' => 25, 'count' => 20]],
        ));

        $machine = $this->storedMachine($application);
        self::assertSame(['product WATER', 'coin 25', 'coin 10', 'collected cash 100'], $application->dispenser->handedOut());
        self::assertSame(10, $machine->inventory()->findSlotFor(Selector::fromCode('WATER'))?->quantity());
        self::assertSame(20, $machine->coinTubes()->findTubeFor(Coin::ofMinorUnits(25))?->count());
        self::assertTrue($machine->cashBox()->coins()->isEmpty());
    }

    #[Group('BR-14')]
    #[Group('AC-04')]
    public function test_a_sold_out_product_dispenses_nothing_and_saves_nothing(): void
    {
        $application = $this->installedApplication(VendingApplication::challengeMachine(['WATER' => 10, 'JUICE' => 0]));
        $application->insert(100);

        $this->assertRefusedWithoutEffects($application, CannotSellProduct::class, static fn() => $application->select('JUICE'));
    }

    #[Group('BR-14')]
    #[Group('AC-06')]
    public function test_a_sale_without_exact_change_dispenses_nothing_and_saves_nothing(): void
    {
        $application = $this->installedApplication(VendingApplication::challengeMachine(coinsInTubesByMinorUnits: [25 => 0, 10 => 0, 5 => 0]));
        $application->insert(100);

        $this->assertRefusedWithoutEffects($application, CannotSellProduct::class, static fn() => $application->select('WATER'));
    }

    #[Group('AC-11')]
    public function test_an_unknown_coin_is_refused_and_saves_nothing(): void
    {
        $application = $this->installedApplication();

        $this->assertRefusedWithoutEffects($application, CannotInsertCoin::class, static fn() => $application->insert(200));
    }

    #[Group('AC-17')]
    public function test_a_coin_above_the_maximum_balance_is_refused_and_saves_nothing(): void
    {
        $application = $this->installedApplication();
        $application->insert(100, 100, 100, 100, 25, 25);

        $this->assertRefusedWithoutEffects($application, CannotInsertCoin::class, static fn() => $application->insert(100));
    }

    /**
     * @return iterable<string, array{class-string<Throwable>, Command}>
     */
    public static function commandsWithInvalidInput(): iterable
    {
        $machineId = VendingApplication::MACHINE_ID;

        yield 'selector in the wrong format' => [CannotCreateSelector::class, new SelectProduct($machineId, 'get-water')];
        yield 'coin without value' => [CannotCreateCoin::class, new InsertCoin($machineId, 0)];
        yield 'negative units in a service' => [CannotServiceMachine::class, new ServiceMachine($machineId, [['selector' => 'WATER', 'units' => -1]], [])];
        yield 'invalid selector in a service' => [CannotCreateSelector::class, new ServiceMachine($machineId, [['selector' => '11', 'units' => 1]], [])];
        yield 'invalid machine id' => [CannotCreateMachineId::class, new ReturnCoins('Machine 1')];
    }

    /**
     * @param class-string<Throwable> $expectedRefusal
     */
    #[DataProvider('commandsWithInvalidInput')]
    public function test_invalid_input_is_refused_before_the_machine_is_loaded(string $expectedRefusal, Command $command): void
    {
        $repository = new RepositoryCountingLoads(new InMemoryVendingMachineRepository());
        $application = $this->installedApplication(repository: $repository);
        $loadsBefore = $repository->loads();

        try {
            $application->commandBus->dispatch($command);
            self::fail('The command was expected to be refused.');
        } catch (Throwable $refusal) {
            self::assertInstanceOf($expectedRefusal, $refusal);
        }

        self::assertSame($loadsBefore, $repository->loads());
    }

    /**
     * @return iterable<string, array{Closure(VendingApplication): void}>
     */
    public static function operationsThatDispense(): iterable
    {
        $machineId = VendingApplication::MACHINE_ID;

        yield 'sale' => [static fn(VendingApplication $application) => $application->select('WATER')];
        yield 'returned coins' => [static fn(VendingApplication $application) => $application->commandBus->dispatch(new ReturnCoins($machineId))];
        yield 'service' => [static fn(VendingApplication $application) => $application->commandBus->dispatch(new ServiceMachine($machineId, [], []))];
        yield 'inserted coin' => [static fn(VendingApplication $application) => $application->insert(25)];
    }

    /**
     * @param Closure(VendingApplication): void $operation
     */
    #[Group('BR-22')]
    #[Group('AC-15')]
    #[DataProvider('operationsThatDispense')]
    public function test_an_operation_that_loses_a_save_conflict_dispenses_nothing(Closure $operation): void
    {
        $repository = new RepositoryModifiedBetweenLoadAndSave(new InMemoryVendingMachineRepository());
        $application = $this->installedApplication(repository: $repository);
        $application->insert(100);
        $balanceBefore = $this->storedMachine($application)->balance();
        $repository->arm();

        try {
            $operation($application);
            self::fail('The save conflict was expected to reach the caller.');
        } catch (CannotSaveMachine $conflict) {
            self::assertSame('MACHINE_WAS_MODIFIED_CONCURRENTLY', $conflict->errorCode());
        }

        self::assertSame([], $application->dispenser->handedOut());
        self::assertTrue($this->storedMachine($application)->balance()->equals($balanceBefore));
        self::assertSame(10, $this->storedMachine($application)->inventory()->findSlotFor(Selector::fromCode('WATER'))?->quantity());
    }

    private function installedApplication(
        ?InstallMachine $installation = null,
        ?VendingMachineRepository $repository = null,
    ): VendingApplication {
        $application = null === $repository ? new VendingApplication() : new VendingApplication($repository);
        $application->commandBus->dispatch($installation ?? VendingApplication::challengeMachine());

        return $application;
    }

    private function storedMachine(VendingApplication $application): VendingMachine
    {
        return $application->repository->get(MachineId::fromString(VendingApplication::MACHINE_ID));
    }

    /**
     * @param class-string<Throwable> $expectedRefusal
     * @param callable(): void        $operation
     */
    private function assertRefusedWithoutEffects(VendingApplication $application, string $expectedRefusal, callable $operation): void
    {
        $versionBefore = $this->storedMachine($application)->version();
        $handedOutBefore = $application->dispenser->handedOut();

        try {
            $operation();
            self::fail('The operation was expected to be refused.');
        } catch (Throwable $refusal) {
            self::assertInstanceOf($expectedRefusal, $refusal);
        }

        self::assertSame($versionBefore, $this->storedMachine($application)->version());
        self::assertSame($handedOutBefore, $application->dispenser->handedOut());
    }
}
