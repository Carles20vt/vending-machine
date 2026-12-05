<?php

declare(strict_types=1);

namespace App\Tests\Unit\Presentation\Console;

use App\Core\Component\Vending\Domain\Coin\Coin;
use App\Core\Component\Vending\Domain\Product\Selector;
use App\Presentation\Console\ConsoleDispenser;
use App\Tests\Unit\Core\Component\Vending\Domain\Machine\VendingMachineMother;
use PHPUnit\Framework\TestCase;

final class ConsoleDispenserTest extends TestCase
{
    public function test_a_sale_reads_as_the_product_then_the_change(): void
    {
        $dispenser = new ConsoleDispenser();

        $dispenser->dispenseProduct(Selector::fromCode('WATER'));
        $dispenser->dispenseCoins(Coin::ofMinorUnits(25), Coin::ofMinorUnits(10));

        self::assertSame('-> WATER, 0.25, 0.10', $dispenser->takeResponse());
    }

    public function test_returned_coins_keep_the_spec_notation(): void
    {
        $dispenser = new ConsoleDispenser();

        $dispenser->dispenseCoins(Coin::ofMinorUnits(100), Coin::ofMinorUnits(10));

        self::assertSame('-> 1, 0.10', $dispenser->takeResponse());
    }

    public function test_collected_cash_is_listed_from_the_most_valuable_coin(): void
    {
        $dispenser = new ConsoleDispenser();

        $dispenser->handOverCollectedCash(VendingMachineMother::coins(25, 100, 25));

        self::assertSame('-> 1, 0.25, 0.25', $dispenser->takeResponse());
    }

    public function test_taking_the_response_empties_the_tray(): void
    {
        $dispenser = new ConsoleDispenser();
        $dispenser->dispenseProduct(Selector::fromCode('SODA'));

        $dispenser->takeResponse();

        self::assertNull($dispenser->takeResponse());
    }

    public function test_nothing_handed_out_means_no_response(): void
    {
        $dispenser = new ConsoleDispenser();
        $dispenser->dispenseCoins();

        self::assertNull($dispenser->takeResponse());
    }
}
