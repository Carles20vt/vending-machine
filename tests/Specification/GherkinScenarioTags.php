<?php

declare(strict_types=1);

namespace App\Tests\Specification;

use UnexpectedValueException;

/**
 * Reads acceptance criterion tags (`@AC-nn`) from Gherkin features and the
 * criteria (`- **AC-nn:**`) from the spec, strictly enough that a criterion
 * cannot be miscounted or silently lost.
 */
final class GherkinScenarioTags
{
    private const string SCENARIO_KEYWORD = '/^(Scenario|Scenario Outline|Scenario Template|Example):/';
    private const string CRITERION_TAG = '/^@(AC-\d{2})$/';
    private const string CRITERION_LINE = '/^- \*\*(AC-\d{2}):\*\*/';

    /**
     * One entry per scenario that carries a criterion tag. Tags apply to the
     * next keyword line; a criterion tag on anything but a scenario is refused,
     * because Behat would apply a Feature's tag to all of its scenarios.
     *
     * @return list<string>
     *
     * @throws UnexpectedValueException
     */
    public static function criteriaOf(string $feature): array
    {
        $criteria = [];
        $pendingCriteria = [];
        foreach (array_map(trim(...), explode("\n", $feature)) as $line) {
            if ('' === $line || str_starts_with($line, '#') || str_starts_with($line, '|')) {
                continue;
            }
            if (str_starts_with($line, '@')) {
                array_push($pendingCriteria, ...self::criterionTagsIn($line));

                continue;
            }
            if ([] !== $pendingCriteria && 1 !== preg_match(self::SCENARIO_KEYWORD, $line)) {
                throw new UnexpectedValueException(sprintf('%s must tag a scenario, not "%s".', implode(', ', $pendingCriteria), $line));
            }
            array_push($criteria, ...$pendingCriteria);
            $pendingCriteria = [];
        }

        return $criteria;
    }

    /**
     * @return list<string> "AC-01", "AC-02"…
     *
     * @throws UnexpectedValueException when a line names a criterion in another format
     */
    public static function criteriaOfTheSpecification(string $specification): array
    {
        $criteria = [];
        foreach (explode("\n", $specification) as $line) {
            if (!str_contains($line, '**AC-')) {
                continue;
            }
            if (1 !== preg_match(self::CRITERION_LINE, $line, $match)) {
                throw new UnexpectedValueException(sprintf('The criterion line "%s" is not written as "- **AC-nn:**".', $line));
            }
            $criteria[] = $match[1];
        }

        return $criteria;
    }

    /**
     * @return list<string>
     */
    private static function criterionTagsIn(string $tagLine): array
    {
        $criteria = [];
        foreach (explode(' ', $tagLine) as $tag) {
            if (1 === preg_match(self::CRITERION_TAG, $tag, $match)) {
                $criteria[] = $match[1];
            }
        }

        return $criteria;
    }
}
