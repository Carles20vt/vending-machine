<?php

declare(strict_types=1);

namespace App\Core\Component\Vending\Domain\Coin;

/**
 * A coin the machine accepts, and whether it can give it back as change (BR-04).
 */
final readonly class Denomination
{
    private function __construct(
        private Coin $coin,
        private bool $isDispensableAsChange,
    ) {}

    public static function dispensable(Coin $coin): self
    {
        return new self($coin, true);
    }

    public static function notDispensable(Coin $coin): self
    {
        return new self($coin, false);
    }

    public function coin(): Coin
    {
        return $this->coin;
    }

    public function isDispensableAsChange(): bool
    {
        return $this->isDispensableAsChange;
    }
}
