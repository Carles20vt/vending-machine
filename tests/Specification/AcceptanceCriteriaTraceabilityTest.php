<?php

declare(strict_types=1);

namespace App\Tests\Specification;

use PHPUnit\Framework\TestCase;

/**
 * Every acceptance criterion of the spec is proven by exactly one Behat
 * scenario tagged with its identifier, and no scenario claims a criterion the
 * spec does not have (docs/process.md, spec-anchored).
 *
 * A Scenario Outline counts once. Tags on a Feature or on an Examples table
 * do not count: they do not belong to one scenario.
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
     * @return list<string> "AC-01", "AC-02"…, from the "- **AC-nn:**" lines
     */
    private static function criteriaOfTheSpecification(): array
    {
        preg_match_all('/^- \*\*(AC-\d{2}):\*\*/m', self::contentsOf(self::SPECIFICATION), $matches);

        return $matches[1];
    }

    /**
     * @return list<string> one entry per scenario that carries the tag
     */
    private static function criteriaTaggedOnScenarios(): array
    {
        $files = glob(self::FEATURES . '/*.feature');
        $criteria = [];
        foreach (false === $files ? [] : $files as $file) {
            array_push($criteria, ...self::criteriaTaggedOnScenariosOf(self::contentsOf($file)));
        }

        return $criteria;
    }

    /**
     * Tags apply to the next keyword line; only a scenario keyword keeps them.
     *
     * @return list<string>
     */
    private static function criteriaTaggedOnScenariosOf(string $feature): array
    {
        $criteria = [];
        $pendingTags = [];
        foreach (array_map(trim(...), explode("\n", $feature)) as $line) {
            if ('' === $line || str_starts_with($line, '#')) {
                continue;
            }
            if (str_starts_with($line, '@')) {
                array_push($pendingTags, ...array_filter(explode(' ', $line), static fn(string $tag): bool => '' !== $tag));

                continue;
            }
            if (1 === preg_match('/^Scenario( Outline| Template)?:/', $line)) {
                foreach ($pendingTags as $tag) {
                    if (1 === preg_match('/^@(AC-\d{2})$/', $tag, $match)) {
                        $criteria[] = $match[1];
                    }
                }
            }
            $pendingTags = [];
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
