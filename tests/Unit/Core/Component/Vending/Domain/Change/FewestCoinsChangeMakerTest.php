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

    #[Group('BR-12')]
    public function test_it_agrees_with_an_exhaustive_search_on_random_small_stocks(): void
    {
        $changeMaker = new FewestCoinsChangeMaker();
        $random = new \Random\Randomizer(new \Random\Engine\Mt19937(20261204));

        for ($case = 0; $case < 300; ++$case) {
            $stock = [];
            foreach ([1, 2, 3, 5, 7, 10, 25] as $minorUnits) {
                if (0 === $random->getInt(0, 2)) {
                    continue;
                }
                $stock[$minorUnits] = $random->getInt(0, 4);
            }
            $amount = $random->getInt(0, 60);

            $change = $changeMaker->makeChangeFor(Money::ofMinorUnits($amount), $this->stock($stock));
            $fewestCoins = $this->fewestCoinsByExhaustiveSearch($amount, $stock);

            $description = sprintf('amount %d, stock %s', $amount, json_encode($stock));
            self::assertSame($fewestCoins, $change?->count(), $description);
            if (null !== $change) {
                self::assertSame($amount, $change->total()->minorUnits(), $description);
                self::assertTrue($this->stock($stock)->contains($change), $description);
            }
        }
    }

    /**
     * @param array<int, int> $stock
     */
    private function fewestCoinsByExhaustiveSearch(int $amount, array $stock): ?int
    {
        $denominations = array_keys($stock);
        $fewest = null;
        $search = function (int $index, int $remaining, int $coinsUsed) use (&$search, &$fewest, $denominations, $stock): void {
            if (0 === $remaining) {
                $fewest = null === $fewest ? $coinsUsed : min($fewest, $coinsUsed);

                return;
            }
            if ($index === count($denominations)) {
                return;
            }
            $denomination = $denominations[$index];
            for ($count = 0; $count <= $stock[$denomination] && $count * $denomination <= $remaining; ++$count) {
                $search($index + 1, $remaining - $count * $denomination, $coinsUsed + $count);
            }
        };
        $search(0, $amount, 0);

        return $fewest;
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
