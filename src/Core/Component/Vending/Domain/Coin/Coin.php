<?php

declare(strict_types=1);

namespace App\Core\Component\Vending\Domain\Coin;

use App\Core\Component\Vending\Domain\Exception\CannotCreateCoin;
use App\Core\Component\Vending\Domain\Money\Money;

/**
 * A physical coin, identified by its value.
 */
final readonly class Coin
{
    private function __construct(private Money $value)
    {
        if ($value->isZero()) {
            throw CannotCreateCoin::becauseValueIsNotPositive($value->minorUnits());
        }
    }

    public static function of(Money $value): self
    {
        return new self($value);
    }

    public static function ofMinorUnits(int $minorUnits): self
    {
        if ($minorUnits <= 0) {
            throw CannotCreateCoin::becauseValueIsNotPositive($minorUnits);
        }

        return new self(Money::ofMinorUnits($minorUnits));
    }

    public function value(): Money
    {
        return $this->value;
    }

    public function minorUnits(): int
    {
        return $this->value->minorUnits();
    }

    /**
     * For messages and logs: the coin's value ("0.25").
     */
    public function describe(): string
    {
        return $this->value->describe();
    }

    public function equals(self $other): bool
    {
        return $this->value->equals($other->value);
    }
}
