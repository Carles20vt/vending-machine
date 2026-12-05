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
use App\Presentation\Console\CannotChooseStorage;
use App\Presentation\Console\ConsoleDispenser;
use App\Presentation\Console\MachineOnFirstUse;
use App\Presentation\Console\RunCommand;
use App\Presentation\Console\StatusCommand;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

use function Symfony\Component\DependencyInjection\Loader\Configurator\inline_service;
use function Symfony\Component\DependencyInjection\Loader\Configurator\param;
use function Symfony\Component\DependencyInjection\Loader\Configurator\service;

/*
 * Hybrid wiring (ADR 0010). Constructors are autowired, and `load()` registers
 * the Application, Infrastructure and Presentation classes; the Domain is not
 * loaded (value objects, not services). What a reader must see stays explicit
 * here: which adapter serves each port, the Messenger handler and subscriber
 * maps, the scalar arguments, the machine presets and the public entry points
 * (the console commands, and the ports the acceptance tests drive). No
 * framework attribute is used in `src/`, so the Core stays vendor-free
 * (ADR 0001). Patterns use one level only: `**` needs symfony/finder, which
 * the production image does not have.
 */
return static function (ContainerConfigurator $configurator, ContainerBuilder $container): void {
    $services = $configurator->services()->defaults()->autowire();

    $services->load('App\\Core\\Component\\Vending\\Application\\', '../src/Core/Component/Vending/Application/');
    $services->load('App\\Infrastructure\\', '../src/Infrastructure/')
        ->exclude('../src/Infrastructure/Bus/Messenger/Messenger*Bus.php'); // built by MessengerBusFactory
    $services->load('App\\Presentation\\', '../src/Presentation/');

    // Which adapter serves each port. load() would alias an interface with a
    // single implementation by itself; every port is aliased here anyway, so
    // the wiring of ports to adapters reads in one place.
    $services->set(DbalVendingMachineRepository::class)->arg('$databaseUrl', param('vending.database_url'));
    $services->set(JsonFileVendingMachineRepository::class)->arg('$stateDirectory', param('vending.state_directory'));
    $storage = $container->getParameter('vending.storage');
    $storage = is_string($storage) ? $storage : '';
    $services->alias(VendingMachineRepository::class, match ($storage) {
        'database' => DbalVendingMachineRepository::class,
        'json' => JsonFileVendingMachineRepository::class,
        default => throw CannotChooseStorage::becauseItIsUnknown($storage),
    })->public();
    $services->set(FewestCoinsChangeMaker::class);
    $services->alias(ChangeMaker::class, FewestCoinsChangeMaker::class);
    $services->alias(Dispenser::class, ConsoleDispenser::class);

    // The buses: what leaves the machine goes to the dispenser; one handler
    // per command and per query.
    $subscriber = service(DispenseWhatLeavesTheMachine::class);
    $services->set(EventBus::class, MessengerEventBus::class)
        ->factory([MessengerBusFactory::class, 'eventBus'])
        ->args([[
            ProductVended::class => [[$subscriber, 'onProductVended']],
            CoinsReturned::class => [[$subscriber, 'onCoinsReturned']],
            MachineServiced::class => [[$subscriber, 'onMachineServiced']],
        ]]);
    $services->set(CommandBus::class, MessengerCommandBus::class)
        ->factory([MessengerBusFactory::class, 'commandBus'])
        ->args([[
            InstallMachine::class => service(InstallMachineHandler::class),
            InsertCoin::class => service(InsertCoinHandler::class),
            SelectProduct::class => service(SelectProductHandler::class),
            ReturnCoins::class => service(ReturnCoinsHandler::class),
            ServiceMachine::class => service(ServiceMachineHandler::class),
        ]]);
    $services->set(QueryBus::class, MessengerQueryBus::class)
        ->factory([MessengerBusFactory::class, 'queryBus'])
        ->args([[GetMachineStatus::class => service(GetMachineStatusHandler::class)]])
        ->public();

    // The console: the machine presets, and the entry points.
    /** @var array<string, array{denominations: list<array{minorUnits: int, dispensable: bool}>, slots: list<array{selector: string, name: string, priceMinorUnits: int, quantity: int, capacity: int}>, coinTubes: list<array{minorUnits: int, count: int, capacity: int}>, maximumBalanceMinorUnits: int}> $presets */
    $presets = require __DIR__ . '/machines.php';
    $installCommands = [];
    foreach ($presets as $machineId => $preset) {
        $installCommands[$machineId] = inline_service(InstallMachine::class)->args([
            $machineId,
            $preset['denominations'],
            $preset['slots'],
            $preset['coinTubes'],
            $preset['maximumBalanceMinorUnits'],
        ]);
    }
    $services->set(MachineOnFirstUse::class)->arg('$presetsByMachineId', $installCommands)->public();
    $services->set(RunCommand::class)->public();
    $services->set(StatusCommand::class)->public();
};
