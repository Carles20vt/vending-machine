<?php

declare(strict_types=1);

namespace App\Core\Component\Vending\Application\Command;

use App\Core\Component\Vending\Domain\Cash\CoinTube;
use App\Core\Component\Vending\Domain\Cash\CoinTubes;
use App\Core\Component\Vending\Domain\Coin\Coin;
use App\Core\Component\Vending\Domain\Coin\CoinSet;
use App\Core\Component\Vending\Domain\Coin\Denomination;
use App\Core\Component\Vending\Domain\Machine\MachineId;
use App\Core\Component\Vending\Domain\Machine\VendingMachine;
use App\Core\Component\Vending\Domain\Machine\VendingMachineRepository;
use App\Core\Component\Vending\Domain\Money\Money;
use App\Core\Component\Vending\Domain\Product\Inventory;
use App\Core\Component\Vending\Domain\Product\Product;
use App\Core\Component\Vending\Domain\Product\Selector;
use App\Core\Component\Vending\Domain\Product\Slot;

/**
 * Installing records no event, so there is nothing to publish. The repository
 * refuses an id that is already stored.
 */
final readonly class InstallMachineHandler
{
    public function __construct(private VendingMachineRepository $repository) {}

    public function __invoke(InstallMachine $command): void
    {
        $machine = VendingMachine::install(
            MachineId::fromString($command->machineId),
            CoinSet::of(...array_map(
                static fn(array $denomination): Denomination => $denomination['dispensable']
                    ? Denomination::dispensable(Coin::ofMinorUnits($denomination['minorUnits']))
                    : Denomination::notDispensable(Coin::ofMinorUnits($denomination['minorUnits'])),
                $command->denominations,
            )),
            Inventory::of(...array_map(
                static fn(array $slot): Slot => Slot::holding(
                    Selector::fromCode($slot['selector']),
                    Product::named($slot['name'], Money::ofMinorUnits($slot['priceMinorUnits'])),
                    $slot['quantity'],
                    $slot['capacity'],
                ),
                $command->slots,
            )),
            CoinTubes::of(...array_map(
                static fn(array $tube): CoinTube => CoinTube::holding(Coin::ofMinorUnits($tube['minorUnits']), $tube['count'], $tube['capacity']),
                $command->coinTubes,
            )),
            Money::ofMinorUnits($command->maximumBalanceMinorUnits),
        );

        $this->repository->save($machine);
    }
}
