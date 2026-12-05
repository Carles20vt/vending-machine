<?php

declare(strict_types=1);

namespace App\Presentation\Console;

use App\Core\Component\Vending\Application\Command\InsertCoin;
use App\Core\Component\Vending\Application\Command\ReturnCoins;
use App\Core\Component\Vending\Application\Command\SelectProduct;
use App\Core\Component\Vending\Application\Command\ServiceMachine;
use App\Core\Port\Command;

/**
 * Turns one console token into the application command it stands for:
 *
 * - an amount ("0.25", "1")           → InsertCoin
 * - GET-<SELECTOR>                    → SelectProduct
 * - RETURN-COIN                       → ReturnCoins
 * - SERVICE [<SELECTOR>=n] [<amount>=n] → ServiceMachine
 *
 * Tokens are read case-insensitively. Values the grammar accepts but the
 * domain may refuse (a zero coin, an unknown selector) are left to the domain.
 */
final class ActionParser
{
    private const string PRODUCT_PREFIX = 'GET-';
    private const string COIN_RETURN = 'RETURN-COIN';
    private const string SERVICE = 'SERVICE';
    private const string SERVICE_PAIR = '/^([^=]+)=(\d{1,4})$/';

    /**
     * @throws CannotParseAction
     */
    public function commandFor(string $token, string $machineId): Command
    {
        $token = trim($token);
        $action = strtoupper($token);
        $coinMinorUnits = AmountNotation::minorUnitsOf($action);
        $isCoin = null !== $coinMinorUnits;

        return match (true) {
            $isCoin => new InsertCoin($machineId, $coinMinorUnits),
            self::isCoinReturn($action) => new ReturnCoins($machineId),
            self::isProductSelection($action) => new SelectProduct($machineId, self::selectorOf($action)),
            self::isService($action) => self::serviceFor($action, $token, $machineId),
            default => throw CannotParseAction::becauseTokenIsNotRecognised($token),
        };
    }

    private static function isCoinReturn(string $action): bool
    {
        return self::COIN_RETURN === $action;
    }

    private static function isProductSelection(string $action): bool
    {
        return str_starts_with($action, self::PRODUCT_PREFIX) && strlen($action) > strlen(self::PRODUCT_PREFIX);
    }

    private static function selectorOf(string $productSelection): string
    {
        return substr($productSelection, strlen(self::PRODUCT_PREFIX));
    }

    private static function isService(string $action): bool
    {
        return self::SERVICE === $action || str_starts_with($action, self::SERVICE . ' ');
    }

    /**
     * Pairs are read in order, and the first faulty one decides the error.
     *
     * @throws CannotParseAction
     */
    private static function serviceFor(string $action, string $token, string $machineId): ServiceMachine
    {
        $settingsByTarget = [];
        foreach (self::servicePairsOf($action) as $pair) {
            $setting = self::serviceSettingOf($pair, $token);
            if (isset($settingsByTarget[$setting['target']])) {
                throw CannotParseAction::becauseServiceTargetIsRepeated($token, $setting['written']);
            }
            $settingsByTarget[$setting['target']] = $setting;
        }

        return new ServiceMachine($machineId, self::slotUnitsIn($settingsByTarget), self::coinTubeCountsIn($settingsByTarget));
    }

    /**
     * @param array<string, array{target: string, written: string, coinMinorUnits: int|null, count: int}> $settings
     *
     * @return list<array{selector: string, units: int}>
     */
    private static function slotUnitsIn(array $settings): array
    {
        $slotUnits = [];
        foreach ($settings as $setting) {
            if (null !== $setting['coinMinorUnits']) {
                continue;
            }
            $slotUnits[] = ['selector' => $setting['written'], 'units' => $setting['count']];
        }

        return $slotUnits;
    }

    /**
     * @param array<string, array{target: string, written: string, coinMinorUnits: int|null, count: int}> $settings
     *
     * @return list<array{minorUnits: int, count: int}>
     */
    private static function coinTubeCountsIn(array $settings): array
    {
        $coinTubeCounts = [];
        foreach ($settings as $setting) {
            if (null === $setting['coinMinorUnits']) {
                continue;
            }
            $coinTubeCounts[] = ['minorUnits' => $setting['coinMinorUnits'], 'count' => $setting['count']];
        }

        return $coinTubeCounts;
    }

    /**
     * @return list<string> "WATER=10", "0.25=50"…
     */
    private static function servicePairsOf(string $service): array
    {
        $pairs = preg_split('/\s+/', trim(substr($service, strlen(self::SERVICE))), -1, PREG_SPLIT_NO_EMPTY);

        return false === $pairs ? [] : $pairs;
    }

    /**
     * One "<target>=<count>" pair. Two ways of writing one coin ("0.10", "0.1")
     * name the same tube, so the target is keyed by its value.
     *
     * @return array{target: string, written: string, coinMinorUnits: int|null, count: int}
     *
     * @throws CannotParseAction
     */
    private static function serviceSettingOf(string $pair, string $token): array
    {
        if (1 !== preg_match(self::SERVICE_PAIR, $pair, $parts)) {
            throw CannotParseAction::becauseTokenIsNotRecognised($token);
        }
        $coinMinorUnits = AmountNotation::minorUnitsOf($parts[1]);

        return [
            'target' => null === $coinMinorUnits ? 'slot ' . $parts[1] : 'tube ' . $coinMinorUnits,
            'written' => $parts[1],
            'coinMinorUnits' => $coinMinorUnits,
            'count' => (int) $parts[2],
        ];
    }
}
