<?php

declare(strict_types=1);

namespace App\Tests\Integration\Infrastructure\Bus\Messenger;

use App\Core\Component\Vending\Domain\Event\CoinsReturned;
use App\Core\Component\Vending\Domain\Exception\CannotFindMachine;
use App\Core\Component\Vending\Domain\Machine\MachineId;
use App\Core\Port\Command;
use App\Core\Port\Query;
use App\Infrastructure\Bus\Messenger\MessengerBusFactory;
use App\Tests\Unit\Core\Component\Vending\Domain\Machine\VendingMachineMother;
use PHPUnit\Framework\TestCase;

final class MessengerBusTest extends TestCase
{
    public function test_a_command_reaches_its_handler(): void
    {
        $handled = [];
        $commandBus = MessengerBusFactory::commandBus([
            SampleCommand::class => static function (SampleCommand $command) use (&$handled): void {
                $handled[] = $command->name;
            },
        ]);

        $commandBus->dispatch(new SampleCommand('first'));

        self::assertSame(['first'], $handled);
    }

    public function test_a_query_returns_the_answer_of_its_handler(): void
    {
        $queryBus = MessengerBusFactory::queryBus([
            SampleQuery::class => static fn(SampleQuery $query): string => 'answer to ' . $query->question,
        ]);

        self::assertSame('answer to life', $queryBus->ask(new SampleQuery('life')));
    }

    public function test_an_event_reaches_every_subscriber(): void
    {
        $received = [];
        $eventBus = MessengerBusFactory::eventBus([
            CoinsReturned::class => [
                static function () use (&$received): void {
                    $received[] = 'first';
                },
                static function () use (&$received): void {
                    $received[] = 'second';
                },
            ],
        ]);

        $eventBus->publish($this->coinsReturned());

        self::assertSame(['first', 'second'], $received);
    }

    public function test_an_event_without_subscribers_is_accepted(): void
    {
        $this->expectNotToPerformAssertions();

        MessengerBusFactory::eventBus([])->publish($this->coinsReturned());
    }

    public function test_a_handler_exception_reaches_the_caller_unwrapped(): void
    {
        $refusal = CannotFindMachine::becauseItDoesNotExist(MachineId::fromString('machine-9'));
        $commandBus = MessengerBusFactory::commandBus([
            SampleCommand::class => static function () use ($refusal): void {
                throw $refusal;
            },
        ]);

        $this->expectExceptionObject($refusal);

        $commandBus->dispatch(new SampleCommand('fails'));
    }

    public function test_a_query_handler_exception_reaches_the_caller_unwrapped(): void
    {
        $refusal = CannotFindMachine::becauseItDoesNotExist(MachineId::fromString('machine-9'));
        $queryBus = MessengerBusFactory::queryBus([
            SampleQuery::class => static function () use ($refusal): never {
                throw $refusal;
            },
        ]);

        $this->expectExceptionObject($refusal);

        $queryBus->ask(new SampleQuery('fails'));
    }

    public function test_a_subscriber_exception_raised_inside_a_command_reaches_the_caller_unwrapped(): void
    {
        $refusal = CannotFindMachine::becauseItDoesNotExist(MachineId::fromString('machine-9'));
        $eventBus = MessengerBusFactory::eventBus([
            CoinsReturned::class => [static function () use ($refusal): void {
                throw $refusal;
            }],
        ]);
        $commandBus = MessengerBusFactory::commandBus([
            SampleCommand::class => fn() => $eventBus->publish($this->coinsReturned()),
        ]);

        try {
            $commandBus->dispatch(new SampleCommand('publishes'));
            self::fail('The subscriber exception was expected to reach the caller.');
        } catch (CannotFindMachine $caught) {
            self::assertSame($refusal, $caught);
        }
    }

    public function test_an_exception_nested_three_buses_deep_reaches_the_caller_unwrapped(): void
    {
        $refusal = CannotFindMachine::becauseItDoesNotExist(MachineId::fromString('machine-9'));
        $innermost = MessengerBusFactory::eventBus([
            CoinsReturned::class => [static function () use ($refusal): void {
                throw $refusal;
            }],
        ]);
        $middle = MessengerBusFactory::commandBus([
            SampleCommand::class => fn() => $innermost->publish($this->coinsReturned()),
        ]);
        $outermost = MessengerBusFactory::queryBus([
            SampleQuery::class => static function () use ($middle): string {
                $middle->dispatch(new SampleCommand('nested'));

                return 'unreachable';
            },
        ]);

        $this->expectExceptionObject($refusal);

        $outermost->ask(new SampleQuery('nested'));
    }

    public function test_two_subscribers_of_the_same_class_both_run(): void
    {
        $first = new SampleSubscriber();
        $second = new SampleSubscriber();
        $eventBus = MessengerBusFactory::eventBus([CoinsReturned::class => [$first->onCoinsReturned(...), $second->onCoinsReturned(...)]]);

        $eventBus->publish($this->coinsReturned());

        self::assertSame([1, 1], [$first->received, $second->received]);
    }

    private function coinsReturned(): CoinsReturned
    {
        return new CoinsReturned(MachineId::fromString('machine-1'), VendingMachineMother::coins(10));
    }
}

final readonly class SampleCommand implements Command
{
    public function __construct(public string $name) {}
}

/**
 * @implements Query<string>
 */
final readonly class SampleQuery implements Query
{
    public function __construct(public string $question) {}
}

final class SampleSubscriber
{
    public int $received = 0;

    public function onCoinsReturned(CoinsReturned $event): void
    {
        ++$this->received;
    }
}
