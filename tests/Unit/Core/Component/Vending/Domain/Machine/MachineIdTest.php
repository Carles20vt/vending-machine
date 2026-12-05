<?php

declare(strict_types=1);

namespace App\Tests\Unit\Core\Component\Vending\Domain\Machine;

use App\Core\Component\Vending\Domain\Exception\CannotCreateMachineId;
use App\Core\Component\Vending\Domain\Machine\MachineId;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class MachineIdTest extends TestCase
{
    public function test_it_is_compared_by_value(): void
    {
        self::assertSame('lobby-2', MachineId::fromString('lobby-2')->toString());
        self::assertTrue(MachineId::fromString('lobby-2')->equals(MachineId::fromString('lobby-2')));
    }

    #[DataProvider('unsafeIdentifiers')]
    public function test_it_refuses_identifiers_that_are_not_safe_as_storage_keys(string $unsafeIdentifier): void
    {
        $this->expectExceptionObject(CannotCreateMachineId::becauseFormatIsInvalid($unsafeIdentifier));

        MachineId::fromString($unsafeIdentifier);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function unsafeIdentifiers(): iterable
    {
        yield 'empty' => [''];
        yield 'path traversal' => ['../machine'];
        yield 'upper case' => ['Lobby'];
        yield 'too long' => [str_repeat('a', 65)];
    }

    public function test_it_describes_itself_by_its_value(): void
    {
        self::assertSame('machine-1', MachineId::fromString('machine-1')->describe());
    }
}
