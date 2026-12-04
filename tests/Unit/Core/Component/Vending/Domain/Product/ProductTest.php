<?php

declare(strict_types=1);

namespace App\Tests\Unit\Core\Component\Vending\Domain\Product;

use App\Core\Component\Vending\Domain\Exception\CannotCreateProduct;
use App\Core\Component\Vending\Domain\Money\Money;
use App\Core\Component\Vending\Domain\Product\Product;
use PHPUnit\Framework\TestCase;

final class ProductTest extends TestCase
{
    public function test_it_has_a_name_and_a_price(): void
    {
        $water = Product::named('Water', Money::ofMinorUnits(65));

        self::assertSame('Water', $water->name());
        self::assertTrue($water->price()->equals(Money::ofMinorUnits(65)));
    }

    public function test_it_needs_a_name(): void
    {
        $this->expectExceptionObject(CannotCreateProduct::becauseNameIsEmpty());

        Product::named('  ', Money::ofMinorUnits(65));
    }

    public function test_it_cannot_be_free(): void
    {
        $this->expectExceptionObject(CannotCreateProduct::becausePriceIsNotPositive('Water'));

        Product::named('Water', Money::zero());
    }
}
