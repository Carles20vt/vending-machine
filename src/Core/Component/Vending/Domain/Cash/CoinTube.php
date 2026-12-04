<?php

declare(strict_types=1);

namespace App\Core\Component\Vending\Domain\Cash;

use App\Core\Component\Vending\Domain\Coin\Coin;
use App\Core\Component\Vending\Domain\Coin\CoinCollection;
use App\Core\Component\Vending\Domain\Exception\CannotCreateCoinTube;

/**
 * Holds the coins of one dispensable denomination, up to a physical capacity
 * (BR-18). Change is only ever paid from coin tubes.
 */
final readonly class CoinTube
{
    private function __construct(
        private Coin $coin,
        private int $count,
        private int $capacity,
    ) {
        if ($capacity <= 0) {
            throw CannotCreateCoinTube::becauseCapacityIsNotPositive($coin, $capacity);
        }
        if ($count < 0) {
            throw CannotCreateCoinTube::becauseCountIsNegative($coin, $count);
        }
        if ($count > $capacity) {
            throw CannotCreateCoinTube::becauseCountExceedsCapacity($coin, $count, $capacity);
        }
    }

    public static function holding(Coin $coin, int $count, int $capacity): self
    {
        return new self($coin, $count, $capacity);
    }

    public function withCount(int $count): self
    {
        return new self($this->coin, $count, $this->capacity);
    }

    public function coin(): Coin
    {
        return $this->coin;
    }

    public function count(): int
    {
        return $this->count;
    }

    public function capacity(): int
    {
        return $this->capacity;
    }

    public function roomLeft(): int
    {
        return $this->capacity - $this->count;
    }

    public function coins(): CoinCollection
    {
        return CoinCollection::ofCount($this->coin, $this->count);
    }
}
