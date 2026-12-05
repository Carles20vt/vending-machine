<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence;

use App\Core\Component\Vending\Domain\Cash\CashBox;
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
use UnexpectedValueException;

/**
 * The stored form of a machine: plain arrays of primitives, readable as JSON,
 * shared by the JSON-file and the database adapters. A machine is rebuilt only
 * through `reconstitute`, so a document that breaks an invariant is refused
 * like any other invalid state.
 *
 * The JSON file keeps the version inside the document (`of`, `machineFrom`);
 * the database keeps it in its own column, so the state there has no version
 * (`stateOf`, `machineAtVersion`) and the two can never disagree.
 */
final class MachineStateDocument
{
    /**
     * @return array<string, mixed>
     */
    public static function of(VendingMachine $machine, int $version): array
    {
        return ['machineId' => $machine->id()->toString(), 'version' => $version] + self::stateOf($machine);
    }

    /**
     * @return array<string, mixed>
     */
    public static function stateOf(VendingMachine $machine): array
    {
        return [
            'machineId' => $machine->id()->toString(),
            'denominations' => array_map(
                static fn(Denomination $denomination): array => [
                    'minorUnits' => $denomination->coin()->minorUnits(),
                    'dispensable' => $denomination->isDispensableAsChange(),
                ],
                $machine->coinSet()->denominations(),
            ),
            'slots' => array_map(
                static fn(Slot $slot): array => [
                    'selector' => $slot->selector()->code(),
                    'name' => $slot->product()->name(),
                    'priceMinorUnits' => $slot->product()->price()->minorUnits(),
                    'quantity' => $slot->quantity(),
                    'capacity' => $slot->capacity(),
                ],
                $machine->inventory()->slots(),
            ),
            'coinTubes' => array_map(
                static fn(CoinTube $tube): array => [
                    'minorUnits' => $tube->coin()->minorUnits(),
                    'count' => $tube->count(),
                    'capacity' => $tube->capacity(),
                ],
                $machine->coinTubes()->tubes(),
            ),
            'cashBox' => self::countsOf($machine->cashBox()->coins()),
            'insertedCoins' => self::countsOf($machine->insertedCoins()),
            'maximumBalanceMinorUnits' => $machine->maximumBalance()->minorUnits(),
        ];
    }

    /**
     * @param array<mixed> $document
     *
     * @throws UnexpectedValueException when a field is missing or has the wrong type
     */
    public static function machineFrom(array $document): VendingMachine
    {
        return self::machineAtVersion($document, self::int($document, 'version'));
    }

    /**
     * @param array<mixed> $state
     *
     * @throws UnexpectedValueException when a field is missing or has the wrong type
     */
    public static function machineAtVersion(array $state, int $version): VendingMachine
    {
        return VendingMachine::reconstitute(
            MachineId::fromString(self::string($state, 'machineId')),
            CoinSet::of(...array_map(
                static fn(array $denomination): Denomination => self::bool($denomination, 'dispensable')
                    ? Denomination::dispensable(Coin::ofMinorUnits(self::int($denomination, 'minorUnits')))
                    : Denomination::notDispensable(Coin::ofMinorUnits(self::int($denomination, 'minorUnits'))),
                self::list($state, 'denominations'),
            )),
            Inventory::of(...array_map(
                static fn(array $slot): Slot => Slot::holding(
                    Selector::fromCode(self::string($slot, 'selector')),
                    Product::named(self::string($slot, 'name'), Money::ofMinorUnits(self::int($slot, 'priceMinorUnits'))),
                    self::int($slot, 'quantity'),
                    self::int($slot, 'capacity'),
                ),
                self::list($state, 'slots'),
            )),
            CoinTubes::of(...array_map(
                static fn(array $tube): CoinTube => CoinTube::holding(
                    Coin::ofMinorUnits(self::int($tube, 'minorUnits')),
                    self::int($tube, 'count'),
                    self::int($tube, 'capacity'),
                ),
                self::list($state, 'coinTubes'),
            )),
            CashBox::holding(self::coinsFrom(self::list($state, 'cashBox'))),
            self::coinsFrom(self::list($state, 'insertedCoins')),
            Money::ofMinorUnits(self::int($state, 'maximumBalanceMinorUnits')),
            $version,
        );
    }

    /**
     * @return list<array{minorUnits: int, count: int}>
     */
    private static function countsOf(CoinCollection $coins): array
    {
        return array_map(
            static fn(Coin $coin): array => ['minorUnits' => $coin->minorUnits(), 'count' => $coins->countOf($coin)],
            $coins->distinctCoins(),
        );
    }

    /**
     * @param list<array<mixed>> $counts
     */
    private static function coinsFrom(array $counts): CoinCollection
    {
        $coins = CoinCollection::empty();
        foreach ($counts as $count) {
            $coins = $coins->withAll(CoinCollection::ofCount(Coin::ofMinorUnits(self::int($count, 'minorUnits')), self::int($count, 'count')));
        }

        return $coins;
    }

    /**
     * @param array<mixed> $fields
     *
     * @return list<array<mixed>>
     */
    private static function list(array $fields, string $name): array
    {
        $value = $fields[$name] ?? null;
        $isList = is_array($value) && array_is_list($value);
        if (!$isList) {
            throw new UnexpectedValueException(sprintf('"%s" must be a list.', $name));
        }
        $items = [];
        foreach ($value as $item) {
            if (!is_array($item)) {
                throw new UnexpectedValueException(sprintf('Every item of "%s" must be an object.', $name));
            }
            $items[] = $item;
        }

        return $items;
    }

    /**
     * @param array<mixed> $fields
     */
    private static function int(array $fields, string $name): int
    {
        $value = $fields[$name] ?? null;
        if (!is_int($value)) {
            throw new UnexpectedValueException(sprintf('"%s" must be an integer.', $name));
        }

        return $value;
    }

    /**
     * @param array<mixed> $fields
     */
    private static function string(array $fields, string $name): string
    {
        $value = $fields[$name] ?? null;
        if (!is_string($value)) {
            throw new UnexpectedValueException(sprintf('"%s" must be a string.', $name));
        }

        return $value;
    }

    /**
     * @param array<mixed> $fields
     */
    private static function bool(array $fields, string $name): bool
    {
        $value = $fields[$name] ?? null;
        if (!is_bool($value)) {
            throw new UnexpectedValueException(sprintf('"%s" must be true or false.', $name));
        }

        return $value;
    }
}
