<?php

declare(strict_types=1);

namespace App\Core\Component\Vending\Application\Query;

use App\Core\Component\Vending\Domain\Cash\CoinTube;
use App\Core\Component\Vending\Domain\Coin\Coin;
use App\Core\Component\Vending\Domain\Coin\CoinCollection;
use App\Core\Component\Vending\Domain\Machine\MachineId;
use App\Core\Component\Vending\Domain\Machine\VendingMachineRepository;
use App\Core\Component\Vending\Domain\Product\Slot;
use App\Core\Component\Vending\Domain\Product\SlotIsSoldOut;

/**
 * A direct read view: it maps the aggregate's read accessors, calls no
 * command and saves nothing. A separate read store is not needed here.
 *
 * Sold out and in stock come from the same rule the sale is refused with,
 * SlotIsSoldOut (ADR 0011), so the status and the sale cannot disagree.
 */
final readonly class GetMachineStatusHandler
{
    public function __construct(private VendingMachineRepository $repository) {}

    public function __invoke(GetMachineStatus $query): MachineStatusView
    {
        $machine = $this->repository->get(MachineId::fromString($query->machineId));
        $isSoldOut = new SlotIsSoldOut();

        return new MachineStatusView(
            $machine->balance()->minorUnits(),
            self::minorUnitsOf($machine->insertedCoins()),
            array_map(
                static fn(Slot $slot): SlotStatus => new SlotStatus(
                    $slot->selector()->code(),
                    $slot->product()->name(),
                    $slot->product()->price()->minorUnits(),
                    $slot->quantity(),
                    $slot->capacity(),
                    $isSoldOut->isSatisfiedBy($slot),
                ),
                $machine->inventory()->slots(),
            ),
            array_map(
                static fn(Slot $slot): string => $slot->selector()->code(),
                $machine->inventory()->slotsSatisfying($isSoldOut->not()),
            ),
            array_map(
                static fn(CoinTube $tube): CoinTubeStatus => new CoinTubeStatus($tube->coin()->minorUnits(), $tube->count(), $tube->capacity()),
                $machine->coinTubes()->tubes(),
            ),
            self::minorUnitsOf($machine->cashBox()->coins()),
            $machine->maximumBalance()->minorUnits(),
        );
    }

    /**
     * @return list<int>
     */
    private static function minorUnitsOf(CoinCollection $coins): array
    {
        return array_map(static fn(Coin $coin): int => $coin->minorUnits(), $coins->inDescendingValue());
    }
}
