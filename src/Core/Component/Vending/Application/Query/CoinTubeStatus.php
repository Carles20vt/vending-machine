<?php

declare(strict_types=1);

namespace App\Core\Component\Vending\Application\Query;

final readonly class CoinTubeStatus
{
    public function __construct(
        public int $coinMinorUnits,
        public int $count,
        public int $capacity,
    ) {}
}
