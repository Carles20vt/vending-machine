<?php

declare(strict_types=1);

namespace App\Core\Component\Vending\Domain\Product;

use App\Core\Component\Vending\Domain\Exception\CannotCreateSlot;

/**
 * The place that holds the units of one product, up to a physical capacity (BR-17).
 */
final readonly class Slot
{
    private function __construct(
        private Selector $selector,
        private Product $product,
        private int $quantity,
        private int $capacity,
    ) {
        if ($capacity <= 0) {
            throw CannotCreateSlot::becauseCapacityIsNotPositive($selector, $capacity);
        }
        if ($quantity < 0) {
            throw CannotCreateSlot::becauseQuantityIsNegative($selector, $quantity);
        }
        if ($quantity > $capacity) {
            throw CannotCreateSlot::becauseQuantityExceedsCapacity($selector, $quantity, $capacity);
        }
    }

    public static function holding(Selector $selector, Product $product, int $quantity, int $capacity): self
    {
        return new self($selector, $product, $quantity, $capacity);
    }

    public function withQuantity(int $quantity): self
    {
        return new self($this->selector, $this->product, $quantity, $this->capacity);
    }

    public function withOneUnitLess(): self
    {
        return $this->withQuantity($this->quantity - 1);
    }

    public function selector(): Selector
    {
        return $this->selector;
    }

    public function product(): Product
    {
        return $this->product;
    }

    public function quantity(): int
    {
        return $this->quantity;
    }

    public function capacity(): int
    {
        return $this->capacity;
    }

    public function isEmpty(): bool
    {
        return 0 === $this->quantity;
    }
}
