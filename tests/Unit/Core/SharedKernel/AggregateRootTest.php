<?php

declare(strict_types=1);

namespace App\Tests\Unit\Core\SharedKernel;

use App\Core\SharedKernel\AggregateRoot;
use App\Core\SharedKernel\DomainEvent;
use PHPUnit\Framework\TestCase;

final class AggregateRootTest extends TestCase
{
    public function test_it_releases_the_recorded_events_in_order(): void
    {
        $firstEvent = new class implements DomainEvent {};
        $secondEvent = new class implements DomainEvent {};
        $aggregate = $this->aggregateRecording($firstEvent, $secondEvent);

        self::assertSame([$firstEvent, $secondEvent], $aggregate->pullDomainEvents());
    }

    public function test_it_releases_each_event_only_once(): void
    {
        $aggregate = $this->aggregateRecording(new class implements DomainEvent {});

        $aggregate->pullDomainEvents();

        self::assertSame([], $aggregate->pullDomainEvents());
    }

    private function aggregateRecording(DomainEvent ...$events): AggregateRoot
    {
        $aggregate = new class extends AggregateRoot {
            public function recordAll(DomainEvent ...$events): void
            {
                foreach ($events as $event) {
                    $this->record($event);
                }
            }
        };
        $aggregate->recordAll(...$events);

        return $aggregate;
    }
}
