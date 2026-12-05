<?php

declare(strict_types=1);

namespace App\Core\Component\Vending\Domain\Machine;

use App\Core\Component\Vending\Domain\Exception\CannotCreateMachineId;

/**
 * Identity of a vending machine. Its format is strict because adapters use it
 * as a storage key or file name (AR-12).
 */
final readonly class MachineId
{
    private const string VALID_FORMAT = '/^[a-z0-9][a-z0-9-]{0,63}$/';

    private function __construct(private string $value)
    {
        if (1 !== preg_match(self::VALID_FORMAT, $value)) {
            throw CannotCreateMachineId::becauseFormatIsInvalid($value);
        }
    }

    public static function fromString(string $value): self
    {
        return new self($value);
    }

    public function toString(): string
    {
        return $this->value;
    }

    /**
     * For messages and logs: the id as it is ("default").
     */
    public function describe(): string
    {
        return $this->value;
    }

    public function equals(self $other): bool
    {
        return $this->value === $other->value;
    }
}
