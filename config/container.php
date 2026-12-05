<?php

declare(strict_types=1);

use Symfony\Component\Config\FileLocator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\DependencyInjection\Loader\PhpFileLoader;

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

    new PhpFileLoader($container, new FileLocator(__DIR__))->load('services.php');
    $container->compile();

    return $container;
};
