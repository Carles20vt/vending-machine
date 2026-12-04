<?php

declare(strict_types=1);

namespace App\Tests\Unit\Core\Component\Vending\Domain\Machine;

use App\Core\Component\Vending\Domain\Coin\Coin;
use App\Core\Component\Vending\Domain\Exception\CannotServiceMachine;
use App\Core\Component\Vending\Domain\Machine\ServiceInstructions;
use App\Core\Component\Vending\Domain\Product\Selector;
use Generator;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[Group('BR-19')]
final class ServiceInstructionsTest extends TestCase
{
    public function test_no_instructions_mention_nothing(): void
    {
        $instructions = ServiceInstructions::none();

        self::assertSame([], iterator_to_array($instructions->unitsBySelector(), false));
        self::assertSame([], iterator_to_array($instructions->coinCountsByCoin(), false));
    }

    public function test_it_keeps_the_units_and_coins_to_set(): void
    {
        $instructions = ServiceInstructions::none()
            ->withUnits(Selector::fromCode('WATER'), 7)
            ->withCoins(Coin::ofMinorUnits(25), 0);

        self::assertEquals([[Selector::fromCode('WATER'), 7]], self::pairs($instructions->unitsBySelector()));
        self::assertEquals([[Coin::ofMinorUnits(25), 0]], self::pairs($instructions->coinCountsByCoin()));
    }

    public function test_a_later_instruction_for_the_same_target_replaces_the_earlier_one(): void
    {
        $instructions = ServiceInstructions::none()
            ->withUnits(Selector::fromCode('WATER'), 7)
            ->withUnits(Selector::fromCode('WATER'), 3);

        self::assertEquals([[Selector::fromCode('WATER'), 3]], self::pairs($instructions->unitsBySelector()));
    }

    public function test_negative_units_are_refused(): void
    {
        try {
            ServiceInstructions::none()->withUnits(Selector::fromCode('WATER'), -1);
            self::fail('Negative units were expected to be refused.');
        } catch (CannotServiceMachine $refusal) {
            self::assertSame('SLOT_QUANTITY_IS_NEGATIVE', $refusal->errorCode());
            self::assertSame(['selector' => 'WATER', 'units' => -1], $refusal->context());
        }
    }

    public function test_a_negative_coin_count_is_refused(): void
    {
        try {
            ServiceInstructions::none()->withCoins(Coin::ofMinorUnits(25), -2);
            self::fail('A negative coin count was expected to be refused.');
        } catch (CannotServiceMachine $refusal) {
            self::assertSame('COIN_TUBE_COUNT_IS_NEGATIVE', $refusal->errorCode());
            self::assertSame(['coin' => 25, 'count' => -2], $refusal->context());
        }
    }

    /**
     * @template TTarget of object
     *
     * @param Generator<TTarget, int> $countsByTarget
     *
     * @return list<array{TTarget, int}>
     */
    private static function pairs(Generator $countsByTarget): array
    {
        $pairs = [];
        foreach ($countsByTarget as $target => $count) {
            $pairs[] = [$target, $count];
        }

        return $pairs;
    }
}
