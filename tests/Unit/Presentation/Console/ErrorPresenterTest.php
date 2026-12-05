<?php

declare(strict_types=1);

namespace App\Tests\Unit\Presentation\Console;

use App\Core\Component\Vending\Domain\Exception\CannotLoadMachine;
use App\Core\Component\Vending\Domain\Exception\CannotSaveMachine;
use App\Core\Component\Vending\Domain\Exception\CannotSellProduct;
use App\Core\Component\Vending\Domain\Machine\MachineId;
use App\Core\Component\Vending\Domain\Product\Selector;
use App\Presentation\Console\ErrorPresenter;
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
}
