<?php

declare(strict_types=1);

namespace App\Core\Component\Vending\Domain\Cash;

use App\Core\Component\Vending\Domain\Coin\CoinCollection;

/**
 * Outcome of depositing coins into the tubes: the updated tubes, and the
 * coins that did not fit or have no tube, which go to the cash box.
 */
final readonly class CoinDeposit
{
    public function __construct(
        private CoinTubes $coinTubes,
        private CoinCollection $overflow,
    ) {}

    public function coinTubes(): CoinTubes
    {
        return $this->coinTubes;
    }

    public function overflow(): CoinCollection
    {
        return $this->overflow;
    }
}
