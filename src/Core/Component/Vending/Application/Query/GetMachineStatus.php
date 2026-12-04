<?php

declare(strict_types=1);

namespace App\Core\Component\Vending\Application\Query;

use App\Core\Port\Query;

/**
 * @implements Query<MachineStatusView>
 */
final readonly class GetMachineStatus implements Query
{
    public function __construct(public string $machineId) {}
}
