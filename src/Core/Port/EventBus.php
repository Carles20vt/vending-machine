<?php

declare(strict_types=1);

namespace App\Core\Port;

use App\Core\SharedKernel\DomainEvent;

/**
 * Delivers domain events to every subscriber. An event may have none.
 * Handlers publish only after the machine has been saved (ADR 0005).
 */
interface EventBus
{
    public function publish(DomainEvent ...$events): void;
}
