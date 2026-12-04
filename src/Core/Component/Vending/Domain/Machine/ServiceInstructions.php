<?php

declare(strict_types=1);

namespace App\Core\Component\Vending\Domain\Machine;

use App\Core\Component\Vending\Domain\Coin\Coin;
use App\Core\Component\Vending\Domain\Exception\CannotServiceMachine;
use App\Core\Component\Vending\Domain\Product\Selector;
use Generator;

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
     * @return Generator<Selector, int<0, max>>
     */
    public function unitsBySelector(): Generator
    {
        foreach ($this->unitsBySelectorCode as [$selector, $units]) {
            yield $selector => $units;
        }
    }

    /**
     * @return Generator<Coin, int<0, max>>
     */
    public function coinCountsByCoin(): Generator
    {
        foreach ($this->coinCountsByMinorUnits as [$coin, $count]) {
            yield $coin => $count;
        }
    }
}
