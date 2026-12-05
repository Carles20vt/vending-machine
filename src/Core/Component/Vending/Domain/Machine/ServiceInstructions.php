<?php

declare(strict_types=1);

namespace App\Core\Component\Vending\Domain\Machine;

use App\Core\Component\Vending\Domain\Coin\Coin;
use App\Core\Component\Vending\Domain\Exception\CannotServiceMachine;
use App\Core\Component\Vending\Domain\Product\Selector;

/**
 * What a service sets: the units of some slots and the coins of some tubes.
 * Slots and tubes it does not mention keep their counts (BR-19).
 */
final readonly class ServiceInstructions
{
    /**
     * @param array<string, array{Selector, int<0, max>}> $unitsBySelectorCode
     * @param array<int, array{Coin, int<0, max>}>        $coinCountsByMinorUnits
     */
    private function __construct(
        private array $unitsBySelectorCode,
        private array $coinCountsByMinorUnits,
    ) {}

    public static function none(): self
    {
        return new self([], []);
    }

    public function withUnits(Selector $selector, int $units): self
    {
        if ($units < 0) {
            throw CannotServiceMachine::becauseUnitsAreNegative($selector, $units);
        }

        return new self(
            [...$this->unitsBySelectorCode, $selector->code() => [$selector, $units]],
            $this->coinCountsByMinorUnits,
        );
    }

    public function withCoins(Coin $coin, int $count): self
    {
        if ($count < 0) {
            throw CannotServiceMachine::becauseCoinCountIsNegative($coin, $count);
        }
        $coinCounts = $this->coinCountsByMinorUnits;
        $coinCounts[$coin->minorUnits()] = [$coin, $count];

        return new self($this->unitsBySelectorCode, $coinCounts);
    }

    /**
     * @return list<array{Selector, int<0, max>}> each slot to set, with its units
     */
    public function slotSettings(): array
    {
        return array_values($this->unitsBySelectorCode);
    }

    /**
     * @return list<array{Coin, int<0, max>}> each coin tube to set, with its count
     */
    public function coinTubeSettings(): array
    {
        return array_values($this->coinCountsByMinorUnits);
    }
}
