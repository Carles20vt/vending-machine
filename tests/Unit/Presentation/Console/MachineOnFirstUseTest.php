<?php

declare(strict_types=1);

namespace App\Tests\Unit\Presentation\Console;

use App\Core\Component\Vending\Application\Command\InstallMachine;
use App\Core\Component\Vending\Domain\Exception\CannotSaveMachine;
use App\Core\Component\Vending\Domain\Machine\MachineId;
use App\Presentation\Console\CannotUseMachine;
use App\Presentation\Console\MachineOnFirstUse;
use App\Tests\Double\RecordingCommandBus;
use PHPUnit\Framework\TestCase;
use Throwable;

final class MachineOnFirstUseTest extends TestCase
{
    public function test_it_installs_the_preset_of_the_machine(): void
    {
        $commandBus = self::commandBusFailingWith(null);

        new MachineOnFirstUse($commandBus, ['default' => self::preset('default')])->ensureInstalled('default');

        self::assertEquals([self::preset('default')], $commandBus->dispatched);
    }

    public function test_a_machine_that_already_exists_is_a_success(): void
    {
        $commandBus = self::commandBusFailingWith(CannotSaveMachine::becauseItAlreadyExists(MachineId::fromString('default')));

        new MachineOnFirstUse($commandBus, ['default' => self::preset('default')])->ensureInstalled('default');

        self::assertCount(1, $commandBus->dispatched);
    }

    public function test_any_other_refusal_to_save_is_passed_on(): void
    {
        $refusal = CannotSaveMachine::becauseStorageIsUnavailable(MachineId::fromString('default'), 'disk full');
        $machineOnFirstUse = new MachineOnFirstUse(self::commandBusFailingWith($refusal), ['default' => self::preset('default')]);

        $this->expectExceptionObject($refusal);

        $machineOnFirstUse->ensureInstalled('default');
    }

    public function test_a_machine_without_a_preset_cannot_be_used(): void
    {
        $commandBus = self::commandBusFailingWith(null);
        $machineOnFirstUse = new MachineOnFirstUse($commandBus, ['default' => self::preset('default')]);

        try {
            $machineOnFirstUse->ensureInstalled('euro');
            self::fail('The machine was used without a preset.');
        } catch (CannotUseMachine $refusal) {
            self::assertSame('MACHINE_HAS_NO_PRESET', $refusal->errorCode());
            self::assertSame(['machineId' => 'euro'], $refusal->context());
        }
        self::assertSame([], $commandBus->dispatched);
    }

    private static function preset(string $machineId): InstallMachine
    {
        return new InstallMachine($machineId, [['minorUnits' => 25, 'dispensable' => true]], [], [], 100);
    }

    private static function commandBusFailingWith(?Throwable $failure): RecordingCommandBus
    {
        return new RecordingCommandBus($failure);
    }
}
