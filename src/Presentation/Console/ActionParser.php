<?php

declare(strict_types=1);

namespace App\Presentation\Console;

use App\Core\Component\Vending\Application\Command\InsertCoin;
use App\Core\Component\Vending\Application\Command\ReturnCoins;
use App\Core\Component\Vending\Application\Command\SelectProduct;
use App\Core\Component\Vending\Application\Command\ServiceMachine;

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

    /**
     * @throws CannotParseAction
     */
    public function commandFor(string $token, string $machineId): object
    {
        $action = strtoupper(trim($token));

        $coinMinorUnits = AmountNotation::minorUnitsOf($action);
        if (null !== $coinMinorUnits) {
            return new InsertCoin($machineId, $coinMinorUnits);
        }
        if ('RETURN-COIN' === $action) {
            return new ReturnCoins($machineId);
        }
        if (str_starts_with($action, self::PRODUCT_PREFIX) && strlen($action) > strlen(self::PRODUCT_PREFIX)) {
            return new SelectProduct($machineId, substr($action, strlen(self::PRODUCT_PREFIX)));
        }
        if ('SERVICE' === $action || str_starts_with($action, 'SERVICE ')) {
            return $this->serviceFor($action, trim($token), $machineId);
        }

        throw CannotParseAction::becauseTokenIsNotRecognised(trim($token));
    }

    private function serviceFor(string $action, string $token, string $machineId): ServiceMachine
    {
        $slotUnits = [];
        $coinTubeCounts = [];
        $targetsSet = [];
        $pairs = preg_split('/\s+/', trim(substr($action, strlen('SERVICE'))), -1, PREG_SPLIT_NO_EMPTY);
        foreach (false === $pairs ? [] : $pairs as $pair) {
            if (1 !== preg_match('/^([^=]+)=(\d{1,4})$/', $pair, $parts)) {
                throw CannotParseAction::becauseTokenIsNotRecognised($token);
            }
            $coinMinorUnits = AmountNotation::minorUnitsOf($parts[1]);
            $target = null === $coinMinorUnits ? 'slot ' . $parts[1] : 'tube ' . $coinMinorUnits;
            if (isset($targetsSet[$target])) {
                throw CannotParseAction::becauseServiceTargetIsRepeated($token, $parts[1]);
            }
            $targetsSet[$target] = true;
            if (null === $coinMinorUnits) {
                $slotUnits[] = ['selector' => $parts[1], 'units' => (int) $parts[2]];
            } else {
                $coinTubeCounts[] = ['minorUnits' => $coinMinorUnits, 'count' => (int) $parts[2]];
            }
        }

        return new ServiceMachine($machineId, $slotUnits, $coinTubeCounts);
    }
}
