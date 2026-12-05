<?php

declare(strict_types=1);

namespace App\Tests\Acceptance;

use App\Core\Component\Vending\Application\Query\CoinTubeStatus;
use App\Core\Component\Vending\Application\Query\GetMachineStatus;
use App\Core\Component\Vending\Application\Query\MachineStatusView;
use App\Core\Component\Vending\Application\Query\SlotStatus;
use App\Core\Component\Vending\Domain\Cash\CashBox;
use App\Core\Component\Vending\Domain\Coin\Coin;
use App\Core\Component\Vending\Domain\Coin\CoinCollection;
use App\Core\Component\Vending\Domain\Exception\CannotSaveMachine;
use App\Core\Component\Vending\Domain\Machine\MachineId;
use App\Core\Component\Vending\Domain\Machine\VendingMachine;
use App\Core\Component\Vending\Domain\Machine\VendingMachineRepository;
use App\Core\Port\QueryBus;
use App\Presentation\Console\AmountNotation;
use App\Presentation\Console\MachineOnFirstUse;
use Behat\Behat\Context\Context;
use Behat\Hook\AfterScenario;
use Behat\Hook\BeforeScenario;
use Behat\Step\Given;
use Behat\Step\Then;
use Behat\Step\When;
use PHPUnit\Framework\Assert;
use Symfony\Component\Console\Application;
use Symfony\Component\Console\Tester\ApplicationTester;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Drives the acceptance criteria of spec 0001 through the command-line adapter.
 *
 * Every step builds a fresh application on the same state directory, as a new
 * `bin/vending` process would, so each step crosses the store's round trip.
 * The scenarios run on the default storage, the database. Givens use the
 * console where it can arrange the state, and the repository where it cannot
 * (coins in the cash box).
 */
final class VendingMachineContext implements Context
{
    private const string STORAGE = 'database';

    private string $stateDirectory = '';
    private string $machineId = 'default';
    private string $standardOutput = '';
    private string $errorOutput = '';
    private ?VendingMachine $loadedByFirstOperation = null;
    private ?VendingMachine $loadedBySecondOperation = null;
    private ?CannotSaveMachine $secondSaveRefusal = null;

    #[BeforeScenario]
    public function startWithAnEmptyStateDirectory(): void
    {
        $this->stateDirectory = sys_get_temp_dir() . '/vending-acceptance-' . bin2hex(random_bytes(6));
    }

    #[AfterScenario]
    public function removeTheStateDirectory(): void
    {
        $files = glob($this->stateDirectory . '/*');
        foreach (false === $files ? [] : $files as $file) {
            unlink($file);
        }
        if (is_dir($this->stateDirectory)) {
            rmdir($this->stateDirectory);
        }
    }

    #[Given('the machine :machineId')]
    public function theMachine(string $machineId): void
    {
        $this->machineId = $machineId;
    }

    #[Given('the customer has entered :sequence')]
    #[Given('the service person has entered :sequence')]
    public function aSequenceHasBeenEntered(string $sequence): void
    {
        $this->run($sequence);
        Assert::assertSame('', $this->errorOutput, 'The arranging sequence was refused.');
    }

    #[Given('the cash box holds the coins :coins')]
    public function theCashBoxHoldsTheCoins(string $coins): void
    {
        $container = $this->container();
        $this->service($container, MachineOnFirstUse::class)->ensureInstalled($this->machineId);
        $repository = $this->service($container, VendingMachineRepository::class);
        $machine = $repository->get(MachineId::fromString($this->machineId));
        $repository->save(VendingMachine::reconstitute(
            $machine->id(),
            $machine->coinSet(),
            $machine->inventory(),
            $machine->coinTubes(),
            CashBox::holding(self::coinsFrom($coins)),
            $machine->insertedCoins(),
            $machine->maximumBalance(),
            $machine->version(),
        ));
    }

    #[When('the customer enters :sequence')]
    #[When('the service person enters :sequence')]
    public function aSequenceIsEntered(string $sequence): void
    {
        $this->run($sequence);
    }

    #[Then('/^the machine responds "([^"]*)"$/')]
    public function theMachineResponds(string $response): void
    {
        Assert::assertContains('-> ' . $response, self::linesOf($this->standardOutput));
    }

    #[Then('the machine responds nothing')]
    public function theMachineRespondsNothing(): void
    {
        Assert::assertSame('', $this->standardOutput);
    }

    #[Then('the error :errorCode is reported')]
    public function theErrorIsReported(string $errorCode): void
    {
        Assert::assertStringContainsString('[' . $errorCode . ']', $this->errorOutput);
    }

    #[Then('the balance is :amount')]
    public function theBalanceIs(string $amount): void
    {
        Assert::assertSame(AmountNotation::minorUnitsOf($amount), $this->status()->balanceMinorUnits);
    }

    #[Then(':selector has :units units')]
    public function theSlotHoldsUnits(string $selector, string $units): void
    {
        $slots = array_filter($this->status()->slots, static fn(SlotStatus $slot): bool => $slot->selector === $selector);
        Assert::assertCount(1, $slots);
        Assert::assertSame((int) $units, array_values($slots)[0]->quantity);
    }

    #[Then('the :coin tube holds :count coins')]
    public function theTubeHoldsCoins(string $coin, string $count): void
    {
        $minorUnits = AmountNotation::minorUnitsOf($coin);
        $tubes = array_filter($this->status()->coinTubes, static fn(CoinTubeStatus $tube): bool => $tube->coinMinorUnits === $minorUnits);
        Assert::assertCount(1, $tubes);
        Assert::assertSame((int) $count, array_values($tubes)[0]->count);
    }

    #[Then('the cash box holds :coins')]
    public function theCashBoxHolds(string $coins): void
    {
        Assert::assertSame(
            array_map(static fn(Coin $coin): int => $coin->minorUnits(), self::coinsFrom($coins)->inDescendingValue()),
            $this->status()->cashBoxCoinsInMinorUnits,
        );
    }

    #[Then('the cash box is empty')]
    public function theCashBoxIsEmpty(): void
    {
        Assert::assertSame([], $this->status()->cashBoxCoinsInMinorUnits);
    }

    #[Given('two operations have loaded the machine')]
    public function twoOperationsHaveLoadedTheMachine(): void
    {
        $this->service($this->container(), MachineOnFirstUse::class)->ensureInstalled($this->machineId);
        $machineId = MachineId::fromString($this->machineId);
        $this->loadedByFirstOperation = $this->service($this->container(), VendingMachineRepository::class)->get($machineId);
        $this->loadedBySecondOperation = $this->service($this->container(), VendingMachineRepository::class)->get($machineId);
    }

    #[When('both operations save it')]
    public function bothOperationsSaveIt(): void
    {
        Assert::assertNotNull($this->loadedByFirstOperation);
        Assert::assertNotNull($this->loadedBySecondOperation);
        $this->loadedByFirstOperation->insertCoin(Coin::ofMinorUnits(25));
        $this->loadedBySecondOperation->insertCoin(Coin::ofMinorUnits(10));
        $this->service($this->container(), VendingMachineRepository::class)->save($this->loadedByFirstOperation);

        try {
            $this->service($this->container(), VendingMachineRepository::class)->save($this->loadedBySecondOperation);
        } catch (CannotSaveMachine $refusal) {
            $this->secondSaveRefusal = $refusal;
        }
    }

    #[Then('the second save is rejected with :errorCode')]
    public function theSecondSaveIsRejectedWith(string $errorCode): void
    {
        Assert::assertNotNull($this->secondSaveRefusal, 'The second save was accepted.');
        Assert::assertSame($errorCode, $this->secondSaveRefusal->errorCode());
    }

    private function run(string $sequence): void
    {
        /** @var callable(string, string, ?string): Application $applicationFor */
        $applicationFor = require dirname(__DIR__, 2) . '/config/application.php';
        $application = $applicationFor($this->stateDirectory, self::STORAGE, null);
        $application->setAutoExit(false);
        $tester = new ApplicationTester($application);

        $exitCode = $tester->run(
            ['command' => 'run', 'sequence' => $sequence, '--machine' => $this->machineId],
            ['capture_stderr_separately' => true],
        );

        $this->standardOutput = $tester->getDisplay();
        $this->errorOutput = $tester->getErrorOutput();
        Assert::assertSame(0, $exitCode, $this->errorOutput);
    }

    private function status(): MachineStatusView
    {
        return $this->service($this->container(), QueryBus::class)->ask(new GetMachineStatus($this->machineId));
    }

    private function container(): ContainerInterface
    {
        /** @var callable(string, string, ?string): ContainerInterface $containerFor */
        $containerFor = require dirname(__DIR__, 2) . '/config/container.php';

        return $containerFor($this->stateDirectory, self::STORAGE, null);
    }

    /**
     * @template TService of object
     *
     * @param class-string<TService> $id
     *
     * @return TService
     */
    private function service(ContainerInterface $container, string $id): object
    {
        $service = $container->get($id);
        Assert::assertInstanceOf($id, $service);

        return $service;
    }

    private static function coinsFrom(string $coins): CoinCollection
    {
        $collection = CoinCollection::empty();
        foreach (array_map(trim(...), explode(',', $coins)) as $coin) {
            $minorUnits = AmountNotation::minorUnitsOf($coin);
            Assert::assertNotNull($minorUnits, sprintf('"%s" is not an amount.', $coin));
            $collection = $collection->with(Coin::ofMinorUnits($minorUnits));
        }

        return $collection;
    }

    /**
     * @return list<string>
     */
    private static function linesOf(string $output): array
    {
        return array_values(array_filter(array_map(trim(...), explode("\n", $output)), static fn(string $line): bool => '' !== $line));
    }
}
