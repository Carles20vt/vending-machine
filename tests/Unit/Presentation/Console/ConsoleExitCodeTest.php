<?php

declare(strict_types=1);

namespace App\Tests\Unit\Presentation\Console;

use App\Core\Component\Vending\Application\Command\InstallMachine;
use App\Core\Component\Vending\Domain\Exception\CannotInstallMachine;
use App\Core\Component\Vending\Domain\Exception\CannotSaveMachine;
use App\Core\Component\Vending\Domain\Machine\MachineId;
use App\Presentation\Console\ActionParser;
use App\Presentation\Console\ConsoleDispenser;
use App\Presentation\Console\ErrorPresenter;
use App\Presentation\Console\MachineOnFirstUse;
use App\Presentation\Console\RunCommand;
use App\Presentation\Console\StatusCommand;
use App\Tests\Double\QueryBusNotExpectedToBeAsked;
use App\Tests\Double\RecordingCommandBus;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Throwable;

/**
 * Exit code 1 means storage failure only. Any other refusal while the machine
 * is being prepared (an invalid preset) is a configuration bug: it is not
 * reported as a storage failure, it propagates.
 */
final class ConsoleExitCodeTest extends TestCase
{
    public function test_an_invalid_preset_is_not_reported_as_a_storage_failure_by_run(): void
    {
        $refusal = CannotInstallMachine::becauseMaximumBalanceIsNotPositive();

        $this->expectExceptionObject($refusal);

        new CommandTester(self::runCommandFailingWith($refusal))->execute(['sequence' => '1']);
    }

    public function test_an_invalid_preset_is_not_reported_as_a_storage_failure_by_status(): void
    {
        $refusal = CannotInstallMachine::becauseMaximumBalanceIsNotPositive();

        $this->expectExceptionObject($refusal);

        new CommandTester(self::statusCommandFailingWith($refusal))->execute([]);
    }

    public function test_a_storage_failure_while_installing_exits_with_one(): void
    {
        $refusal = CannotSaveMachine::becauseStorageIsUnavailable(MachineId::fromString('default'), 'disk full');

        $run = new CommandTester(self::runCommandFailingWith($refusal));
        $status = new CommandTester(self::statusCommandFailingWith($refusal));

        self::assertSame(1, $run->execute(['sequence' => '1']));
        self::assertSame(1, $status->execute([]));
    }

    private static function runCommandFailingWith(Throwable $installFailure): Command
    {
        return new RunCommand(
            self::machineOnFirstUseFailingWith($installFailure),
            new ActionParser(),
            new RecordingCommandBus(null),
            new ConsoleDispenser(),
            new ErrorPresenter(),
        );
    }

    private static function statusCommandFailingWith(Throwable $installFailure): Command
    {
        return new StatusCommand(self::machineOnFirstUseFailingWith($installFailure), new QueryBusNotExpectedToBeAsked(), new ErrorPresenter());
    }

    private static function machineOnFirstUseFailingWith(Throwable $installFailure): MachineOnFirstUse
    {
        return new MachineOnFirstUse(
            new RecordingCommandBus($installFailure),
            ['default' => new InstallMachine('default', [], [], [], 0)],
        );
    }

    public function test_a_rethrown_failure_writes_nothing_to_standard_error(): void
    {
        $refusal = CannotInstallMachine::becauseMaximumBalanceIsNotPositive();
        $run = new CommandTester(self::runCommandFailingWith($refusal));
        $status = new CommandTester(self::statusCommandFailingWith($refusal));

        foreach ([[$run, ['sequence' => '1']], [$status, []]] as [$tester, $input]) {
            try {
                $tester->execute($input, ['capture_stderr_separately' => true]);
                self::fail('The failure was expected to propagate.');
            } catch (CannotInstallMachine) {
                self::assertSame('', $tester->getErrorOutput());
                self::assertSame('', $tester->getDisplay());
            }
        }
    }
}
