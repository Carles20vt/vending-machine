<?php

declare(strict_types=1);

namespace App\Presentation\Console;

use App\Core\Component\Vending\Domain\Exception\VendingMachineException;

/**
 * The console was given nothing to run: a usage error.
 */
final class CannotRunSequence extends VendingMachineException
{
    public static function becauseSequenceIsEmpty(): self
    {
        return new self('The sequence of actions is empty.', 'SEQUENCE_IS_EMPTY');
    }
}
