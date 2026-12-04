<?php

declare(strict_types=1);

namespace App\Tests\Unit\Core\Component\Vending\Domain\Product;

use App\Core\Component\Vending\Domain\Exception\CannotDefineInventory;
use App\Core\Component\Vending\Domain\Money\Money;
use App\Core\Component\Vending\Domain\Product\Inventory;
use App\Core\Component\Vending\Domain\Product\Product;
use App\Core\Component\Vending\Domain\Product\Selector;
use App\Core\Component\Vending\Domain\Product\Slot;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

final class InventoryTest extends TestCase
{
    #[Group('BR-07')]
    public function test_the_catalogue_is_whatever_slots_are_configured(): void
    {
        $inventory = Inventory::of($this->slot('WATER', 65), $this->slot('TEA', 80));

        self::assertSame('Water', $inventory->findSlotFor(Selector::fromCode('WATER'))?->product()->name());
        self::assertSame('Tea', $inventory->findSlotFor(Selector::fromCode('TEA'))?->product()->name());
    }

    public function test_an_unknown_selector_has_no_slot(): void
    {
        self::assertNull(Inventory::of($this->slot('WATER', 65))->findSlotFor(Selector::fromCode('SODA')));
    }

    public function test_replacing_a_slot_returns_a_new_inventory(): void
    {
        $original = Inventory::of($this->slot('WATER', 65, quantity: 5));

        $updated = $original->with($this->slot('WATER', 65, quantity: 4));

        self::assertSame(5, $original->findSlotFor(Selector::fromCode('WATER'))?->quantity());
        self::assertSame(4, $updated->findSlotFor(Selector::fromCode('WATER'))?->quantity());
        self::assertCount(1, $updated->slots());
    }

    public function test_a_selector_cannot_appear_twice(): void
    {
        $this->expectExceptionObject(CannotDefineInventory::becauseSelectorIsRepeated(Selector::fromCode('WATER')));

        Inventory::of($this->slot('WATER', 65), $this->slot('WATER', 70));
    }

    private function slot(string $code, int $priceInMinorUnits, int $quantity = 10): Slot
    {
        return Slot::holding(
            Selector::fromCode($code),
            Product::named(ucfirst(strtolower($code)), Money::ofMinorUnits($priceInMinorUnits)),
            $quantity,
            10,
        );
    }
}
