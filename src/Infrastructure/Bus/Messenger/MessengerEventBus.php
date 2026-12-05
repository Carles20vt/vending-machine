<?php

declare(strict_types=1);

namespace App\Infrastructure\Bus\Messenger;

use App\Core\Port\EventBus;
use App\Core\SharedKernel\DomainEvent;
use Symfony\Component\Messenger\Exception\HandlerFailedException;
use Symfony\Component\Messenger\MessageBusInterface;
use Throwable;

final readonly class MessengerEventBus implements EventBus
{
    public function __construct(private MessageBusInterface $messageBus) {}

    /**
     * @throws Throwable the handler's own exception, unwrapped from Messenger's
     */
    public function publish(DomainEvent ...$events): void
    {
        foreach ($events as $event) {
            try {
                $this->messageBus->dispatch($event);
            } catch (HandlerFailedException $failure) {
                throw HandlerFailure::originalExceptionOf($failure);
            }
        }
    }
}
