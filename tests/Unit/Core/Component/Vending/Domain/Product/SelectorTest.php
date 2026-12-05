<?php

declare(strict_types=1);

namespace App\Tests\Unit\Core\Component\Vending\Domain\Product;

use App\Core\Component\Vending\Domain\Exception\CannotCreateSelector;
use App\Core\Component\Vending\Domain\Product\Selector;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class SelectorTest extends TestCase
{
    public function test_it_is_identified_by_its_code(): void
    {
        self::assertSame('WATER', Selector::fromCode('WATER')->code());
        self::assertTrue(Selector::fromCode('SODA')->equals(Selector::fromCode('SODA')));
        self::assertFalse(Selector::fromCode('SODA')->equals(Selector::fromCode('JUICE')));
    }

    #[DataProvider('invalidCodes')]
    public function test_it_refuses_codes_with_an_invalid_format(string $invalidCode): void
    {
        $this->expectExceptionObject(CannotCreateSelector::becauseFormatIsInvalid($invalidCode));

        Selector::fromCode($invalidCode);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidCodes(): iterable
    {
        yield 'empty' => [''];
        yield 'lower case' => ['water'];
        yield 'console syntax' => ['GET-WATER'];
        yield 'starts with a digit' => ['7UP'];
    }

    public function test_it_describes_itself_by_its_code(): void
    {
        self::assertSame('WATER', Selector::fromCode('WATER')->describe());
    }
}
