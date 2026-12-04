<?php

declare(strict_types=1);

namespace App\Core\Component\Vending\Domain\Product;

use App\Core\Component\Vending\Domain\Exception\CannotDefineInventory;

/**
 * The slots of the machine, by selector. The catalogue is whatever slots are
 * configured (BR-07): adding a product needs no code change.
 */
final readonly class Inventory
{
    /**
     * @param array<string, Slot> $slotsBySelectorCode
     */
    private function __construct(private array $slotsBySelectorCode) {}

    public static function of(Slot ...$slots): self
    {
        $slotsBySelectorCode = [];
        foreach ($slots as $slot) {
            $code = $slot->selector()->code();
            if (isset($slotsBySelectorCode[$code])) {
                throw CannotDefineInventory::becauseSelectorIsRepeated($slot->selector());
            }
            $slotsBySelectorCode[$code] = $slot;
        }

        return new self($slotsBySelectorCode);
    }

    public function findSlotFor(Selector $selector): ?Slot
    {
        return $this->slotsBySelectorCode[$selector->code()] ?? null;
    }

    public function with(Slot $slot): self
    {
        $slotsBySelectorCode = $this->slotsBySelectorCode;
        $slotsBySelectorCode[$slot->selector()->code()] = $slot;

        return new self($slotsBySelectorCode);
    }

    /**
     * @return list<Slot>
     */
    public function slots(): array
    {
        return array_values($this->slotsBySelectorCode);
    }
}
