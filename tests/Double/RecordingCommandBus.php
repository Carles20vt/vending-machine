<?php

declare(strict_types=1);

namespace App\Tests\Double;

use App\Core\Port\CommandBus;
use Throwable;

/**
 * A command bus that records what it is given and can fail with a set exception.
 */
final class RecordingCommandBus implements CommandBus
{
    /** @var list<object> */
    public array $dispatched = [];

    public function __construct(private readonly ?Throwable $failure) {}

    public function dispatch(object $command): void
    {
        $this->dispatched[] = $command;
        if (null !== $this->failure) {
            throw $this->failure;
        }
    }
}
