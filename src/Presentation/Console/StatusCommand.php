<?php

declare(strict_types=1);

namespace App\Presentation\Console;

use App\Core\Component\Vending\Application\Query\GetMachineStatus;
use App\Core\Component\Vending\Domain\Exception\VendingMachineException;
use App\Core\Port\QueryBus;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\ConsoleOutputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * `bin/vending status`: what the machine holds, in the console's notation.
 * Same exit codes as `run`.
 */
final class StatusCommand extends Command
{
    public function __construct(
        private readonly MachineOnFirstUse $machineOnFirstUse,
        private readonly QueryBus $queryBus,
        private readonly ErrorPresenter $errorPresenter,
    ) {
        parent::__construct('status');
    }

    protected function configure(): void
    {
        $this
            ->setDescription('Shows the balance, the products, the coin tubes and the cash box');
        MachineOption::addTo($this);
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $errorOutput = $output instanceof ConsoleOutputInterface ? $output->getErrorOutput() : $output;
        $machineId = MachineOption::valueOf($input);

        try {
            $this->machineOnFirstUse->ensureInstalled($machineId);
            $status = $this->queryBus->ask(new GetMachineStatus($machineId));
        } catch (CannotUseMachine $usageError) {
            $errorOutput->writeln($this->errorPresenter->lineFor($usageError));

            return RunCommand::USAGE_ERROR;
        } catch (VendingMachineException $failure) {
            if (!$this->errorPresenter->isStorageFailure($failure)) {
                throw $failure;
            }
            $errorOutput->writeln($this->errorPresenter->lineFor($failure));

            return RunCommand::STORAGE_FAILURE;
        }

        $output->writeln(sprintf('Machine %s', $machineId));
        $output->writeln(sprintf('Balance %s of %s', AmountNotation::of($status->balanceMinorUnits), AmountNotation::of($status->maximumBalanceMinorUnits)));
        $output->writeln(sprintf('Inserted coins: %s', self::coins($status->insertedCoinsInMinorUnits)));
        $output->writeln('Products:');
        foreach ($status->slots as $slot) {
            $output->writeln(sprintf('  %-6s %-8s %6s  %d/%d', $slot->selector, $slot->productName, AmountNotation::of($slot->priceMinorUnits), $slot->quantity, $slot->capacity));
        }
        $output->writeln('Coin tubes:');
        foreach ($status->coinTubes as $tube) {
            $output->writeln(sprintf('  %6s  %d/%d', AmountNotation::of($tube->coinMinorUnits), $tube->count, $tube->capacity));
        }
        $output->writeln(sprintf('Cash box: %s', self::coins($status->cashBoxCoinsInMinorUnits)));

        return self::SUCCESS;
    }

    /**
     * @param list<int> $coinsInMinorUnits
     */
    private static function coins(array $coinsInMinorUnits): string
    {
        return [] === $coinsInMinorUnits ? 'none' : implode(', ', array_map(AmountNotation::of(...), $coinsInMinorUnits));
    }
}
