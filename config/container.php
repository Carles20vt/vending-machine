<?php

declare(strict_types=1);

use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\ContainerInterface;

/*
 * Builds the compiled container for one state directory. Shared by
 * `bin/vending` and the acceptance tests, so both run the same wiring.
 */
return static function (string $stateDirectory): ContainerInterface {
    $container = new ContainerBuilder();
    $container->setParameter('vending.state_directory', $stateDirectory);

    /** @var callable(ContainerBuilder): void $defineServices */
    $defineServices = require __DIR__ . '/services.php';
    $defineServices($container);
    $container->compile();

    return $container;
};
