<?php

declare(strict_types=1);

namespace App\Tests\Unit\Core\Component\Vending\Domain\Exception;

use App\Core\Component\Vending\Domain\Coin\Coin;
use App\Core\Component\Vending\Domain\Exception\CannotCreateCoinTube;
use App\Core\Component\Vending\Domain\Exception\CannotCreateSlot;
use App\Core\Component\Vending\Domain\Exception\CannotInsertCoin;
use App\Core\Component\Vending\Domain\Exception\CannotInstallMachine;
use App\Core\Component\Vending\Domain\Exception\CannotReconstituteMachine;
use App\Core\Component\Vending\Domain\Exception\CannotReplaceCoinTube;
use App\Core\Component\Vending\Domain\Exception\CannotSellProduct;
use App\Core\Component\Vending\Domain\Exception\CannotServiceMachine;
use App\Core\Component\Vending\Domain\Exception\VendingMachineException;
use App\Core\Component\Vending\Domain\Money\Money;
use App\Core\Component\Vending\Domain\Product\Selector;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * An error code names the reason, not the action (ADR 0002): the class already
 * names the action, so the same reason has the same code wherever it happens.
 */
final class ErrorCodeTest extends TestCase
{
    /**
     * @return iterable<string, array{string, list<VendingMachineException>}>
     */
    public static function refusalsForTheSameReason(): iterable
    {
        $water = Selector::fromCode('WATER');
        $dime = Coin::ofMinorUnits(10);

        yield 'unknown selector' => ['SELECTOR_IS_UNKNOWN', [
            CannotSellProduct::becauseSelectorIsUnknown($water),
            CannotServiceMachine::becauseSelectorIsUnknown($water),
        ]];
        yield 'coin without a tube' => ['COIN_HAS_NO_TUBE', [
            CannotInstallMachine::becauseCoinHasNoTube($dime),
            CannotReconstituteMachine::becauseCoinHasNoTube($dime),
            CannotServiceMachine::becauseCoinHasNoTube($dime),
            CannotReplaceCoinTube::becauseCoinHasNoTube($dime),
        ]];
        yield 'slot quantity above capacity' => ['SLOT_QUANTITY_EXCEEDS_CAPACITY', [
            CannotCreateSlot::becauseQuantityExceedsCapacity($water, 11, 10),
            CannotServiceMachine::becauseUnitsExceedSlotCapacity($water, 11, 10),
        ]];
        yield 'negative slot quantity' => ['SLOT_QUANTITY_IS_NEGATIVE', [
            CannotCreateSlot::becauseQuantityIsNegative($water, -1),
            CannotServiceMachine::becauseUnitsAreNegative($water, -1),
        ]];
        yield 'coin tube count above capacity' => ['COIN_TUBE_COUNT_EXCEEDS_CAPACITY', [
            CannotCreateCoinTube::becauseCountExceedsCapacity($dime, 51, 50),
            CannotServiceMachine::becauseCoinsExceedTubeCapacity($dime, 51, 50),
        ]];
        yield 'negative coin tube count' => ['COIN_TUBE_COUNT_IS_NEGATIVE', [
            CannotCreateCoinTube::becauseCountIsNegative($dime, -1),
            CannotServiceMachine::becauseCoinCountIsNegative($dime, -1),
        ]];
        yield 'coin outside the coin set' => ['COIN_DENOMINATION_IS_NOT_ACCEPTED', [
            CannotInsertCoin::becauseDenominationIsNotAccepted($dime),
            CannotReconstituteMachine::becauseInsertedCoinIsNotAccepted($dime),
        ]];
        yield 'coin with a tube but not dispensable' => ['COIN_IS_NOT_DISPENSABLE', [
            CannotInstallMachine::becauseCoinIsNotDispensable($dime),
            CannotReconstituteMachine::becauseCoinIsNotDispensable($dime),
        ]];
        yield 'maximum balance not positive' => ['MAXIMUM_BALANCE_IS_NOT_POSITIVE', [
            CannotInstallMachine::becauseMaximumBalanceIsNotPositive(),
            CannotReconstituteMachine::becauseMaximumBalanceIsNotPositive(),
        ]];
    }

    /**
     * @param list<VendingMachineException> $refusals
     */
    #[DataProvider('refusalsForTheSameReason')]
    public function test_the_same_reason_has_the_same_code_in_every_action(string $expectedCode, array $refusals): void
    {
        foreach ($refusals as $refusal) {
            self::assertSame($expectedCode, $refusal->errorCode(), $refusal::class);
        }
    }

    public function test_messages_describe_amounts_in_units_while_the_context_keeps_minor_units(): void
    {
        $refusal = CannotInsertCoin::becauseMaximumBalanceWouldBeExceeded(Money::ofMinorUnits(450), Money::ofMinorUnits(500), Coin::ofMinorUnits(100));

        self::assertSame('A coin of 1.00 would raise the balance of 4.50 above the maximum of 5.00.', $refusal->getMessage());
        self::assertSame(['coin' => 100, 'balance' => 450, 'maximumBalance' => 500], $refusal->context());
    }
}
