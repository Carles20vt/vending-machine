<?php

declare(strict_types=1);

namespace App\Core\Component\Vending\Application\Port;

use App\Core\Component\Vending\Domain\Coin\Coin;
use App\Core\Component\Vending\Domain\Coin\CoinCollection;
use App\Core\Component\Vending\Domain\Product\Selector;

/**
 * The physical outputs of the machine. A driven port: the console prints them,
 * real hardware would move them.
 */
interface Dispenser
{
    public function dispenseProduct(Selector $selector): void;

    /**
     * Hands out the coins in the order given.
     */
    public function dispenseCoins(Coin ...$coins): void;

    public function handOverCollectedCash(CoinCollection $collectedCash): void;
}
