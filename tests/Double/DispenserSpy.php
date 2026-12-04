<?php

declare(strict_types=1);

namespace App\Tests\Double;

use App\Core\Component\Vending\Application\Port\Dispenser;
use App\Core\Component\Vending\Domain\Coin\Coin;
use App\Core\Component\Vending\Domain\Coin\CoinCollection;
use App\Core\Component\Vending\Domain\Product\Selector;

/**
 * Records what the machine hands out, in order, as readable lines.
 */
final class DispenserSpy implements Dispenser
{
    /** @var list<string> */
    private array $handedOut = [];

    public function dispenseProduct(Selector $selector): void
    {
        $this->handedOut[] = 'product ' . $selector->code();
    }

    public function dispenseCoins(Coin ...$coins): void
    {
        foreach ($coins as $coin) {
            $this->handedOut[] = 'coin ' . $coin->minorUnits();
        }
    }

    public function handOverCollectedCash(CoinCollection $collectedCash): void
    {
        $this->handedOut[] = 'collected cash ' . $collectedCash->total()->minorUnits();
    }

    /**
     * @return list<string>
     */
    public function handedOut(): array
    {
        return $this->handedOut;
    }
}
