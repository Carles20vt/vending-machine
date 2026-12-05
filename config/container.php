<?php

declare(strict_types=1);

use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\ContainerInterface;

/*
 * Builds the compiled container for one state directory and storage. Shared by
 * `bin/vending` and the acceptance tests, so both run the same wiring. The
 * storage is `database` (an SQLite file in the state directory unless a
 * database URL is given) or `json` (one file per machine); `bin/vending`
 * holds the default.
 */
return static function (string $stateDirectory, string $storage, ?string $databaseUrl): ContainerInterface {
    $container = new ContainerBuilder();
    $container->setParameter('vending.state_directory', $stateDirectory);
    $container->setParameter('vending.storage', $storage);
    $container->setParameter('vending.database_url', $databaseUrl ?? 'pdo-sqlite:///' . $stateDirectory . '/vending.sqlite');

    /** @var callable(ContainerBuilder): void $defineServices */
    $defineServices = require __DIR__ . '/services.php';
    $defineServices($container);
    $container->compile();

    return $container;
};
