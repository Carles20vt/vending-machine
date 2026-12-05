<?php

declare(strict_types=1);

namespace App\Core\Component\Vending\Domain\Change;

use App\Core\Component\Vending\Domain\Coin\Coin;
use App\Core\Component\Vending\Domain\Coin\CoinCollection;
use App\Core\Component\Vending\Domain\Money\Money;

/**
 * Pays an amount with the fewest coins the stock actually holds (BR-12).
 *
 * A greedy choice fails with limited stock: 0.30 from one 0.25 and three 0.10
 * has no solution once the 0.25 is taken. This search is exact instead: it
 * goes through the denominations from the least valuable to the most valuable
 * and keeps, for every partial amount, the shortest way to pay it.
 *
 * When several combinations are equally short, it prefers larger coins
 * first, so the result is deterministic.
 */
final readonly class FewestCoinsChangeMaker implements ChangeMaker
{
    public function makeChangeFor(Money $amount, CoinCollection $availableCoins): ?CoinCollection
    {
        $amountDue = $amount->minorUnits();
        $usableCoins = array_values(array_filter(
            array_reverse($availableCoins->distinctCoins()),
            static fn(Coin $coin): bool => $coin->minorUnits() <= $amountDue,
        ));

        // fewestCoinsFor[$partialAmount] = shortest way found so far, or null if none.
        $fewestCoinsFor = array_fill(0, $amountDue + 1, null);
        $fewestCoinsFor[0] = 0;
        // coinsTakenAt[$coinIndex][$partialAmount] = how many of that coin the shortest way uses.
        $coinsTakenAt = [];

        foreach ($usableCoins as $coinIndex => $coin) {
            [$fewestCoinsFor, $coinsTakenAt[$coinIndex]] = $this->fewestCoinsTableWith($coin, $availableCoins->countOf($coin), $fewestCoinsFor);
        }

        if (null === $fewestCoinsFor[$amountDue]) {
            return null;
        }

        return $this->changeFromChoices($usableCoins, $coinsTakenAt, $amountDue);
    }

    /**
     * The shortest way to pay every partial amount once this coin may be used,
     * and how many of it each way takes. Reads only the previous table.
     *
     * @param list<int|null> $previousTable
     *
     * @return array{list<int|null>, list<int>}
     */
    private function fewestCoinsTableWith(Coin $coin, int $stock, array $previousTable): array
    {
        $fewestWithThisCoin = $previousTable;
        $coinsTaken = array_fill(0, count($previousTable), 0);
        for ($partialAmount = 1; $partialAmount < count($previousTable); ++$partialAmount) {
            [$fewestWithThisCoin[$partialAmount], $coinsTaken[$partialAmount]] = $this->fewestCoinsToPay($partialAmount, $coin, $stock, $previousTable);
        }

        return [$fewestWithThisCoin, $coinsTaken];
    }

    /**
     * The fewest coins that pay one partial amount, and how many of this coin
     * they take; null when no combination pays it.
     *
     * @param list<int|null> $previousTable
     *
     * @return array{int|null, int}
     */
    private function fewestCoinsToPay(int $partialAmount, Coin $coin, int $stock, array $previousTable): array
    {
        $value = $coin->minorUnits();
        $fewestCoins = $previousTable[$partialAmount];
        $coinsTaken = 0;
        // From the most units of this (larger) coin down: on a tie, the larger coin wins.
        for ($taken = min($stock, intdiv($partialAmount, $value)); $taken >= 1; --$taken) {
            $coinsForTheRest = $previousTable[$partialAmount - $taken * $value];
            if (null === $coinsForTheRest) {
                continue;
            }
            $candidate = $coinsForTheRest + $taken;
            if (!self::isShorterOrEquallyShortWithLargerCoins($candidate, $taken, $fewestCoins, $coinsTaken)) {
                continue;
            }
            $fewestCoins = $candidate;
            $coinsTaken = $taken;
        }

        return [$fewestCoins, $coinsTaken];
    }

    private static function isShorterOrEquallyShortWithLargerCoins(int $candidate, int $taken, ?int $fewestCoins, int $coinsTaken): bool
    {
        return null === $fewestCoins
            || $candidate < $fewestCoins
            || ($candidate === $fewestCoins && $taken > $coinsTaken);
    }

    /**
     * Walks the recorded choices back from the most valuable coin.
     *
     * @param list<Coin>            $usableCoins
     * @param array<int, array<int, int>> $coinsTakenAt
     */
    private function changeFromChoices(array $usableCoins, array $coinsTakenAt, int $amountDue): CoinCollection
    {
        $change = CoinCollection::empty();
        $remaining = $amountDue;
        for ($coinIndex = count($usableCoins) - 1; $coinIndex >= 0; --$coinIndex) {
            $taken = $coinsTakenAt[$coinIndex][$remaining];
            $change = $change->withAll(CoinCollection::ofCount($usableCoins[$coinIndex], $taken));
            $remaining -= $taken * $usableCoins[$coinIndex]->minorUnits();
        }

        return $change;
    }
}
