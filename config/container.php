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
    // The path becomes part of a URL: each segment is encoded, so a directory
    // name with "#", "?" or "%" still names that directory.
    $databaseFile = implode('/', array_map(rawurlencode(...), explode('/', $stateDirectory . '/vending.sqlite')));
    // In a container parameter "%" starts a reference to another parameter;
    // "%%" is a literal "%".
    $literal = static fn(string $value): string => str_replace('%', '%%', $value);

    $container = new ContainerBuilder();
    $container->setParameter('vending.state_directory', $literal($stateDirectory));
    $container->setParameter('vending.storage', $storage); // only 'database' or 'json' get past services.php
    $container->setParameter('vending.database_url', $literal($databaseUrl ?? 'pdo-sqlite:///' . $databaseFile));

    new PhpFileLoader($container, new FileLocator(__DIR__))->load('services.php');
    $container->compile();

    return $container;
};
