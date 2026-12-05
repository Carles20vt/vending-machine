<?php

declare(strict_types=1);

namespace App\Presentation\Console;

/**
 * How amounts are written on the console: "0.25", "1", "1.35".
 * Read from text digit by digit, never through a float (BR-01).
 */
final class AmountNotation
{
    private const string PATTERN = '/^(\d{1,4})(?:\.(\d{1,2}))?$/';

    /**
     * @return int|null null when the text is not an amount
     */
    public static function minorUnitsOf(string $notation): ?int
    {
        if (1 !== preg_match(self::PATTERN, $notation, $parts)) {
            return null;
        }
        $cents = str_pad($parts[2] ?? '', 2, '0');

        return (int) $parts[1] * 100 + (int) $cents;
    }

    /**
     * Whole units without decimals, everything else with two: the spec's notation.
     */
    public static function of(int $minorUnits): string
    {
        if (0 === $minorUnits % 100) {
            return (string) intdiv($minorUnits, 100);
        }

        return sprintf('%d.%02d', intdiv($minorUnits, 100), $minorUnits % 100);
    }
}
