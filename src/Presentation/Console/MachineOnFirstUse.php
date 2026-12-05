<?php

declare(strict_types=1);

namespace App\Presentation\Console;

use App\Core\Component\Vending\Application\Command\InstallMachine;
use App\Core\Component\Vending\Domain\Exception\CannotSaveMachine;
use App\Core\Port\CommandBus;

/**
 * Installs a machine from its preset the first time the console uses it.
 *
 * The install is idempotent: a machine that already exists is a success, so
 * two first runs at the same time are safe, and a preset changed later never
 * overwrites a machine already in service.
 */
final readonly class MachineOnFirstUse
{
    private const string MACHINE_ALREADY_EXISTS = 'MACHINE_ALREADY_EXISTS';

    /**
     * @param array<string, InstallMachine> $presetsByMachineId
     */
    public function __construct(
        private CommandBus $commandBus,
        private array $presetsByMachineId,
    ) {}

    /**
     * @throws CannotUseMachine when the machine id has no preset
     */
    public function ensureInstalled(string $machineId): void
    {
        $preset = $this->presetsByMachineId[$machineId] ?? throw CannotUseMachine::becauseItHasNoPreset($machineId);

        try {
            $this->commandBus->dispatch($preset);
        } catch (CannotSaveMachine $refusal) {
            if (self::MACHINE_ALREADY_EXISTS !== $refusal->errorCode()) {
                throw $refusal;
            }
        }
    }
}
