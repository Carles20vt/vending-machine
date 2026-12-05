<?php

declare(strict_types=1);

use App\Core\Component\Vending\Application\Command\InsertCoin;
use App\Core\Component\Vending\Application\Command\InsertCoinHandler;
use App\Core\Component\Vending\Application\Command\InstallMachine;
use App\Core\Component\Vending\Application\Command\InstallMachineHandler;
use App\Core\Component\Vending\Application\Command\ReturnCoins;
use App\Core\Component\Vending\Application\Command\ReturnCoinsHandler;
use App\Core\Component\Vending\Application\Command\SelectProduct;
use App\Core\Component\Vending\Application\Command\SelectProductHandler;
use App\Core\Component\Vending\Application\Command\ServiceMachine;
use App\Core\Component\Vending\Application\Command\ServiceMachineHandler;
use App\Core\Component\Vending\Application\Port\Dispenser;
use App\Core\Component\Vending\Application\Query\GetMachineStatus;
use App\Core\Component\Vending\Application\Query\GetMachineStatusHandler;
use App\Core\Component\Vending\Application\Subscriber\DispenseWhatLeavesTheMachine;
use App\Core\Component\Vending\Domain\Change\ChangeMaker;
use App\Core\Component\Vending\Domain\Change\FewestCoinsChangeMaker;
use App\Core\Component\Vending\Domain\Event\CoinsReturned;
use App\Core\Component\Vending\Domain\Event\MachineServiced;
use App\Core\Component\Vending\Domain\Event\ProductVended;
use App\Core\Component\Vending\Domain\Machine\VendingMachineRepository;
use App\Core\Port\CommandBus;
use App\Core\Port\EventBus;
use App\Core\Port\QueryBus;
use App\Infrastructure\Bus\Messenger\MessengerBusFactory;
use App\Infrastructure\Bus\Messenger\MessengerCommandBus;
use App\Infrastructure\Bus\Messenger\MessengerEventBus;
use App\Infrastructure\Bus\Messenger\MessengerQueryBus;
use App\Infrastructure\Persistence\Dbal\DbalVendingMachineRepository;
use App\Infrastructure\Persistence\JsonFile\JsonFileVendingMachineRepository;
use App\Presentation\Console\ActionParser;
use App\Presentation\Console\CannotChooseStorage;
use App\Presentation\Console\ConsoleDispenser;
use App\Presentation\Console\ErrorPresenter;
use App\Presentation\Console\MachineOnFirstUse;
use App\Presentation\Console\RunCommand;
use App\Presentation\Console\StatusCommand;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\DependencyInjection\Reference;

/*
 * Every service is defined explicitly, without autowiring, so the wiring of
 * ports to adapters reads in one place. Public services are the entry points:
 * the console commands, and the ports the acceptance tests drive.
 */
return static function (ContainerBuilder $container): void {
    // Infrastructure adapters behind the Core ports.
    $container->register(DbalVendingMachineRepository::class, DbalVendingMachineRepository::class)
        ->setArguments(['%vending.database_url%']);
    $container->register(JsonFileVendingMachineRepository::class, JsonFileVendingMachineRepository::class)
        ->setArguments(['%vending.state_directory%']);
    $storage = $container->getParameter('vending.storage');
    $storage = is_string($storage) ? $storage : '';
    $container->setAlias(VendingMachineRepository::class, match ($storage) {
        'database' => DbalVendingMachineRepository::class,
        'json' => JsonFileVendingMachineRepository::class,
        default => throw CannotChooseStorage::becauseItIsUnknown($storage),
    })->setPublic(true);
    $container->register(ChangeMaker::class, FewestCoinsChangeMaker::class);
    $container->register(ConsoleDispenser::class, ConsoleDispenser::class);
    $container->setAlias(Dispenser::class, ConsoleDispenser::class);

    // Event bus: what leaves the machine goes to the dispenser.
    $container->register(DispenseWhatLeavesTheMachine::class, DispenseWhatLeavesTheMachine::class)
        ->setArguments([new Reference(Dispenser::class)]);
    $subscriber = new Reference(DispenseWhatLeavesTheMachine::class);
    $container->register(EventBus::class, MessengerEventBus::class)
        ->setFactory([MessengerBusFactory::class, 'eventBus'])
        ->setArguments([[
            ProductVended::class => [[$subscriber, 'onProductVended']],
            CoinsReturned::class => [[$subscriber, 'onCoinsReturned']],
            MachineServiced::class => [[$subscriber, 'onMachineServiced']],
        ]]);

    // Command bus: one handler per command.
    $repository = new Reference(VendingMachineRepository::class);
    $eventBus = new Reference(EventBus::class);
    $container->register(InstallMachineHandler::class, InstallMachineHandler::class)->setArguments([$repository]);
    $container->register(InsertCoinHandler::class, InsertCoinHandler::class)->setArguments([$repository, $eventBus]);
    $container->register(SelectProductHandler::class, SelectProductHandler::class)
        ->setArguments([$repository, new Reference(ChangeMaker::class), $eventBus]);
    $container->register(ReturnCoinsHandler::class, ReturnCoinsHandler::class)->setArguments([$repository, $eventBus]);
    $container->register(ServiceMachineHandler::class, ServiceMachineHandler::class)->setArguments([$repository, $eventBus]);
    $container->register(CommandBus::class, MessengerCommandBus::class)
        ->setFactory([MessengerBusFactory::class, 'commandBus'])
        ->setArguments([[
            InstallMachine::class => new Reference(InstallMachineHandler::class),
            InsertCoin::class => new Reference(InsertCoinHandler::class),
            SelectProduct::class => new Reference(SelectProductHandler::class),
            ReturnCoins::class => new Reference(ReturnCoinsHandler::class),
            ServiceMachine::class => new Reference(ServiceMachineHandler::class),
        ]]);

    // Query bus.
    $container->register(GetMachineStatusHandler::class, GetMachineStatusHandler::class)->setArguments([$repository]);
    $container->register(QueryBus::class, MessengerQueryBus::class)
        ->setFactory([MessengerBusFactory::class, 'queryBus'])
        ->setArguments([[GetMachineStatus::class => new Reference(GetMachineStatusHandler::class)]])
        ->setPublic(true);

    // Console adapter.
    /** @var array<string, array{denominations: list<array{minorUnits: int, dispensable: bool}>, slots: list<array{selector: string, name: string, priceMinorUnits: int, quantity: int, capacity: int}>, coinTubes: list<array{minorUnits: int, count: int, capacity: int}>, maximumBalanceMinorUnits: int}> $presets */
    $presets = require __DIR__ . '/machines.php';
    $installCommands = [];
    foreach ($presets as $machineId => $preset) {
        $installCommands[$machineId] = new Definition(InstallMachine::class, [
            $machineId,
            $preset['denominations'],
            $preset['slots'],
            $preset['coinTubes'],
            $preset['maximumBalanceMinorUnits'],
        ]);
    }
    $container->register(MachineOnFirstUse::class, MachineOnFirstUse::class)
        ->setArguments([new Reference(CommandBus::class), $installCommands])
        ->setPublic(true);
    $container->register(ActionParser::class, ActionParser::class);
    $container->register(ErrorPresenter::class, ErrorPresenter::class);
    $container->register(RunCommand::class, RunCommand::class)
        ->setArguments([
            new Reference(MachineOnFirstUse::class),
            new Reference(ActionParser::class),
            new Reference(CommandBus::class),
            new Reference(ConsoleDispenser::class),
            new Reference(ErrorPresenter::class),
        ])
        ->setPublic(true);
    $container->register(StatusCommand::class, StatusCommand::class)
        ->setArguments([
            new Reference(MachineOnFirstUse::class),
            new Reference(QueryBus::class),
            new Reference(ErrorPresenter::class),
        ])
        ->setPublic(true);
};
