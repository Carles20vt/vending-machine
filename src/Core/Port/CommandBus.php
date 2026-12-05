<?php

declare(strict_types=1);

namespace App\Core\Port;

/**
 * Sends a command to its single handler. Commands change state and return
 * nothing (strict CQS); a refusal arrives as the domain's named exception.
 */
interface CommandBus
{
    public function dispatch(Command $command): void;
}
