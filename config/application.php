<?php

declare(strict_types=1);

use App\Presentation\Console\RunCommand;
use App\Presentation\Console\StatusCommand;
use Symfony\Component\Console\Application;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\DependencyInjection\ContainerInterface;

/*
 * The console application of `bin/vending`, with its two commands.
 */
return static function (string $stateDirectory): Application {
    /** @var callable(string): ContainerInterface $containerFor */
    $containerFor = require __DIR__ . '/container.php';
    $container = $containerFor($stateDirectory);

    $application = new Application('vending');
    foreach ([RunCommand::class, StatusCommand::class] as $commandId) {
        $command = $container->get($commandId);
        assert($command instanceof Command);
        $application->addCommand($command);
    }

    return $application;
};
