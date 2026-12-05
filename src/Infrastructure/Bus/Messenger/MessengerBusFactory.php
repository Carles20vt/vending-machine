<?php

declare(strict_types=1);

namespace App\Infrastructure\Bus\Messenger;

use Symfony\Component\Messenger\Handler\HandlerDescriptor;
use Symfony\Component\Messenger\Handler\HandlersLocator;
use Symfony\Component\Messenger\MessageBus;
use Symfony\Component\Messenger\Middleware\HandleMessageMiddleware;

/**
 * Builds the three synchronous buses from the handlers it is given. It knows
 * no use case: the composition root (config/services.php, and the tests) maps
 * each message class to its handlers.
 */
final class MessengerBusFactory
{
    /**
     * @param array<class-string, callable> $handlersByCommand exactly one handler per command
     */
    public static function commandBus(array $handlersByCommand): MessengerCommandBus
    {
        return new MessengerCommandBus(self::messageBus(array_map(static fn(callable $handler): array => [$handler], $handlersByCommand), false));
    }

    /**
     * @param array<class-string, callable> $handlersByQuery exactly one handler per query
     */
    public static function queryBus(array $handlersByQuery): MessengerQueryBus
    {
        return new MessengerQueryBus(self::messageBus(array_map(static fn(callable $handler): array => [$handler], $handlersByQuery), false));
    }

    /**
     * @param array<class-string, list<callable>> $subscribersByEvent zero or more subscribers per event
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
        $descriptorsByMessage = [];
        foreach ($handlersByMessage as $messageClass => $handlers) {
            foreach ($handlers as $position => $handler) {
                // Messenger skips a handler whose name already handled the message.
                // Every anonymous closure is named "Closure", and two instances of
                // one subscriber class share a name too; the alias keeps them apart.
                $descriptorsByMessage[$messageClass][] = new HandlerDescriptor($handler, ['alias' => (string) $position]);
            }
        }

        return new MessageBus([
            new HandleMessageMiddleware(new HandlersLocator($descriptorsByMessage), $allowsMessagesWithoutHandler),
        ]);
    }
}
