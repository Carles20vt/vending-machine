<?php

declare(strict_types=1);

namespace App\Core\Component\Vending\Domain\Coin;

use App\Core\Component\Vending\Domain\Exception\CannotDefineCoinSet;

/**
 * The denominations a machine accepts. It is configuration, not code (BR-03):
 * the challenge coin set and a Euro coin set are just two instances.
 */
final readonly class CoinSet
{
    /**
     * @param array<int, Denomination> $denominationsByMinorUnits
     */
    private function __construct(private array $denominationsByMinorUnits) {}

    public static function of(Denomination ...$denominations): self
    {
        if ([] === $denominations) {
            throw CannotDefineCoinSet::becauseItIsEmpty();
        }

        $denominationsByMinorUnits = [];
        foreach ($denominations as $denomination) {
            $minorUnits = $denomination->coin()->minorUnits();
            if (isset($denominationsByMinorUnits[$minorUnits])) {
                throw CannotDefineCoinSet::becauseDenominationIsRepeated($denomination->coin());
            }
            $denominationsByMinorUnits[$minorUnits] = $denomination;
        }
        krsort($denominationsByMinorUnits);

        return new self($denominationsByMinorUnits);
    }

    /**
     * @return list<Denomination> from the most valuable to the least
     */
    public function denominations(): array
    {
        return array_values($this->denominationsByMinorUnits);
    }

    public function accepts(Coin $coin): bool
    {
        return isset($this->denominationsByMinorUnits[$coin->minorUnits()]);
    }

    public function isDispensableAsChange(Coin $coin): bool
    {
        $denomination = $this->denominationsByMinorUnits[$coin->minorUnits()] ?? null;

        return null !== $denomination && $denomination->isDispensableAsChange();
    }

    /**
     * @return list<Coin> from the most valuable to the least
     */
    public function dispensableCoins(): array
    {
        $dispensableDenominations = array_filter(
            $this->denominationsByMinorUnits,
            static fn(Denomination $denomination): bool => $denomination->isDispensableAsChange(),
        );

        return array_values(array_map(static fn(Denomination $denomination): Coin => $denomination->coin(), $dispensableDenominations));
    }
}
