<?php

declare(strict_types=1);

namespace App\Infrastructure\Bus\Messenger;

use App\Core\Port\Command;
use App\Core\Port\Query;
use App\Core\SharedKernel\DomainEvent;
use Symfony\Component\Messenger\Handler\HandlerDescriptor;
use Symfony\Component\Messenger\Handler\HandlersLocator;
use Symfony\Component\Messenger\MessageBus;
use Symfony\Component\Messenger\Middleware\HandleMessageMiddleware;

/**
 * Builds the three synchronous buses from the handlers it is given. It knows
 * no use case: the composition root (config/services.php, and the tests) maps
 * each message class to its handlers.
 *
 * Messenger also routes by parent class and interface: a key such as
 * Command::class would reach every command. Map concrete classes only
 * (ADR 0008).
 */
final class MessengerBusFactory
{
    /**
     * @param array<class-string<Command>, callable> $handlersByCommand exactly one handler per command
     */
    public static function commandBus(array $handlersByCommand): MessengerCommandBus
    {
        return new MessengerCommandBus(self::messageBus(array_map(static fn(callable $handler): array => [$handler], $handlersByCommand), false));
    }

    /**
     * @param array<class-string<Query<*>>, callable> $handlersByQuery exactly one handler per query
     */
    public static function queryBus(array $handlersByQuery): MessengerQueryBus
    {
        return new MessengerQueryBus(self::messageBus(array_map(static fn(callable $handler): array => [$handler], $handlersByQuery), false));
    }

    /**
     * @param array<class-string<DomainEvent>, list<callable>> $subscribersByEvent zero or more subscribers per event
     */
    public static function eventBus(array $subscribersByEvent): MessengerEventBus
    {
        return new MessengerEventBus(self::messageBus($subscribersByEvent, true));
    }

    /**
     * @param array<class-string, list<callable>> $handlersByMessage
     */
    private static function messageBus(array $handlersByMessage, bool $allowsMessagesWithoutHandler): MessageBus
    {
        return new MessageBus([
            new HandleMessageMiddleware(
                new HandlersLocator(array_map(self::descriptorsOf(...), $handlersByMessage)),
                $allowsMessagesWithoutHandler,
            ),
        ]);
    }

    /**
     * Messenger skips a handler whose name already handled the message. Every
     * anonymous closure is named "Closure", and two instances of one
     * subscriber class share a name too; the alias keeps them apart.
     *
     * @param list<callable> $handlers
     *
     * @return list<HandlerDescriptor>
     */
    private static function descriptorsOf(array $handlers): array
    {
        $descriptors = [];
        foreach ($handlers as $position => $handler) {
            $descriptors[] = new HandlerDescriptor($handler, ['alias' => (string) $position]);
        }

        return $descriptors;
    }
}
