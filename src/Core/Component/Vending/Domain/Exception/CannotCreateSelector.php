<?php

declare(strict_types=1);

namespace App\Core\Component\Vending\Domain\Exception;

final class CannotCreateSelector extends VendingMachineException
{
    public static function becauseFormatIsInvalid(string $code): self
    {
        return new self(
            sprintf('"%s" is not a valid selector: use upper-case letters, digits and underscores, starting with a letter.', $code),
            'SELECTOR_FORMAT_IS_INVALID',
            ['code' => $code],
        );
    }
}
