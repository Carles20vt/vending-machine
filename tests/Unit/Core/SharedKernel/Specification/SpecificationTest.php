<?php

declare(strict_types=1);

namespace App\Tests\Unit\Core\SharedKernel\Specification;

use App\Core\SharedKernel\Specification\AllOf;
use App\Core\SharedKernel\Specification\AnyOf;
use App\Core\SharedKernel\Specification\NotSatisfied;
use App\Tests\Double\NumberIsEven;
use App\Tests\Double\NumberIsPositive;
use PHPUnit\Framework\TestCase;

/**
 * The composition every specification inherits: and, or, not, nested.
 */
final class SpecificationTest extends TestCase
{
    public function test_and_is_satisfied_only_when_both_are(): void
    {
        $evenAndPositive = new NumberIsEven()->and(new NumberIsPositive());

        self::assertTrue($evenAndPositive->isSatisfiedBy(4));
        self::assertFalse($evenAndPositive->isSatisfiedBy(-4));
        self::assertFalse($evenAndPositive->isSatisfiedBy(3));
        self::assertFalse($evenAndPositive->isSatisfiedBy(-3));
    }

    public function test_or_is_satisfied_when_either_is(): void
    {
        $evenOrPositive = new NumberIsEven()->or(new NumberIsPositive());

        self::assertTrue($evenOrPositive->isSatisfiedBy(4));
        self::assertTrue($evenOrPositive->isSatisfiedBy(-4));
        self::assertTrue($evenOrPositive->isSatisfiedBy(3));
        self::assertFalse($evenOrPositive->isSatisfiedBy(-3));
    }

    public function test_not_inverts_the_specification(): void
    {
        $odd = new NumberIsEven()->not();

        self::assertTrue($odd->isSatisfiedBy(3));
        self::assertFalse($odd->isSatisfiedBy(4));
    }

    public function test_compositions_nest(): void
    {
        $oddOrNotPositive = new NumberIsEven()->not()->or(new NumberIsPositive()->not());

        self::assertTrue($oddOrNotPositive->isSatisfiedBy(3));
        self::assertTrue($oddOrNotPositive->isSatisfiedBy(-4));
        self::assertFalse($oddOrNotPositive->isSatisfiedBy(4));
    }

    public function test_all_of_and_any_of_take_any_number_of_specifications(): void
    {
        $none = new AllOf();
        $noAlternative = new AnyOf();
        $evenPositiveAndNotPositive = new AllOf(new NumberIsEven(), new NumberIsPositive(), new NotSatisfied(new NumberIsPositive()));
        $evenPositiveOrOdd = new AnyOf(new NumberIsEven(), new NumberIsPositive(), new NotSatisfied(new NumberIsEven()));

        self::assertTrue($none->isSatisfiedBy(7), 'All of nothing holds.');
        self::assertFalse($noAlternative->isSatisfiedBy(7), 'Any of nothing does not.');
        self::assertFalse($evenPositiveAndNotPositive->isSatisfiedBy(4), 'The third specification decides: 4 is positive.');
        self::assertTrue($evenPositiveOrOdd->isSatisfiedBy(-3), 'The third specification decides: -3 is odd.');
    }
}
