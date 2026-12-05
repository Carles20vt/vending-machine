<?php

declare(strict_types=1);

namespace App\Tests\Unit\Core\Component\Vending\Domain\Money;

use App\Core\Component\Vending\Domain\Exception\CannotCreateMoney;
use App\Core\Component\Vending\Domain\Money\Money;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[Group('BR-01')]
final class MoneyTest extends TestCase
{
    public function test_it_keeps_the_amount_in_minor_units(): void
    {
        self::assertSame(65, Money::ofMinorUnits(65)->minorUnits());
    }

    public function test_zero_is_an_amount_without_minor_units(): void
    {
        self::assertTrue(Money::zero()->isZero());
        self::assertFalse(Money::ofMinorUnits(5)->isZero());
    }

    public function test_it_cannot_be_negative(): void
    {
        $this->expectExceptionObject(CannotCreateMoney::becauseAmountIsNegative(-5));

        Money::ofMinorUnits(-5);
    }

    public function test_it_adds_amounts(): void
    {
        self::assertTrue(Money::ofMinorUnits(100)->add(Money::ofMinorUnits(25))->equals(Money::ofMinorUnits(125)));
    }

    public function test_it_subtracts_amounts(): void
    {
        self::assertTrue(Money::ofMinorUnits(100)->subtract(Money::ofMinorUnits(65))->equals(Money::ofMinorUnits(35)));
    }

    public function test_subtracting_a_larger_amount_is_refused(): void
    {
        $this->expectExceptionObject(CannotCreateMoney::becauseAmountIsNegative(-35));

        Money::ofMinorUnits(65)->subtract(Money::ofMinorUnits(100));
    }

    public function test_it_compares_amounts(): void
    {
        $quarter = Money::ofMinorUnits(25);
        $dime = Money::ofMinorUnits(10);

        self::assertTrue($quarter->isGreaterThan($dime));
        self::assertFalse($dime->isGreaterThan($quarter));
        self::assertTrue($dime->isLessThan($quarter));
        self::assertFalse($quarter->isLessThan($quarter));
        self::assertTrue($quarter->equals(Money::ofMinorUnits(25)));
    }

    public function test_the_refusal_exposes_a_stable_error_code_and_its_context(): void
    {
        $refusal = CannotCreateMoney::becauseAmountIsNegative(-5);

        self::assertSame('MONEY_AMOUNT_IS_NEGATIVE', $refusal->errorCode());
        self::assertSame(['minorUnits' => -5], $refusal->context());
        self::assertSame('Money cannot be negative, got -5 minor units.', $refusal->getMessage());
    }

    /**
     * @return iterable<string, array{int, string}>
     */
    public static function descriptions(): iterable
    {
        yield 'cents only' => [5, '0.05'];
        yield 'units and cents' => [150, '1.50'];
        yield 'whole units keep their decimals' => [100, '1.00'];
        yield 'zero' => [0, '0.00'];
    }

    #[DataProvider('descriptions')]
    public function test_it_describes_itself_in_units_with_two_decimals(int $minorUnits, string $description): void
    {
        self::assertSame($description, Money::ofMinorUnits($minorUnits)->describe());
    }
}
