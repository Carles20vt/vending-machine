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

    public function test_without_a_storage_the_machine_is_stored_in_a_database(): void
    {
        [$exitCode, , $errorOutput] = $this->vending(['run', '1'], ['VENDING_STORAGE' => '']);

        self::assertSame(0, $exitCode, $errorOutput);
        self::assertFileExists($this->stateDirectory . '/vending.sqlite');
        self::assertFileDoesNotExist($this->stateDirectory . '/default.json');
    }

    public function test_an_unknown_storage_is_a_usage_error(): void
    {
        [$exitCode, $standardOutput, $errorOutput] = $this->vending(['run', '1'], ['VENDING_STORAGE' => 'mysql']);

        self::assertSame(2, $exitCode);
        self::assertSame('', $standardOutput);
        self::assertSame("! There is no storage \"mysql\"; use \"database\" or \"json\". [STORAGE_IS_UNKNOWN]\n", $errorOutput);
    }

    public function test_the_database_url_says_where_the_database_is(): void
    {
        $databaseFile = $this->stateDirectory . '/elsewhere.sqlite';

        [$exitCode, , $errorOutput] = $this->vending(['run', '1'], ['VENDING_STORAGE' => 'database', 'VENDING_DATABASE_URL' => 'pdo-sqlite:///' . $databaseFile]);

        self::assertSame(0, $exitCode, $errorOutput);
        self::assertFileExists($databaseFile);
        self::assertFileDoesNotExist($this->stateDirectory . '/vending.sqlite');
    }

    /**
     * The storage the suite runs with (`VENDING_STORAGE=json vendor/bin/phpunit`)
     * reaches the process too, unless a test sets its own.
     *
     * @param list<string>          $arguments
     * @param array<string, string> $environment
     *
     * @return array{int, string, string}
     */
    private function vending(array $arguments, array $environment = []): array
    {
        $storage = getenv('VENDING_STORAGE');
        $process = proc_open(
            [PHP_BINARY, dirname(__DIR__, 4) . '/bin/vending', ...$arguments],
            [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
            null,
            $environment + [
                'VENDING_STATE_DIR' => $this->stateDirectory,
                'VENDING_STORAGE' => false === $storage ? '' : $storage,
                'PATH' => (string) getenv('PATH'),
            ],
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
