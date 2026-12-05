<?php

declare(strict_types=1);

namespace App\Presentation\Console;

use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;

/**
 * The `--machine=<id>` option both commands share.
 */
final class MachineOption
{
    private const string NAME = 'machine';
    private const string DEFAULT_MACHINE_ID = 'default';

    public static function addTo(Command $command): void
    {
        $command->addOption(self::NAME, null, InputOption::VALUE_REQUIRED, 'Id of the machine', self::DEFAULT_MACHINE_ID);
    }

    public static function valueOf(InputInterface $input): string
    {
        $machineId = $input->getOption(self::NAME);

        return is_string($machineId) ? $machineId : self::DEFAULT_MACHINE_ID;
    }
}
