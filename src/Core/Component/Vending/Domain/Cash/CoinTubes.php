<?php

declare(strict_types=1);

namespace App\Core\Component\Vending\Domain\Cash;

use App\Core\Component\Vending\Domain\Coin\Coin;
use App\Core\Component\Vending\Domain\Coin\CoinCollection;
use App\Core\Component\Vending\Domain\Exception\CannotDefineCoinTubes;
use App\Core\Component\Vending\Domain\Exception\CannotRemoveCoins;
use App\Core\Component\Vending\Domain\Exception\CannotReplaceCoinTube;

/**
 * The coin tubes of the machine, one per dispensable denomination.
 */
final readonly class CoinTubes
{
    /**
     * @param array<int, CoinTube> $tubesByMinorUnits
     */
    private function __construct(private array $tubesByMinorUnits) {}

    public static function of(CoinTube ...$tubes): self
    {
        $tubesByMinorUnits = [];
        foreach ($tubes as $tube) {
            $minorUnits = $tube->coin()->minorUnits();
            if (isset($tubesByMinorUnits[$minorUnits])) {
                throw CannotDefineCoinTubes::becauseCoinHasMoreThanOneTube($tube->coin());
            }
            $tubesByMinorUnits[$minorUnits] = $tube;
        }
        krsort($tubesByMinorUnits);

        return new self($tubesByMinorUnits);
    }

    public function findTubeFor(Coin $coin): ?CoinTube
    {
        return $this->tubesByMinorUnits[$coin->minorUnits()] ?? null;
    }

    /**
     * Replaces the tube of the same coin. The set of tubes is fixed at installation.
     */
    public function with(CoinTube $tube): self
    {
        if (null === $this->findTubeFor($tube->coin())) {
            throw CannotReplaceCoinTube::becauseCoinHasNoTube($tube->coin());
        }
        $tubesByMinorUnits = $this->tubesByMinorUnits;
        $tubesByMinorUnits[$tube->coin()->minorUnits()] = $tube;

        return new self($tubesByMinorUnits);
    }

    public function availableCoins(): CoinCollection
    {
        $availableCoins = CoinCollection::empty();
        foreach ($this->tubesByMinorUnits as $tube) {
            $availableCoins = $availableCoins->withAll($tube->coins());
        }

        return $availableCoins;
    }

    public function withdraw(CoinCollection $coins): self
    {
        if (!$this->availableCoins()->contains($coins)) {
            throw CannotRemoveCoins::becauseTheyAreNotInTheCollection($coins);
        }

        $tubes = $this;
        foreach ($coins->distinctCoins() as $coin) {
            $tube = $this->tubesByMinorUnits[$coin->minorUnits()];
            $tubes = $tubes->with($tube->withCount($tube->count() - $coins->countOf($coin)));
        }

        return $tubes;
    }

    public function deposit(CoinCollection $coins): CoinDeposit
    {
        $tubes = $this;
        $overflow = CoinCollection::empty();
        foreach ($coins->distinctCoins() as $coin) {
            $tube = $this->tubesByMinorUnits[$coin->minorUnits()] ?? null;
            $countToDeposit = $coins->countOf($coin);
            if (null === $tube) {
                $overflow = $overflow->withAll(CoinCollection::ofCount($coin, $countToDeposit));

                continue;
            }
            $countThatFits = min($countToDeposit, $tube->roomLeft());
            $tubes = $tubes->with($tube->withCount($tube->count() + $countThatFits));
            $overflow = $overflow->withAll(CoinCollection::ofCount($coin, $countToDeposit - $countThatFits));
        }

        return new CoinDeposit($tubes, $overflow);
    }

    /**
     * @return list<CoinTube> from the most valuable denomination
     */
    public function tubes(): array
    {
        return array_values($this->tubesByMinorUnits);
    }
}
