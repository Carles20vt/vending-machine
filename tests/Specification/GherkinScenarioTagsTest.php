<?php

declare(strict_types=1);

namespace App\Tests\Specification;

use PHPUnit\Framework\TestCase;
use UnexpectedValueException;

/**
 * The reader behind the traceability check reads tags the way Behat applies
 * them, so the check cannot pass while Behat runs something else.
 */
final class GherkinScenarioTagsTest extends TestCase
{
    public function test_it_reads_the_criteria_of_every_kind_of_scenario(): void
    {
        $feature = <<<'GHERKIN'
            Feature: Buying
              @AC-01
              Scenario: one
                When something

              @AC-02 @slow
              Example: two
                When something

              @AC-03
              Scenario Outline: three
                When <thing>

                Examples:
                  | thing |
                  | a     |
                  | b     |

              # @AC-09 is only a comment
              @AC-04
              Scenario Template: four
                When <thing>
            GHERKIN;

        self::assertSame(['AC-01', 'AC-02', 'AC-03', 'AC-04'], GherkinScenarioTags::criteriaOf($feature));
    }

    public function test_a_criterion_on_a_feature_is_refused_because_it_would_tag_every_scenario(): void
    {
        $this->expectException(UnexpectedValueException::class);

        GherkinScenarioTags::criteriaOf("@AC-01\nFeature: Buying\n  Scenario: one\n    When something\n");
    }

    public function test_a_criterion_on_an_examples_table_is_refused(): void
    {
        $this->expectException(UnexpectedValueException::class);

        GherkinScenarioTags::criteriaOf("Feature: Buying\n  Scenario Outline: one\n    When <a>\n    @AC-01\n    Examples:\n      | a |\n      | 1 |\n");
    }

    public function test_it_reads_the_criteria_of_the_specification(): void
    {
        $specification = "## Acceptance criteria\n- **AC-01:** Given …\n- **AC-02:** Given …\n";

        self::assertSame(['AC-01', 'AC-02'], GherkinScenarioTags::criteriaOfTheSpecification($specification));
    }

    public function test_a_criterion_written_another_way_in_the_specification_is_refused(): void
    {
        $this->expectException(UnexpectedValueException::class);

        GherkinScenarioTags::criteriaOfTheSpecification("- **AC-01:** Given …\n- **AC-2:** Given …\n");
    }
}
