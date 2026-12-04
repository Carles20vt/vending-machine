<?php

declare(strict_types=1);

namespace App\Core\Component\Vending\Domain\Cash;

use App\Core\Component\Vending\Domain\Coin\CoinCollection;

/**
 * Collects the coins that do not go to a coin tube. Its coins are never
 * used as change (BR-11), only collected by the service person (BR-20).
 */
final readonly class CashBox
{
    private function __construct(private CoinCollection $coins) {}

    public static function empty(): self
    {
        return new self(CoinCollection::empty());
    }

    public static function holding(CoinCollection $coins): self
    {
        return new self($coins);
    }

    public function withCoins(CoinCollection $coins): self
    {
        return new self($this->coins->withAll($coins));
    }

    public function emptied(): self
    {
        return self::empty();
    }

    public function coins(): CoinCollection
    {
        return $this->coins;
    }
}
