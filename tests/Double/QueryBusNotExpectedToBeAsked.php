<?php

declare(strict_types=1);

namespace App\Tests\Double;

use App\Core\Port\Query;
use App\Core\Port\QueryBus;
use LogicException;

/**
 * Stands in for the query bus where the test proves no query is asked.
 */
final class QueryBusNotExpectedToBeAsked implements QueryBus
{
    public function ask(Query $query): never
    {
        throw new LogicException(sprintf('No query was expected, %s was asked.', $query::class));
    }
}
