<?php

declare(strict_types=1);

namespace App\Core\SharedKernel\Specification;

/**
 * Satisfied when at least one specification is; any of none does not hold.
 *
 * @template T
 *
 * @extends Specification<T>
 */
final readonly class AnyOf extends Specification
{
    /** @var list<Specification<T>> */
    private array $specifications;

    /**
     * @param Specification<T> ...$specifications
     */
    public function __construct(Specification ...$specifications)
    {
        $this->specifications = array_values($specifications);
    }

    public function isSatisfiedBy(mixed $candidate): bool
    {
        return array_any(
            $this->specifications,
            static fn(Specification $specification): bool => $specification->isSatisfiedBy($candidate),
        );
    }
}
