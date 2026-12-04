<?php

declare(strict_types=1);

namespace App\Core\Component\Vending\Domain\Product;

use App\Core\Component\Vending\Domain\Exception\CannotCreateProduct;
use App\Core\Component\Vending\Domain\Money\Money;

final readonly class Product
{
    private function __construct(
        private string $name,
        private Money $price,
    ) {
        if ('' === trim($name)) {
            throw CannotCreateProduct::becauseNameIsEmpty();
        }
        if ($price->isZero()) {
            throw CannotCreateProduct::becausePriceIsNotPositive($name);
        }
    }

    public static function named(string $name, Money $price): self
    {
        return new self($name, $price);
    }

    public function name(): string
    {
        return $this->name;
    }

    public function price(): Money
    {
        return $this->price;
    }
}
