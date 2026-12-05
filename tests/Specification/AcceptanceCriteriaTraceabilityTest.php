<?php

declare(strict_types=1);

namespace App\Tests\Specification;

use FilesystemIterator;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

/**
 * Every acceptance criterion of the spec is proven by exactly one Behat
 * scenario tagged with its identifier, and no scenario claims a criterion the
 * spec does not have (docs/process.md, spec-anchored).
 *
 * A Scenario Outline counts once. A criterion tag on a Feature or an Examples
 * table is refused (GherkinScenarioTags).
 */
final class AcceptanceCriteriaTraceabilityTest extends TestCase
{
    private const string SPECIFICATION = __DIR__ . '/../../docs/specs/0001-vending-machine.md';
    private const string FEATURES = __DIR__ . '/../../features';

    public function test_every_acceptance_criterion_has_exactly_one_scenario(): void
    {
        $scenariosByCriterion = array_count_values(self::criteriaTaggedOnScenarios());

        foreach (self::criteriaOfTheSpecification() as $criterion) {
            self::assertSame(1, $scenariosByCriterion[$criterion] ?? 0, sprintf('%s must be tagged on exactly one scenario.', $criterion));
        }
    }

    public function test_no_scenario_claims_a_criterion_the_specification_lacks(): void
    {
        $unknownCriteria = array_diff(self::criteriaTaggedOnScenarios(), self::criteriaOfTheSpecification());

        self::assertSame([], array_values(array_unique($unknownCriteria)));
    }

    public function test_the_specification_is_read(): void
    {
        self::assertNotSame([], self::criteriaOfTheSpecification(), 'No acceptance criterion was found in the spec.');
    }

    /**
     * @return list<string>
     */
    private static function criteriaOfTheSpecification(): array
    {
        return GherkinScenarioTags::criteriaOfTheSpecification(self::contentsOf(self::SPECIFICATION));
    }

    /**
     * Every feature Behat loads, subdirectories included.
     *
     * @return list<string> one entry per scenario that carries the tag
     */
    private static function criteriaTaggedOnScenarios(): array
    {
        $criteria = [];
        $features = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(self::FEATURES, FilesystemIterator::SKIP_DOTS));
        foreach ($features as $file) {
            if ($file instanceof SplFileInfo && 'feature' === $file->getExtension()) {
                array_push($criteria, ...GherkinScenarioTags::criteriaOf(self::contentsOf($file->getPathname())));
            }
        }

        return $criteria;
    }

    private static function contentsOf(string $file): string
    {
        $contents = file_get_contents($file);
        self::assertIsString($contents, sprintf('%s cannot be read.', $file));

        return $contents;
    }
}
