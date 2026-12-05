<?php

declare(strict_types=1);

namespace App\Infrastructure\Bus\Messenger;

use App\Core\Port\Command;
use App\Core\Port\CommandBus;
use Symfony\Component\Messenger\Exception\HandlerFailedException;
use Symfony\Component\Messenger\MessageBusInterface;

final readonly class MessengerCommandBus implements CommandBus
{
    public function __construct(private MessageBusInterface $messageBus) {}

    public function dispatch(Command $command): void
    {
        try {
            $this->messageBus->dispatch($command);
        } catch (HandlerFailedException $failure) {
            throw HandlerFailure::originalExceptionOf($failure);
        }
    }
}
