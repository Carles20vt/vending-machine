<?php

declare(strict_types=1);

namespace App\Core\Port;

/**
 * Sends a query to its single handler and returns the handler's answer.
 */
interface QueryBus
{
    /**
     * @template TResult
     *
     * @param Query<TResult> $query
     *
     * @return TResult
     */
    public function ask(Query $query): mixed;
}
