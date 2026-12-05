<?php

declare(strict_types=1);

namespace App\Tests\Double;

use App\Core\SharedKernel\Specification\Specification;

/**
 * A test specification over integers, to exercise the composition.
 *
 * @extends Specification<int>
 */
final readonly class NumberIsEven extends Specification
{
    /**
     * @param int $candidate
     */
    public function isSatisfiedBy(mixed $candidate): bool
    {
        return 0 === $candidate % 2;
    }
}
