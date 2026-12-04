<?php

declare(strict_types=1);

namespace App\Core\Component\Vending\Domain\Change;

use App\Core\Component\Vending\Domain\Coin\CoinCollection;
use App\Core\Component\Vending\Domain\Money\Money;

/**
 * Domain service that decides which of the available coins make up an amount.
 * The policy (fewest coins, preserve scarce coins…) belongs to the implementation.
 */
interface ChangeMaker
{
    /**
     * @return CoinCollection|null the coins that add up to the amount, or null when no combination exists
     */
    public function makeChangeFor(Money $amount, CoinCollection $availableCoins): ?CoinCollection;
}
