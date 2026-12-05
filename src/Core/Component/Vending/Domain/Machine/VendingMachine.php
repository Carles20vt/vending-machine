<?php

declare(strict_types=1);

namespace App\Core\Component\Vending\Domain\Machine;

use App\Core\Component\Vending\Domain\Cash\CashBox;
use App\Core\Component\Vending\Domain\Cash\CoinTubes;
use App\Core\Component\Vending\Domain\Change\ChangeMaker;
use App\Core\Component\Vending\Domain\Coin\Coin;
use App\Core\Component\Vending\Domain\Coin\CoinCollection;
use App\Core\Component\Vending\Domain\Coin\CoinSet;
use App\Core\Component\Vending\Domain\Event\CoinInserted;
use App\Core\Component\Vending\Domain\Event\CoinsReturned;
use App\Core\Component\Vending\Domain\Event\MachineServiced;
use App\Core\Component\Vending\Domain\Event\ProductVended;
use App\Core\Component\Vending\Domain\Exception\CannotInsertCoin;
use App\Core\Component\Vending\Domain\Exception\CannotInstallMachine;
use App\Core\Component\Vending\Domain\Exception\CannotReconstituteMachine;
use App\Core\Component\Vending\Domain\Exception\CannotSellProduct;
use App\Core\Component\Vending\Domain\Exception\CannotServiceMachine;
use App\Core\Component\Vending\Domain\Money\Money;
use App\Core\Component\Vending\Domain\Product\Inventory;
use App\Core\Component\Vending\Domain\Product\Selector;
use App\Core\Component\Vending\Domain\Product\SlotIsSoldOut;
use App\Core\SharedKernel\AggregateRoot;

/**
 * The vending machine aggregate: the consistency boundary of the balance,
 * the inventory, the coin tubes and the cash box.
 *
 * Every command validates all its rules before changing any state, so a
 * refusal always leaves the machine untouched (ADR 0002). Commands return
 * nothing (strict CQS); what leaves the machine is recorded in domain events.
 */
final class VendingMachine extends AggregateRoot
{
    private function __construct(
        private readonly MachineId $id,
        private readonly CoinSet $coinSet,
        private Inventory $inventory,
        private CoinTubes $coinTubes,
        private CashBox $cashBox,
        private CoinCollection $insertedCoins,
        private readonly Money $maximumBalance,
        private readonly int $version,
    ) {}

    public static function install(
        MachineId $id,
        CoinSet $coinSet,
        Inventory $inventory,
        CoinTubes $coinTubes,
        Money $maximumBalance,
    ): self {
        self::assertConfigurationIsConsistent($coinSet, $coinTubes, $maximumBalance, CannotInstallMachine::class);

        return new self($id, $coinSet, $inventory, $coinTubes, CashBox::empty(), CoinCollection::empty(), $maximumBalance, 0);
    }

    /**
     * Rebuilds a machine from storage. It records no events, and it refuses a
     * state that breaks an invariant, because every machine is loaded this way.
     */
    public static function reconstitute(
        MachineId $id,
        CoinSet $coinSet,
        Inventory $inventory,
        CoinTubes $coinTubes,
        CashBox $cashBox,
        CoinCollection $insertedCoins,
        Money $maximumBalance,
        int $version,
    ): self {
        self::assertConfigurationIsConsistent($coinSet, $coinTubes, $maximumBalance, CannotReconstituteMachine::class);
        foreach ($insertedCoins->distinctCoins() as $insertedCoin) {
            if (!$coinSet->accepts($insertedCoin)) {
                throw CannotReconstituteMachine::becauseInsertedCoinIsNotAccepted($insertedCoin);
            }
        }
        if ($insertedCoins->total()->isGreaterThan($maximumBalance)) {
            throw CannotReconstituteMachine::becauseBalanceExceedsMaximum($insertedCoins->total(), $maximumBalance);
        }
        if ($version < 0) {
            throw CannotReconstituteMachine::becauseVersionIsNegative($version);
        }

        return new self($id, $coinSet, $inventory, $coinTubes, $cashBox, $insertedCoins, $maximumBalance, $version);
    }

    public function insertCoin(Coin $coin): void
    {
        if (!$this->coinSet->accepts($coin)) {
            throw CannotInsertCoin::becauseDenominationIsNotAccepted($coin);
        }
        $newBalance = $this->balance()->add($coin->value());
        if ($newBalance->isGreaterThan($this->maximumBalance)) {
            throw CannotInsertCoin::becauseMaximumBalanceWouldBeExceeded($this->balance(), $this->maximumBalance, $coin);
        }

        $this->insertedCoins = $this->insertedCoins->with($coin);
        $this->record(new CoinInserted($this->id, $coin, $newBalance));
    }

    public function returnCoins(): void
    {
        if ($this->insertedCoins->isEmpty()) {
            return;
        }

        $returnedCoins = $this->insertedCoins;
        $this->insertedCoins = CoinCollection::empty();
        $this->record(new CoinsReturned($this->id, $returnedCoins));
    }

    /**
     * Sells the product under the selector and gives the change (BR-08 to BR-15).
     * The change maker is passed in (double dispatch), so the aggregate holds no service.
     */
    public function selectProduct(Selector $selector, ChangeMaker $changeMaker): void
    {
        $slot = $this->inventory->findSlotFor($selector)
            ?? throw CannotSellProduct::becauseSelectorIsUnknown($selector);
        if (new SlotIsSoldOut()->isSatisfiedBy($slot)) {
            throw CannotSellProduct::becauseProductIsSoldOut($selector);
        }
        $price = $slot->product()->price();
        if ($this->balance()->isLessThan($price)) {
            throw CannotSellProduct::becauseFundsAreInsufficient($this->balance(), $price);
        }
        $changeDue = $this->balance()->subtract($price);
        $coinsAvailableAsChange = $this->coinsAvailableAsChange();
        $change = $changeMaker->makeChangeFor($changeDue, $coinsAvailableAsChange)
            ?? throw CannotSellProduct::becauseExactChangeIsUnavailable($changeDue);
        $isTheProposedChangeValid = $change->total()->equals($changeDue) && $coinsAvailableAsChange->contains($change);
        if (!$isTheProposedChangeValid) {
            throw CannotSellProduct::becauseProposedChangeIsInvalid($changeDue, $change);
        }

        $this->settleSale($change);
        $this->inventory = $this->inventory->with($slot->withOneUnitLess());
        $this->record(new ProductVended($this->id, $selector, $price, $change));
    }

    /**
     * Sets the counts it mentions, empties the cash box and keeps the balance
     * (BR-19, BR-20). The new state is built aside and only assigned once every
     * instruction is valid, so a refusal changes nothing.
     */
    public function service(ServiceInstructions $instructions): void
    {
        $inventory = $this->inventoryAfter($instructions);
        $coinTubes = $this->coinTubesAfter($instructions);
        $collectedCash = $this->cashBox->coins();

        $this->inventory = $inventory;
        $this->coinTubes = $coinTubes;
        $this->cashBox = $this->cashBox->emptied();
        $this->record(new MachineServiced($this->id, $collectedCash));
    }

    /**
     * @throws CannotServiceMachine
     */
    private function inventoryAfter(ServiceInstructions $instructions): Inventory
    {
        $inventory = $this->inventory;
        foreach ($instructions->slotSettings() as [$selector, $units]) {
            $slot = $inventory->findSlotFor($selector)
                ?? throw CannotServiceMachine::becauseSelectorIsUnknown($selector);
            if ($units > $slot->capacity()) {
                throw CannotServiceMachine::becauseUnitsExceedSlotCapacity($selector, $units, $slot->capacity());
            }
            $inventory = $inventory->with($slot->withQuantity($units));
        }

        return $inventory;
    }

    /**
     * @throws CannotServiceMachine
     */
    private function coinTubesAfter(ServiceInstructions $instructions): CoinTubes
    {
        $coinTubes = $this->coinTubes;
        foreach ($instructions->coinTubeSettings() as [$coin, $count]) {
            $tube = $coinTubes->findTubeFor($coin)
                ?? throw CannotServiceMachine::becauseCoinHasNoTube($coin);
            if ($count > $tube->capacity()) {
                throw CannotServiceMachine::becauseCoinsExceedTubeCapacity($coin, $count, $tube->capacity());
            }
            $coinTubes = $coinTubes->with($tube->withCount($count));
        }

        return $coinTubes;
    }

    public function id(): MachineId
    {
        return $this->id;
    }

    public function coinSet(): CoinSet
    {
        return $this->coinSet;
    }

    public function balance(): Money
    {
        return $this->insertedCoins->total();
    }

    public function insertedCoins(): CoinCollection
    {
        return $this->insertedCoins;
    }

    public function inventory(): Inventory
    {
        return $this->inventory;
    }

    public function coinTubes(): CoinTubes
    {
        return $this->coinTubes;
    }

    public function cashBox(): CashBox
    {
        return $this->cashBox;
    }

    public function maximumBalance(): Money
    {
        return $this->maximumBalance;
    }

    public function version(): int
    {
        return $this->version;
    }

    /**
     * Only dispensable coins have a tube, every one of them has one (BR-04),
     * and the maximum balance is positive. Installing and reconstituting share
     * these rules but report them with their own exception class.
     *
     * @param class-string<CannotInstallMachine|CannotReconstituteMachine> $refusal
     */
    private static function assertConfigurationIsConsistent(
        CoinSet $coinSet,
        CoinTubes $coinTubes,
        Money $maximumBalance,
        string $refusal,
    ): void {
        foreach ($coinSet->dispensableCoins() as $dispensableCoin) {
            if (null === $coinTubes->findTubeFor($dispensableCoin)) {
                throw $refusal::becauseCoinHasNoTube($dispensableCoin);
            }
        }
        foreach ($coinTubes->tubes() as $tube) {
            if (!$coinSet->isDispensableAsChange($tube->coin())) {
                throw $refusal::becauseCoinIsNotDispensable($tube->coin());
            }
        }
        if ($maximumBalance->isZero()) {
            throw $refusal::becauseMaximumBalanceIsNotPositive();
        }
    }

    /**
     * The coin tubes plus the inserted coins that can be dispensed (BR-11).
     * The cash box is never a source of change.
     */
    private function coinsAvailableAsChange(): CoinCollection
    {
        return $this->coinTubes->availableCoins()->withAll($this->insertedDispensableCoins());
    }

    /**
     * Settles the coins per denomination (Q3): the change comes first from the
     * inserted coins and only the rest from the tubes; every inserted coin that
     * is kept goes to its tube while there is room, the rest to the cash box.
     * Coins that cannot be dispensed have no tube, so they always overflow.
     */
    private function settleSale(CoinCollection $change): void
    {
        $changeFromInsertedCoins = CoinCollection::empty();
        foreach ($change->distinctCoins() as $coin) {
            $changeFromInsertedCoins = $changeFromInsertedCoins->withAll(CoinCollection::ofCount(
                $coin,
                min($change->countOf($coin), $this->insertedCoins->countOf($coin)),
            ));
        }
        $keptCoins = $this->insertedCoins->without($changeFromInsertedCoins);
        $changeFromTubes = $change->without($changeFromInsertedCoins);

        $deposit = $this->coinTubes->withdraw($changeFromTubes)->deposit($keptCoins);
        $this->coinTubes = $deposit->coinTubes();
        $this->cashBox = $this->cashBox->withCoins($deposit->overflow());
        $this->insertedCoins = CoinCollection::empty();
    }

    private function insertedDispensableCoins(): CoinCollection
    {
        return $this->insertedCoins->filter(
            fn(Coin $coin): bool => $this->coinSet->isDispensableAsChange($coin),
        );
    }
}
