<?php

declare(strict_types=1);

namespace App\Tests\Integration\Infrastructure\Bus\Messenger;

use App\Core\Component\Vending\Domain\Exception\CannotFindMachine;
use App\Core\Component\Vending\Domain\Machine\MachineId;
use App\Infrastructure\Bus\Messenger\HandlerFailure;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use stdClass;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Exception\HandlerFailedException;

/**
 * Through this project's adapters each bus unwraps its own level, so deeper
 * nesting only appears when Messenger buses are nested directly. The loop is
 * proven here on hand-built failures.
 */
final class HandlerFailureTest extends TestCase
{
    public function test_the_original_exception_is_found_through_several_levels(): void
    {
        $original = CannotFindMachine::becauseItDoesNotExist(MachineId::fromString('machine-9'));
        $envelope = new Envelope(new stdClass());
        $failure = new HandlerFailedException($envelope, [
            new HandlerFailedException($envelope, [new HandlerFailedException($envelope, [$original])]),
        ]);

        self::assertSame($original, HandlerFailure::originalExceptionOf($failure));
    }

    public function test_with_several_failures_the_first_one_wins(): void
    {
        $first = new RuntimeException('first');
        $failure = new HandlerFailedException(new Envelope(new stdClass()), [$first, new RuntimeException('second')]);

        self::assertSame($first, HandlerFailure::originalExceptionOf($failure));
    }
}
