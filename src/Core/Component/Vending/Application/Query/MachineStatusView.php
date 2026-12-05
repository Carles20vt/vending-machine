<?php

declare(strict_types=1);

namespace App\Core\Component\Vending\Application\Query;

/**
 * What a reader needs to show the machine, in primitives: no domain object
 * leaks to the adapter, and nothing in it can change the machine.
 */
final readonly class MachineStatusView
{
    /**
     * @param list<int>            $insertedCoinsInMinorUnits from the most valuable
     * @param list<SlotStatus>     $slots
     * @param list<string>         $selectorsInStock          the selectors whose slot has units left, in slot order
     * @param list<CoinTubeStatus> $coinTubes                 from the most valuable coin
     * @param list<int>            $cashBoxCoinsInMinorUnits  from the most valuable
     */
    public function __construct(
        public int $balanceMinorUnits,
        public array $insertedCoinsInMinorUnits,
        public array $slots,
        public array $selectorsInStock,
        public array $coinTubes,
        public array $cashBoxCoinsInMinorUnits,
        public int $maximumBalanceMinorUnits,
    ) {}
}
