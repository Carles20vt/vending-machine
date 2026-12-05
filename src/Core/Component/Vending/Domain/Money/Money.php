<?php

declare(strict_types=1);

namespace App\Core\Component\Vending\Domain\Money;

use App\Core\Component\Vending\Domain\Exception\CannotCreateMoney;

/**
 * An amount of money in integer minor units (cents), never a float (BR-01).
 * It names no currency: the configured coin set gives the units a meaning.
 */
final readonly class Money
{
    private function __construct(private int $minorUnits)
    {
        if ($minorUnits < 0) {
            throw CannotCreateMoney::becauseAmountIsNegative($minorUnits);
        }
    }

    public static function ofMinorUnits(int $minorUnits): self
    {
        return new self($minorUnits);
    }

    public static function zero(): self
    {
        return new self(0);
    }

    public function minorUnits(): int
    {
        return $this->minorUnits;
    }

    /**
     * For messages and logs: units with two decimals ("1.50", "0.05"). The
     * console has its own notation (AmountNotation); this one never changes with it.
     */
    public function describe(): string
    {
        return sprintf('%d.%02d', intdiv($this->minorUnits, 100), $this->minorUnits % 100);
    }

    public function add(self $other): self
    {
        return new self($this->minorUnits + $other->minorUnits);
    }

    public function subtract(self $other): self
    {
        return new self($this->minorUnits - $other->minorUnits);
    }

    public function isGreaterThan(self $other): bool
    {
        return $this->minorUnits > $other->minorUnits;
    }

    public function isLessThan(self $other): bool
    {
        return $this->minorUnits < $other->minorUnits;
    }

    public function equals(self $other): bool
    {
        return $this->minorUnits === $other->minorUnits;
    }

    public function isZero(): bool
    {
        return 0 === $this->minorUnits;
    }
}
