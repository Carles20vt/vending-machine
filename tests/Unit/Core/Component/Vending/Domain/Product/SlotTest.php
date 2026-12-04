<?php

declare(strict_types=1);

namespace App\Tests\Unit\Core\Component\Vending\Domain\Product;

use App\Core\Component\Vending\Domain\Exception\CannotCreateSlot;
use App\Core\Component\Vending\Domain\Money\Money;
use App\Core\Component\Vending\Domain\Product\Product;
use App\Core\Component\Vending\Domain\Product\Selector;
use App\Core\Component\Vending\Domain\Product\Slot;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

final class SlotTest extends TestCase
{
    public function test_it_holds_units_of_one_product_up_to_its_capacity(): void
    {
        $slot = $this->waterSlot(quantity: 3, capacity: 10);

        self::assertSame(3, $slot->quantity());
        self::assertSame(10, $slot->capacity());
        self::assertSame('WATER', $slot->selector()->code());
        self::assertSame('Water', $slot->product()->name());
        self::assertFalse($slot->isEmpty());
    }

    public function test_handing_out_a_unit_leaves_one_less(): void
    {
        $slot = $this->waterSlot(quantity: 1, capacity: 10)->withOneUnitLess();

        self::assertSame(0, $slot->quantity());
        self::assertTrue($slot->isEmpty());
    }

    public function test_an_empty_slot_cannot_hand_out_a_unit(): void
    {
        $this->expectExceptionObject(CannotCreateSlot::becauseQuantityIsNegative(Selector::fromCode('WATER'), -1));

        $this->waterSlot(quantity: 0, capacity: 10)->withOneUnitLess();
    }

    #[Group('BR-17')]
    public function test_it_never_holds_more_units_than_its_capacity(): void
    {
        $this->expectExceptionObject(CannotCreateSlot::becauseQuantityExceedsCapacity(Selector::fromCode('WATER'), 11, 10));

        $this->waterSlot(quantity: 10, capacity: 10)->withQuantity(11);
    }

    public function test_its_capacity_must_be_positive(): void
    {
        $this->expectExceptionObject(CannotCreateSlot::becauseCapacityIsNotPositive(Selector::fromCode('WATER'), 0));

        $this->waterSlot(quantity: 0, capacity: 0);
    }

    private function waterSlot(int $quantity, int $capacity): Slot
    {
        return Slot::holding(
            Selector::fromCode('WATER'),
            Product::named('Water', Money::ofMinorUnits(65)),
            $quantity,
            $capacity,
        );
    }
}
