<?php

declare(strict_types=1);

namespace App\Core\SharedKernel\Specification;

/**
 * A business rule as an object: it says whether a candidate satisfies it, and
 * composes with others (ADR 0011). One rule can then validate a command and
 * select or show candidates in a query, from a single definition.
 *
 * A specification only answers yes or no. Where a "no" is a refusal, the
 * aggregate asks the specification and throws its own named exception, which
 * carries the reason (ADR 0002).
 *
 * The candidate's type is checked by PHPStan through `T`, not at runtime: PHP
 * does not let a subclass narrow the parameter type, so `isSatisfiedBy` takes
 * `mixed`. Not to be confused with the business specification in docs/specs.
 *
 * @template T
 */
abstract readonly class Specification
{
    /**
     * @param T $candidate
     */
    abstract public function isSatisfiedBy(mixed $candidate): bool;

    /**
     * @param Specification<T> $other
     *
     * @return Specification<T>
     */
    final public function and(self $other): self
    {
        return new AllOf($this, $other);
    }

    /**
     * @param Specification<T> $other
     *
     * @return Specification<T>
     */
    final public function or(self $other): self
    {
        return new AnyOf($this, $other);
    }

    /**
     * @return Specification<T>
     */
    final public function not(): self
    {
        return new NotSatisfied($this);
    }
}
