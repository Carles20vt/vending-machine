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

    /**
     * A SERVICE that sets one slot or coin tube twice, written the same way or not
     * ("0.10" and "0.1"): the intended count is ambiguous, so nothing is applied.
     */
    public static function becauseServiceTargetIsRepeated(string $token, string $target): self
    {
        return new self(
            sprintf('The input "%s" sets %s more than once.', $token, $target),
            'SERVICE_TARGET_IS_REPEATED',
            ['token' => $token, 'target' => $target],
        );
    }
}
