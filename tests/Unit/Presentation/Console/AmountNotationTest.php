<?php

declare(strict_types=1);

namespace App\Tests\Unit\Presentation\Console;

use App\Presentation\Console\AmountNotation;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[Group('BR-01')]
final class AmountNotationTest extends TestCase
{
    /**
     * @return iterable<string, array{string, int}>
     */
    public static function amounts(): iterable
    {
        yield 'a coin below the unit' => ['0.25', 25];
        yield 'one decimal' => ['0.5', 50];
        yield 'a whole unit' => ['1', 100];
        yield 'a unit with decimals' => ['1.35', 135];
        yield 'zero' => ['0', 0];
        yield 'leading zeros' => ['00.10', 10];
    }

    #[DataProvider('amounts')]
    public function test_it_reads_an_amount_without_floating_point(string $notation, int $minorUnits): void
    {
        self::assertSame($minorUnits, AmountNotation::minorUnitsOf($notation));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function notAmounts(): iterable
    {
        yield 'three decimals' => ['0.255'];
        yield 'a word' => ['FOO'];
        yield 'negative' => ['-1'];
        yield 'too many digits' => ['12345'];
        yield 'a comma' => ['0,25'];
        yield 'empty' => [''];
        yield 'a dot alone' => ['1.'];
    }

    #[DataProvider('notAmounts')]
    public function test_anything_else_is_not_an_amount(string $notation): void
    {
        self::assertNull(AmountNotation::minorUnitsOf($notation));
    }

    /**
     * @return iterable<string, array{int, string}>
     */
    public static function formats(): iterable
    {
        yield 'a coin' => [5, '0.05'];
        yield 'a dime' => [10, '0.10'];
        yield 'a whole unit' => [100, '1'];
        yield 'two units' => [200, '2'];
        yield 'units with cents' => [135, '1.35'];
    }

    #[DataProvider('formats')]
    public function test_it_writes_an_amount_as_the_spec_does(int $minorUnits, string $notation): void
    {
        self::assertSame($notation, AmountNotation::of($minorUnits));
    }
}
