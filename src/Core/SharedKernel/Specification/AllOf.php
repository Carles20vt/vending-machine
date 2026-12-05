<?php

declare(strict_types=1);

namespace App\Core\SharedKernel\Specification;

/**
 * Satisfied when every specification is; all of none holds.
 *
 * @template T
 *
 * @extends Specification<T>
 */
final readonly class AllOf extends Specification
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
        return array_all(
            $this->specifications,
            static fn(Specification $specification): bool => $specification->isSatisfiedBy($candidate),
        );
    }
}
