<?php

declare(strict_types=1);

namespace App\Tests\Unit\Core\Component\Vending\Domain\Change;

use App\Core\Component\Vending\Domain\Change\FewestCoinsChangeMaker;
use App\Core\Component\Vending\Domain\Coin\Coin;
use App\Core\Component\Vending\Domain\Coin\CoinCollection;
use App\Core\Component\Vending\Domain\Money\Money;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Random\Engine\Mt19937;
use Random\Randomizer;

final class FewestCoinsChangeMakerTest extends TestCase
{
    /**
     * @param array<int, int> $availableCountsByMinorUnits
     * @param list<int>|null  $expectedChange
     */
    #[DataProvider('changeCases')]
    #[Group('BR-12')]
    public function test_it_makes_change_with_the_fewest_available_coins(
        int $amount,
        array $availableCountsByMinorUnits,
        ?array $expectedChange,
    ): void {
        $change = new FewestCoinsChangeMaker()->makeChangeFor(
            Money::ofMinorUnits($amount),
            $this->stock($availableCountsByMinorUnits),
        );

        self::assertEquals(
            null === $expectedChange ? null : $this->coins(...$expectedChange)->inDescendingValue(),
            $change?->inDescendingValue(),
        );
    }

    /**
     * @return iterable<string, array{int, array<int, int>, list<int>|null}>
     */
    public static function changeCases(): iterable
    {
        yield 'no change due' => [0, [25 => 1], []];
        yield 'challenge example 3: 0.35 from full tubes' => [35, [25 => 10, 10 => 10, 5 => 10], [25, 10]];
        yield 'single coin' => [25, [25 => 1, 10 => 5], [25]];
        yield 'falls back to smaller coins when a tube is short' => [50, [25 => 1, 10 => 2, 5 => 1], [25, 10, 10, 5]];
        yield 'not enough money in stock' => [35, [25 => 1, 5 => 1], null];
        yield 'enough money but no exact combination' => [35, [25 => 2], null];
        yield 'empty stock' => [5, [], null];
    }

    #[Group('BR-12')]
    #[Group('AC-07')]
    public function test_it_avoids_the_greedy_dead_end(): void
    {
        $change = new FewestCoinsChangeMaker()->makeChangeFor(Money::ofMinorUnits(30), $this->stock([25 => 1, 10 => 3]));

        self::assertEquals($this->coins(10, 10, 10)->inDescendingValue(), $change?->inDescendingValue());
    }

    #[Group('BR-12')]
    public function test_among_equally_short_combinations_it_prefers_larger_coins(): void
    {
        $change = new FewestCoinsChangeMaker()->makeChangeFor(Money::ofMinorUnits(4), $this->stock([3 => 5, 2 => 5, 1 => 5]));

        self::assertEquals($this->coins(3, 1)->inDescendingValue(), $change?->inDescendingValue());
    }

    /**
     * The exhaustive search applies ADR 0004 on its own: fewest coins first,
     * then more coins of the larger denominations. Exact coins are compared, so
     * the tie-break is checked on every case where combinations tie, and the
     * test asserts that enough cases do.
     */
    #[Group('BR-12')]
    public function test_it_agrees_with_an_exhaustive_search_on_random_small_stocks(): void
    {
        $changeMaker = new FewestCoinsChangeMaker();
        $random = new Randomizer(new Mt19937(20261204));

        $casesWithATie = 0;

        for ($case = 0; $case < 1000; ++$case) {
            $stock = [];
            foreach ([1, 2, 3, 5, 7, 10, 25] as $minorUnits) {
                if (0 === $random->getInt(0, 2)) {
                    continue;
                }
                $stock[$minorUnits] = $random->getInt(0, 4);
            }
            // Mostly amounts the stock can pay, and a few just above what it holds.
            $amount = $random->getInt(0, self::valueOf($stock) + 10);

            $change = $changeMaker->makeChangeFor(Money::ofMinorUnits($amount), $this->stock($stock));
            [$expectedChange, $isATie] = $this->preferredChangeByExhaustiveSearch($amount, $stock);
            $casesWithATie += $isATie ? 1 : 0;

            $description = sprintf('amount %d, stock %s', $amount, json_encode($stock));
            self::assertSame(
                $expectedChange,
                null === $change ? null : array_map(static fn(Coin $coin): int => $coin->minorUnits(), $change->inDescendingValue()),
                $description,
            );
        }
        self::assertGreaterThanOrEqual(50, $casesWithATie, 'Too few cases exercise the tie-break.');
    }

    /**
     * Tries every combination the stock allows and keeps the preferred one:
     * the shortest, and among those the one with larger coins at the first
     * difference (PHP compares lists of one length element by element).
     *
     * @param array<int, int> $stock count by minor units
     *
     * @return array{list<int>|null, bool} the coins from the most valuable, or null when none pays
     *                                     the amount; and whether another combination is as short
     */
    private function preferredChangeByExhaustiveSearch(int $amount, array $stock): array
    {
        $denominations = array_keys($stock);
        rsort($denominations);
        $payingCombinations = [];
        self::searchCombinations($denominations, $stock, 0, $amount, [], $payingCombinations);
        if ([] === $payingCombinations) {
            return [null, false];
        }
        $fewestCoins = min(array_map(count(...), $payingCombinations));
        $shortest = array_values(array_filter($payingCombinations, static fn(array $coins): bool => count($coins) === $fewestCoins));
        rsort($shortest);

        return [$shortest[0], count($shortest) > 1];
    }

    /**
     * @param list<int>       $denominations      from the most valuable
     * @param array<int, int> $stock
     * @param list<int>       $coins              chosen so far, from the most valuable
     * @param list<list<int>> $payingCombinations every combination that pays the amount
     */
    private static function searchCombinations(array $denominations, array $stock, int $index, int $remaining, array $coins, array &$payingCombinations): void
    {
        if (0 === $remaining) {
            $payingCombinations[] = $coins;

            return;
        }
        if ($index === count($denominations)) {
            return;
        }
        $denomination = $denominations[$index];
        for ($count = 0; $count <= $stock[$denomination] && $count * $denomination <= $remaining; ++$count) {
            self::searchCombinations($denominations, $stock, $index + 1, $remaining - $count * $denomination, [...$coins, ...array_fill(0, $count, $denomination)], $payingCombinations);
        }
    }

    /**
     * @param array<int, int> $countsByMinorUnits
     */
    private static function valueOf(array $countsByMinorUnits): int
    {
        return array_sum(array_map(static fn(int $minorUnits, int $count): int => $minorUnits * $count, array_keys($countsByMinorUnits), $countsByMinorUnits));
    }

    /**
     * @param array<int, int> $countsByMinorUnits
     */
    private function stock(array $countsByMinorUnits): CoinCollection
    {
        $stock = CoinCollection::empty();
        foreach ($countsByMinorUnits as $minorUnits => $count) {
            $stock = $stock->withAll(CoinCollection::ofCount(Coin::ofMinorUnits($minorUnits), $count));
        }

        return $stock;
    }

    private function coins(int ...$minorUnits): CoinCollection
    {
        return CoinCollection::of(...array_map(Coin::ofMinorUnits(...), $minorUnits));
    }
}
