<?php

declare(strict_types=1);

namespace App\Core\Component\Vending\Domain\Product;

use App\Core\Component\Vending\Domain\Exception\CannotCreateSelector;

/**
 * The button that identifies a product, such as WATER. Console syntax such
 * as GET-WATER belongs to the presentation layer, not here.
 */
final readonly class Selector
{
    private const string VALID_FORMAT = '/^[A-Z][A-Z0-9_]*$/';

    private function __construct(private string $code)
    {
        if (1 !== preg_match(self::VALID_FORMAT, $code)) {
            throw CannotCreateSelector::becauseFormatIsInvalid($code);
        }
    }

    public static function fromCode(string $code): self
    {
        return new self($code);
    }

    public function code(): string
    {
        return $this->code;
    }

    /**
     * For messages and logs: the selector code ("WATER").
     */
    public function describe(): string
    {
        return $this->code;
    }

    public function equals(self $other): bool
    {
        return $this->code === $other->code;
    }
}
