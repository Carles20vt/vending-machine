<?php

declare(strict_types=1);

namespace App\Presentation\Console;

use App\Core\Component\Vending\Application\Command\InsertCoin;
use App\Core\Component\Vending\Domain\Coin\Coin;
use App\Core\Component\Vending\Domain\Exception\VendingMachineException;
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
    public const int STORAGE_FAILURE = 1;
    public const int USAGE_ERROR = 2;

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
        } catch (CannotRunSequence|CannotUseMachine $usageError) {
            $errorOutput->writeln($this->errorPresenter->lineFor($usageError));

            return self::USAGE_ERROR;
        } catch (VendingMachineException $failure) {
            if (!$this->errorPresenter->isStorageFailure($failure)) {
                throw $failure;
            }
            $errorOutput->writeln($this->errorPresenter->lineFor($failure));

            return self::STORAGE_FAILURE;
        }

        foreach ($tokens as $token) {
            $refusal = null;
            try {
                $this->runAction($token, $machineId);
            } catch (VendingMachineException $refusal) {
                $errorOutput->writeln($this->errorPresenter->lineFor($refusal));
            }
            $response = $this->dispenser->takeResponse();
            if (null !== $response) {
                $output->writeln($response);
            }
            if (null !== $refusal && $this->errorPresenter->isStorageFailure($refusal)) {
                return self::STORAGE_FAILURE;
            }
        }

        return self::SUCCESS;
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
            if ($command instanceof InsertCoin && $command->coinMinorUnits > 0) {
                $this->dispenser->dispenseCoins(Coin::ofMinorUnits($command->coinMinorUnits));
            }

            throw $refusal;
        }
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
