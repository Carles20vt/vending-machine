<?php

declare(strict_types=1);

namespace App\Tests\Unit\Core\Component\Vending\Domain\Machine;

use App\Core\Component\Vending\Domain\Cash\CoinTube;
use App\Core\Component\Vending\Domain\Cash\CoinTubes;
use App\Core\Component\Vending\Domain\Coin\Coin;
use App\Core\Component\Vending\Domain\Coin\CoinCollection;
use App\Core\Component\Vending\Domain\Coin\CoinSet;
use App\Core\Component\Vending\Domain\Coin\Denomination;
use App\Core\Component\Vending\Domain\Machine\MachineId;
use App\Core\Component\Vending\Domain\Machine\VendingMachine;
use App\Core\Component\Vending\Domain\Money\Money;
use App\Core\Component\Vending\Domain\Product\Inventory;
use App\Core\Component\Vending\Domain\Product\Product;
use App\Core\Component\Vending\Domain\Product\Selector;
use App\Core\Component\Vending\Domain\Product\Slot;

/**
 * Builds machines with the defaults of spec 0001: the challenge coin set
 * (0.05, 0.10, 0.25 dispensable; 1 not), Water 0.65, Juice 1.00, Soda 1.50,
 * slots of 10 units, tubes of 50 coins and a maximum balance of 5.00.
 */
final class VendingMachineMother
{
    public const int SLOT_CAPACITY = 10;
    public const int TUBE_CAPACITY = 50;

    /**
     * @param array<string, int> $unitsBySelector
     * @param array<int, int>    $coinsInTubesByMinorUnits
     */
    public static function installed(
        array $unitsBySelector = ['WATER' => 10, 'JUICE' => 10, 'SODA' => 10],
        array $coinsInTubesByMinorUnits = [25 => 10, 10 => 10, 5 => 10],
        int $maximumBalance = 500,
    ): VendingMachine {
        $machine = VendingMachine::install(
            MachineId::fromString('machine-1'),
            self::challengeCoinSet(),
            self::inventory($unitsBySelector),
            self::coinTubes($coinsInTubesByMinorUnits),
            Money::ofMinorUnits($maximumBalance),
        );
        $machine->pullDomainEvents();

        return $machine;
    }

    public static function challengeCoinSet(): CoinSet
    {
        return CoinSet::of(
            Denomination::dispensable(Coin::ofMinorUnits(5)),
            Denomination::dispensable(Coin::ofMinorUnits(10)),
            Denomination::dispensable(Coin::ofMinorUnits(25)),
            Denomination::notDispensable(Coin::ofMinorUnits(100)),
        );
    }

    public static function euroCoinSet(): CoinSet
    {
        return CoinSet::of(...array_map(
            static fn(int $minorUnits): Denomination => Denomination::dispensable(Coin::ofMinorUnits($minorUnits)),
            [5, 10, 20, 50, 100, 200],
        ));
    }

    /**
     * @param array<string, int> $unitsBySelector
     */
    public static function inventory(array $unitsBySelector): Inventory
    {
        $catalogue = ['WATER' => ['Water', 65], 'JUICE' => ['Juice', 100], 'SODA' => ['Soda', 150]];
        $slots = [];
        foreach ($unitsBySelector as $code => $units) {
            [$name, $price] = $catalogue[$code];
            $slots[] = Slot::holding(Selector::fromCode($code), Product::named($name, Money::ofMinorUnits($price)), $units, self::SLOT_CAPACITY);
        }

        return Inventory::of(...$slots);
    }

    /**
     * @param array<int, int> $coinsByMinorUnits
     */
    public static function coinTubes(array $coinsByMinorUnits): CoinTubes
    {
        return CoinTubes::of(...array_map(
            static fn(int $minorUnits, int $count): CoinTube => CoinTube::holding(Coin::ofMinorUnits($minorUnits), $count, self::TUBE_CAPACITY),
            array_keys($coinsByMinorUnits),
            $coinsByMinorUnits,
        ));
    }

    public static function coins(int ...$minorUnits): CoinCollection
    {
        return CoinCollection::of(...array_map(Coin::ofMinorUnits(...), $minorUnits));
    }

    public static function insertCoins(VendingMachine $machine, int ...$minorUnits): void
    {
        foreach ($minorUnits as $coinValue) {
            $machine->insertCoin(Coin::ofMinorUnits($coinValue));
        }
        $machine->pullDomainEvents();
    }
}
