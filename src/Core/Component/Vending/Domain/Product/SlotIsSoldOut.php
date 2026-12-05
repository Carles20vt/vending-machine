<?php

declare(strict_types=1);

namespace App\Core\Component\Vending\Domain\Product;

use App\Core\SharedKernel\Specification\Specification;

/**
 * A slot with no units left cannot sell (BR-08).
 *
 * One rule, two uses (ADR 0011): the machine refuses the sale with it, and the
 * status shows which products are sold out and which can be bought now.
 *
 * @extends Specification<Slot>
 */
final readonly class SlotIsSoldOut extends Specification
{
    /**
     * @param Slot $candidate
     */
    public function isSatisfiedBy(mixed $candidate): bool
    {
        return 0 === $candidate->quantity();
    }
}
