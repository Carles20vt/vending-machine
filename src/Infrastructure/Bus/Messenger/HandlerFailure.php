<?php

declare(strict_types=1);

namespace App\Infrastructure\Bus\Messenger;

use Symfony\Component\Messenger\Exception\HandlerFailedException;
use Throwable;

/**
 * Messenger wraps whatever a handler throws. The Core and its callers must see
 * the original, named exception (ADR 0002, rule 7), so it is unwrapped here,
 * through any nesting. With several failures, the first one wins.
 */
final class HandlerFailure
{
    public static function originalExceptionOf(HandlerFailedException $failure): Throwable
    {
        $exception = $failure;
        while ($exception instanceof HandlerFailedException) {
            $wrappedExceptions = $exception->getWrappedExceptions();
            $firstWrapped = reset($wrappedExceptions);
            if (false === $firstWrapped) {
                break;
            }
            $exception = $firstWrapped;
        }

        return $exception;
    }
}
