<?php

declare(strict_types=1);

namespace App\Tests\Unit\Core\Component\Vending\Domain\Product;

use App\Core\Component\Vending\Domain\Money\Money;
use App\Core\Component\Vending\Domain\Product\Product;
use App\Core\Component\Vending\Domain\Product\Selector;
use App\Core\Component\Vending\Domain\Product\Slot;
use App\Core\Component\Vending\Domain\Product\SlotIsSoldOut;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[Group('BR-08')]
final class SlotIsSoldOutTest extends TestCase
{
    public function test_a_slot_with_no_units_is_sold_out(): void
    {
        self::assertTrue(new SlotIsSoldOut()->isSatisfiedBy($this->waterSlot(quantity: 0)));
    }

    public function test_a_slot_with_its_last_unit_is_not_sold_out(): void
    {
        self::assertFalse(new SlotIsSoldOut()->isSatisfiedBy($this->waterSlot(quantity: 1)));
    }

    public function test_a_full_slot_is_not_sold_out(): void
    {
        self::assertFalse(new SlotIsSoldOut()->isSatisfiedBy($this->waterSlot(quantity: 10)));
    }

    public function test_its_negation_selects_the_slots_that_can_still_sell(): void
    {
        $isInStock = new SlotIsSoldOut()->not();

        self::assertTrue($isInStock->isSatisfiedBy($this->waterSlot(quantity: 1)));
        self::assertFalse($isInStock->isSatisfiedBy($this->waterSlot(quantity: 0)));
    }

    private function waterSlot(int $quantity): Slot
    {
        return Slot::holding(
            Selector::fromCode('WATER'),
            Product::named('Water', Money::ofMinorUnits(65)),
            $quantity,
            10,
        );
    }
}
