<?php

declare(strict_types=1);

namespace App\Core\SharedKernel;

/**
 * Consistency boundary that records the domain events of its changes until
 * the application layer publishes them, after the aggregate is saved.
 */
abstract class AggregateRoot
{
    /** @var list<DomainEvent> */
    private array $recordedEvents = [];

    /**
     * @return list<DomainEvent>
     */
    final public function pullDomainEvents(): array
    {
        $releasedEvents = $this->recordedEvents;
        $this->recordedEvents = [];

        return $releasedEvents;
    }

    final protected function record(DomainEvent $event): void
    {
        $this->recordedEvents[] = $event;
    }
}
