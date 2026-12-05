<?php

declare(strict_types=1);

namespace App\Presentation\Console;

use App\Core\Component\Vending\Application\Port\Dispenser;
use App\Core\Component\Vending\Domain\Coin\Coin;
use App\Core\Component\Vending\Domain\Coin\CoinCollection;
use App\Core\Component\Vending\Domain\Product\Selector;

/**
 * The console's dispenser tray. The subscriber puts what leaves the machine in
 * it during an action; the console takes it out as one response line after
 * the action, so products, change and given-back coins share one output path.
 */
final class ConsoleDispenser implements Dispenser
{
    /** @var list<string> */
    private array $tray = [];

    public function dispenseProduct(Selector $selector): void
    {
        $this->tray[] = $selector->code();
    }

    public function dispenseCoins(Coin ...$coins): void
    {
        foreach ($coins as $coin) {
            $this->tray[] = AmountNotation::of($coin->minorUnits());
        }
    }

    public function handOverCollectedCash(CoinCollection $collectedCash): void
    {
        $this->dispenseCoins(...$collectedCash->inDescendingValue());
    }

    /**
     * @return string|null "-> SODA" or "-> WATER, 0.25, 0.10"; null when nothing was handed out
     */
    public function takeResponse(): ?string
    {
        if ([] === $this->tray) {
            return null;
        }
        $response = '-> ' . implode(', ', $this->tray);
        $this->tray = [];

        return $response;
    }
}
