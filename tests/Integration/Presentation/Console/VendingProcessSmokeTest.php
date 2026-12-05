<?php

declare(strict_types=1);

namespace App\Tests\Integration\Presentation\Console;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Runs the real `bin/vending` process for the three examples of the challenge
 * (AC-01, AC-02, AC-03), so the entry script, the autoloader and the wiring
 * are proven together, outside the test runner's process.
 */
final class VendingProcessSmokeTest extends TestCase
{
    private string $stateDirectory;

    protected function setUp(): void
    {
        $this->stateDirectory = sys_get_temp_dir() . '/vending-smoke-' . bin2hex(random_bytes(6));
    }

    protected function tearDown(): void
    {
        $files = glob($this->stateDirectory . '/*');
        foreach (false === $files ? [] : $files as $file) {
            unlink($file);
        }
        if (is_dir($this->stateDirectory)) {
            rmdir($this->stateDirectory);
        }
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function challengeExamples(): iterable
    {
        yield 'AC-01 exact payment' => ['1, 0.25, 0.25, GET-SODA', "-> SODA\n"];
        yield 'AC-02 coins returned' => ['0.10, 0.10, RETURN-COIN', "-> 0.10, 0.10\n"];
        yield 'AC-03 product then change' => ['1, GET-WATER', "-> WATER, 0.25, 0.10\n"];
    }

    #[DataProvider('challengeExamples')]
    public function test_the_challenge_example_runs_as_a_real_process(string $sequence, string $expectedOutput): void
    {
        [$exitCode, $standardOutput, $errorOutput] = $this->vending(['run', $sequence]);

        self::assertSame(0, $exitCode, $errorOutput);
        self::assertSame($expectedOutput, $standardOutput);
        self::assertSame('', $errorOutput);
    }

    /**
     * @param list<string> $arguments
     *
     * @return array{int, string, string}
     */
    private function vending(array $arguments): array
    {
        $process = proc_open(
            [PHP_BINARY, dirname(__DIR__, 4) . '/bin/vending', ...$arguments],
            [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
            null,
            ['VENDING_STATE_DIR' => $this->stateDirectory, 'PATH' => (string) getenv('PATH')],
        );
        self::assertIsResource($process);
        fclose($pipes[0]);
        $standardOutput = (string) stream_get_contents($pipes[1]);
        $errorOutput = (string) stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);

        return [proc_close($process), $standardOutput, $errorOutput];
    }
}
