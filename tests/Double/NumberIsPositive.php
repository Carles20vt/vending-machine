<?php

declare(strict_types=1);

namespace App\Tests\Double;

use App\Core\SharedKernel\Specification\Specification;

/**
 * A test specification over integers, to exercise the composition.
 *
 * @extends Specification<int>
 */
final readonly class NumberIsPositive extends Specification
{
    /**
     * @param int $candidate
     */
    public function isSatisfiedBy(mixed $candidate): bool
    {
        return $candidate > 0;
    }
}
