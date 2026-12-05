<?php

declare(strict_types=1);

namespace App\Presentation\Console;

use App\Core\Component\Vending\Application\Command\InsertCoin;
use App\Core\Component\Vending\Domain\Coin\Coin;
use App\Core\Component\Vending\Domain\Exception\VendingMachineException;
use App\Core\Port\Command as ApplicationCommand;
use App\Core\Port\CommandBus;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\StreamableInputInterface;
use Symfony\Component\Console\Output\ConsoleOutputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * `bin/vending run "1, 0.25, GET-SODA"`: runs a sequence of actions, one at a
 * time, and prints what leaves the machine after each one.
 *
 * A refused action is reported on standard error and the sequence goes on
 * (BR-23); a refused coin is given back. Exit codes: 0 when the sequence ran,
 * 1 when storage fails, 2 for a usage error. Any other refusal while the
 * machine is being prepared means its preset is invalid: a configuration bug
 * that propagates instead of passing for a storage failure.
 */
final class RunCommand extends Command
{
    public function __construct(
        private readonly MachineOnFirstUse $machineOnFirstUse,
        private readonly ActionParser $actionParser,
        private readonly CommandBus $commandBus,
        private readonly ConsoleDispenser $dispenser,
        private readonly ErrorPresenter $errorPresenter,
    ) {
        parent::__construct('run');
    }

    protected function configure(): void
    {
        $this
            ->setDescription('Runs a sequence of actions separated by commas or new lines')
            ->addArgument('sequence', InputArgument::OPTIONAL, 'Actions separated by commas or new lines, for example "1, 0.25, GET-SODA"; read from standard input when omitted');
        MachineOption::addTo($this);
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $errorOutput = $output instanceof ConsoleOutputInterface ? $output->getErrorOutput() : $output;
        $machineId = MachineOption::valueOf($input);

        try {
            $tokens = $this->tokensOf($this->sequenceFrom($input));
            $this->machineOnFirstUse->ensureInstalled($machineId);
        } catch (VendingMachineException $failure) {
            $exitCode = $this->errorPresenter->exitCodeFor($failure) ?? throw $failure;
            $errorOutput->writeln($this->errorPresenter->lineFor($failure));

            return $exitCode;
        }

        foreach ($tokens as $token) {
            $refusal = $this->runToken($token, $machineId, $errorOutput);
            $this->writeResponseTo($output);
            $stopsTheSequence = null !== $refusal && $this->errorPresenter->isStorageFailure($refusal);
            if ($stopsTheSequence) {
                return ErrorPresenter::STORAGE_FAILURE;
            }
        }

        return self::SUCCESS;
    }

    /**
     * Runs one action and reports its refusal, if any, so the sequence can go on.
     */
    private function runToken(string $token, string $machineId, OutputInterface $errorOutput): ?VendingMachineException
    {
        try {
            $this->runAction($token, $machineId);

            return null;
        } catch (VendingMachineException $refusal) {
            $errorOutput->writeln($this->errorPresenter->lineFor($refusal));

            return $refusal;
        }
    }

    private function writeResponseTo(OutputInterface $output): void
    {
        $response = $this->dispenser->takeResponse();
        if (null === $response) {
            return;
        }
        $output->writeln($response);
    }

    /**
     * @throws VendingMachineException
     */
    private function runAction(string $token, string $machineId): void
    {
        $command = $this->actionParser->commandFor($token, $machineId);
        try {
            $this->commandBus->dispatch($command);
        } catch (VendingMachineException $refusal) {
            $this->giveBackIfACoin($command);

            throw $refusal;
        }
    }

    private function giveBackIfACoin(ApplicationCommand $command): void
    {
        if (!$command instanceof InsertCoin) {
            return;
        }
        if ($command->coinMinorUnits <= 0) {
            return;
        }
        $this->dispenser->dispenseCoins(Coin::ofMinorUnits($command->coinMinorUnits));
    }

    private function sequenceFrom(InputInterface $input): string
    {
        $sequence = $input->getArgument('sequence');
        if (is_string($sequence)) {
            return $sequence;
        }
        $stream = $input instanceof StreamableInputInterface ? $input->getStream() : null;
        $stream ??= STDIN;
        if (stream_isatty($stream)) {
            return '';
        }
        $contents = stream_get_contents($stream);

        return false === $contents ? '' : $contents;
    }

    /**
     * @return non-empty-list<string>
     *
     * @throws CannotRunSequence
     */
    private function tokensOf(string $sequence): array
    {
        $pieces = preg_split('/[,\r\n]/', $sequence);
        $tokens = array_values(array_filter(
            array_map(trim(...), false === $pieces ? [] : $pieces),
            static fn(string $token): bool => '' !== $token,
        ));
        if ([] === $tokens) {
            throw CannotRunSequence::becauseSequenceIsEmpty();
        }

        return $tokens;
    }
}
