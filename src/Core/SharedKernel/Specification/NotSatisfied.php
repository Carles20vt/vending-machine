<?php

declare(strict_types=1);

namespace App\Core\SharedKernel\Specification;

/**
 * Satisfied exactly when the inner specification is not.
 *
 * @template T
 *
 * @extends Specification<T>
 */
final readonly class NotSatisfied extends Specification
{
    /**
     * @param Specification<T> $specification
     */
    public function __construct(private Specification $specification) {}

    public function isSatisfiedBy(mixed $candidate): bool
    {
        return !$this->specification->isSatisfiedBy($candidate);
    }
}
