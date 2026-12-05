<?php

declare(strict_types=1);

namespace App\Presentation\Console;

use App\Core\Component\Vending\Domain\Exception\VendingMachineException;

/**
 * Console input that is not part of the grammar (BR-23). It never reaches the
 * Core; it shares the base class so one presenter handles every refusal.
 */
final class CannotParseAction extends VendingMachineException
{
    public static function becauseTokenIsNotRecognised(string $token): self
    {
        return new self(
            sprintf('The input "%s" is not recognised.', $token),
            'TOKEN_IS_NOT_RECOGNISED',
            ['token' => $token],
        );
    }
}
