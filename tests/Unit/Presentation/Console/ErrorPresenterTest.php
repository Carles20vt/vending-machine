<?php

declare(strict_types=1);

namespace App\Tests\Unit\Presentation\Console;

use App\Core\Component\Vending\Domain\Exception\CannotInstallMachine;
use App\Core\Component\Vending\Domain\Exception\CannotLoadMachine;
use App\Core\Component\Vending\Domain\Exception\CannotSaveMachine;
use App\Core\Component\Vending\Domain\Exception\CannotSellProduct;
use App\Core\Component\Vending\Domain\Exception\VendingMachineException;
use App\Core\Component\Vending\Domain\Machine\MachineId;
use App\Core\Component\Vending\Domain\Product\Selector;
use App\Presentation\Console\CannotChooseStorage;
use App\Presentation\Console\CannotRunSequence;
use App\Presentation\Console\CannotUseMachine;
use App\Presentation\Console\ErrorPresenter;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ErrorPresenterTest extends TestCase
{
    public function test_a_refusal_reads_as_its_message_and_code(): void
    {
        self::assertSame(
            '! The product JUICE is sold out. [PRODUCT_IS_SOLD_OUT]',
            new ErrorPresenter()->lineFor(CannotSellProduct::becauseProductIsSoldOut(Selector::fromCode('JUICE'))),
        );
    }

    public function test_storage_failures_are_told_apart_from_refusals(): void
    {
        $presenter = new ErrorPresenter();
        $machineId = MachineId::fromString('default');

        self::assertTrue($presenter->isStorageFailure(CannotLoadMachine::becauseStoredStateIsUnreadable($machineId, 'corrupt')));
        self::assertTrue($presenter->isStorageFailure(CannotSaveMachine::becauseStorageIsUnavailable($machineId, 'read-only')));
        self::assertFalse($presenter->isStorageFailure(CannotSaveMachine::becauseItWasModifiedConcurrently($machineId, 1, 2)));
        self::assertFalse($presenter->isStorageFailure(CannotSellProduct::becauseProductIsSoldOut(Selector::fromCode('JUICE'))));
    }

    /**
     * @return iterable<string, array{VendingMachineException, int|null}>
     */
    public static function failuresBeforeTheSequence(): iterable
    {
        $machineId = MachineId::fromString('default');

        yield 'an empty sequence' => [CannotRunSequence::becauseSequenceIsEmpty(), 2];
        yield 'a machine without a preset' => [CannotUseMachine::becauseItHasNoPreset('unknown'), 2];
        yield 'an unknown storage' => [CannotChooseStorage::becauseItIsUnknown('mysql'), 2];
        yield 'a storage unavailable on load' => [CannotLoadMachine::becauseStorageIsUnavailable($machineId, 'locked'), 1];
        yield 'an unreadable state' => [CannotLoadMachine::becauseStoredStateIsUnreadable($machineId, 'corrupt'), 1];
        yield 'an unavailable storage' => [CannotSaveMachine::becauseStorageIsUnavailable($machineId, 'read-only'), 1];
        yield 'an invalid preset, which the command rethrows' => [CannotInstallMachine::becauseMaximumBalanceIsNotPositive(), null];
    }

    #[DataProvider('failuresBeforeTheSequence')]
    public function test_a_failure_before_the_sequence_has_its_exit_code(VendingMachineException $failure, ?int $exitCode): void
    {
        self::assertSame($exitCode, new ErrorPresenter()->exitCodeFor($failure));
    }
}
