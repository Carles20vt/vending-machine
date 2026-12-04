<?php

declare(strict_types=1);

namespace App\Core\Component\Vending\Domain\Exception;

final class CannotCreateProduct extends VendingMachineException
{
    public static function becauseNameIsEmpty(): self
    {
        return new self('A product needs a name.', 'PRODUCT_NAME_IS_EMPTY');
    }

    public static function becausePriceIsNotPositive(string $name): self
    {
        return new self(
            sprintf('The product "%s" needs a positive price.', $name),
            'PRODUCT_PRICE_IS_NOT_POSITIVE',
            ['product' => $name],
        );
    }
}
