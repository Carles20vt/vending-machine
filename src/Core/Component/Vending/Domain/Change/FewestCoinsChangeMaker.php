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
            $value = $coin->minorUnits();
            $stock = $availableCoins->countOf($coin);
            $fewestWithThisCoin = $fewestCoinsFor;
            $coinsTakenAt[$coinIndex] = array_fill(0, $amountDue + 1, 0);

            for ($partialAmount = 1; $partialAmount <= $amountDue; ++$partialAmount) {
                $maximumTaken = min($stock, intdiv($partialAmount, $value));
                // From the most units of this (larger) coin down: on a tie, the larger coin wins.
                for ($taken = $maximumTaken; $taken >= 1; --$taken) {
                    $coinsForTheRest = $fewestCoinsFor[$partialAmount - $taken * $value];
                    if (null === $coinsForTheRest) {
                        continue;
                    }
                    $candidate = $coinsForTheRest + $taken;
                    $currentBest = $fewestWithThisCoin[$partialAmount];
                    if (null === $currentBest || $candidate < $currentBest
                        || ($candidate === $currentBest && $taken > $coinsTakenAt[$coinIndex][$partialAmount])) {
                        $fewestWithThisCoin[$partialAmount] = $candidate;
                        $coinsTakenAt[$coinIndex][$partialAmount] = $taken;
                    }
                }
            }
            $fewestCoinsFor = $fewestWithThisCoin;
        }

        if (null === $fewestCoinsFor[$amountDue]) {
            return null;
        }

        return $this->changeFromChoices($usableCoins, $coinsTakenAt, $amountDue);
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
