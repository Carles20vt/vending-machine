<?php

declare(strict_types=1);

namespace App\Tests\Integration\Core\Component\Vending\Application;

use App\Core\Component\Vending\Application\Query\CoinTubeStatus;
use App\Core\Component\Vending\Application\Query\GetMachineStatus;
use App\Core\Component\Vending\Application\Query\MachineStatusView;
use App\Core\Component\Vending\Application\Query\SlotStatus;
use App\Core\Component\Vending\Domain\Exception\CannotFindMachine;
use App\Core\Component\Vending\Domain\Machine\MachineId;
use PHPUnit\Framework\TestCase;

final class GetMachineStatusTest extends TestCase
{
    public function test_the_status_shows_balance_stock_tubes_and_cash_box(): void
    {
        $application = new VendingApplication();
        $application->commandBus->dispatch(VendingApplication::challengeMachine(['WATER' => 3, 'SODA' => 0], [25 => 1, 10 => 2, 5 => 0]));
        $application->insert(100);
        $application->select('WATER');
        $application->insert(25, 10);

        $status = $application->queryBus->ask(new GetMachineStatus(VendingApplication::MACHINE_ID));

        self::assertEquals(
            new MachineStatusView(
                balanceMinorUnits: 35,
                insertedCoinsInMinorUnits: [25, 10],
                slots: [
                    new SlotStatus('WATER', 'Water', 65, 2, 10, soldOut: false),
                    new SlotStatus('SODA', 'Soda', 150, 0, 10, soldOut: true),
                ],
                selectorsInStock: ['WATER'],
                coinTubes: [
                    new CoinTubeStatus(25, 0, 50),
                    new CoinTubeStatus(10, 1, 50),
                    new CoinTubeStatus(5, 0, 50),
                ],
                cashBoxCoinsInMinorUnits: [100],
                maximumBalanceMinorUnits: 500,
            ),
            $status,
        );
    }

    public function test_the_status_of_an_unknown_machine_is_refused(): void
    {
        $this->expectExceptionObject(CannotFindMachine::becauseItDoesNotExist(MachineId::fromString('machine-9')));

        new VendingApplication()->queryBus->ask(new GetMachineStatus('machine-9'));
    }

    public function test_asking_for_the_status_changes_nothing(): void
    {
        $application = new VendingApplication();
        $application->commandBus->dispatch(VendingApplication::challengeMachine());

        $application->queryBus->ask(new GetMachineStatus(VendingApplication::MACHINE_ID));

        self::assertSame(1, $application->repository->get(MachineId::fromString(VendingApplication::MACHINE_ID))->version());
    }
}
