<?php

declare(strict_types=1);

namespace App\Core\Component\Vending\Domain\Coin;

use App\Core\Component\Vending\Domain\Exception\CannotCreateCoinCollection;
use App\Core\Component\Vending\Domain\Exception\CannotRemoveCoins;
use App\Core\Component\Vending\Domain\Money\Money;
use Closure;

/**
 * An immutable multiset of physical coins: the balance, the change, the
 * content of a tube or of the cash box.
 */
final readonly class CoinCollection
{
    /**
     * @param array<int, positive-int> $countsByMinorUnits
     */
    private function __construct(private array $countsByMinorUnits) {}

    public static function empty(): self
    {
        return new self([]);
    }

    public static function of(Coin ...$coins): self
    {
        $collection = self::empty();
        foreach ($coins as $coin) {
            $collection = $collection->with($coin);
        }

        return $collection;
    }

    public static function ofCount(Coin $coin, int $count): self
    {
        if ($count < 0) {
            throw CannotCreateCoinCollection::becauseCountIsNegative($coin, $count);
        }

        return self::of(...array_fill(0, $count, $coin));
    }

    public function with(Coin $coin): self
    {
        $countsByMinorUnits = $this->countsByMinorUnits;
        $countsByMinorUnits[$coin->minorUnits()] = ($countsByMinorUnits[$coin->minorUnits()] ?? 0) + 1;
        krsort($countsByMinorUnits);

        return new self($countsByMinorUnits);
    }

    public function withAll(self $other): self
    {
        $collection = $this;
        foreach ($other->inDescendingValue() as $coin) {
            $collection = $collection->with($coin);
        }

        return $collection;
    }

    public function without(self $coinsToRemove): self
    {
        if (!$this->contains($coinsToRemove)) {
            throw CannotRemoveCoins::becauseTheyAreNotInTheCollection($coinsToRemove);
        }

        $countsByMinorUnits = $this->countsByMinorUnits;
        foreach ($coinsToRemove->countsByMinorUnits as $minorUnits => $countToRemove) {
            $remainingCount = $countsByMinorUnits[$minorUnits] - $countToRemove;
            if ($remainingCount > 0) {
                $countsByMinorUnits[$minorUnits] = $remainingCount;
            } else {
                unset($countsByMinorUnits[$minorUnits]);
            }
        }

        return new self($countsByMinorUnits);
    }

    public function contains(self $other): bool
    {
        foreach ($other->countsByMinorUnits as $minorUnits => $count) {
            if (($this->countsByMinorUnits[$minorUnits] ?? 0) < $count) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param Closure(Coin): bool $isKept
     */
    public function filter(Closure $isKept): self
    {
        return self::of(...array_values(array_filter($this->inDescendingValue(), $isKept)));
    }

    public function countOf(Coin $coin): int
    {
        return $this->countsByMinorUnits[$coin->minorUnits()] ?? 0;
    }

    public function count(): int
    {
        return array_sum($this->countsByMinorUnits);
    }

    public function isEmpty(): bool
    {
        return [] === $this->countsByMinorUnits;
    }

    public function total(): Money
    {
        $totalMinorUnits = 0;
        foreach ($this->countsByMinorUnits as $minorUnits => $count) {
            $totalMinorUnits += $minorUnits * $count;
        }

        return Money::ofMinorUnits($totalMinorUnits);
    }

    /**
     * @return list<Coin> one entry per physical coin, from the most valuable
     */
    public function inDescendingValue(): array
    {
        $coins = [];
        foreach ($this->countsByMinorUnits as $minorUnits => $count) {
            array_push($coins, ...array_fill(0, $count, Coin::ofMinorUnits($minorUnits)));
        }

        return $coins;
    }

    /**
     * @return list<Coin> one entry per denomination present, from the most valuable
     */
    public function distinctCoins(): array
    {
        return array_map(Coin::ofMinorUnits(...), array_keys($this->countsByMinorUnits));
    }

    public function equals(self $other): bool
    {
        return $this->countsByMinorUnits === $other->countsByMinorUnits;
    }
}
