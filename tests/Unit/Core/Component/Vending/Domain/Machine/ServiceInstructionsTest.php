<?php

declare(strict_types=1);

namespace App\Tests\Unit\Core\Component\Vending\Domain\Machine;

use App\Core\Component\Vending\Domain\Coin\Coin;
use App\Core\Component\Vending\Domain\Exception\CannotServiceMachine;
use App\Core\Component\Vending\Domain\Machine\ServiceInstructions;
use App\Core\Component\Vending\Domain\Product\Selector;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[Group('BR-19')]
final class ServiceInstructionsTest extends TestCase
{
    public function test_no_instructions_mention_nothing(): void
    {
        $instructions = ServiceInstructions::none();

        self::assertSame([], $instructions->selectors());
        self::assertSame([], $instructions->coins());
        self::assertNull($instructions->unitsFor(Selector::fromCode('WATER')));
        self::assertNull($instructions->coinCountFor(Coin::ofMinorUnits(25)));
    }

    public function test_it_keeps_the_units_and_coins_to_set(): void
    {
        $instructions = ServiceInstructions::none()
            ->withUnits(Selector::fromCode('WATER'), 7)
            ->withCoins(Coin::ofMinorUnits(25), 0);

        self::assertEquals([Selector::fromCode('WATER')], $instructions->selectors());
        self::assertEquals([Coin::ofMinorUnits(25)], $instructions->coins());
        self::assertSame(7, $instructions->unitsFor(Selector::fromCode('WATER')));
        self::assertSame(0, $instructions->coinCountFor(Coin::ofMinorUnits(25)));
    }

    public function test_a_later_instruction_for_the_same_target_replaces_the_earlier_one(): void
    {
        $instructions = ServiceInstructions::none()
            ->withUnits(Selector::fromCode('WATER'), 7)
            ->withUnits(Selector::fromCode('WATER'), 3);

        self::assertSame(3, $instructions->unitsFor(Selector::fromCode('WATER')));
        self::assertCount(1, $instructions->selectors());
    }

    public function test_negative_units_are_refused(): void
    {
        $this->expectExceptionObject(CannotServiceMachine::becauseCountIsNegative(-1));

        ServiceInstructions::none()->withUnits(Selector::fromCode('WATER'), -1);
    }

    public function test_a_negative_coin_count_is_refused(): void
    {
        $this->expectExceptionObject(CannotServiceMachine::becauseCountIsNegative(-2));

        ServiceInstructions::none()->withCoins(Coin::ofMinorUnits(25), -2);
    }
}
