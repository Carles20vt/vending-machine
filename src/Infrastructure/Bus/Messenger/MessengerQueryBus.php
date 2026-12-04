<?php

declare(strict_types=1);

namespace App\Infrastructure\Bus\Messenger;

use App\Core\Port\Query;
use App\Core\Port\QueryBus;
use Symfony\Component\Messenger\Exception\HandlerFailedException;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\HandledStamp;

final readonly class MessengerQueryBus implements QueryBus
{
    public function __construct(private MessageBusInterface $messageBus) {}

    public function ask(Query $query): mixed
    {
        try {
            $envelope = $this->messageBus->dispatch($query);
        } catch (HandlerFailedException $failure) {
            throw HandlerFailure::originalExceptionOf($failure);
        }

        return $envelope->last(HandledStamp::class)?->getResult();
    }
}
