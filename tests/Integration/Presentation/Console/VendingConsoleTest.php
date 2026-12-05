<?php

declare(strict_types=1);

namespace App\Tests\Integration\Presentation\Console;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Application;
use Symfony\Component\Console\Tester\ApplicationTester;

/**
 * The output contract and exit codes of `bin/vending`, through the real wiring
 * of config/application.php on a temporary state directory.
 */
#[Group('BR-23')]
final class VendingConsoleTest extends TestCase
{
    private string $stateDirectory;

    protected function setUp(): void
    {
        $this->stateDirectory = sys_get_temp_dir() . '/vending-console-' . bin2hex(random_bytes(6));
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

    public function test_a_sequence_with_refusals_still_exits_with_success(): void
    {
        $tester = $this->tester();

        $exitCode = $tester->run(['command' => 'run', 'sequence' => '1, FOO, GET-WATER'], ['capture_stderr_separately' => true]);

        self::assertSame(0, $exitCode);
        self::assertSame("-> WATER, 0.25, 0.10\n", $tester->getDisplay());
        self::assertSame("! The input \"FOO\" is not recognised. [TOKEN_IS_NOT_RECOGNISED]\n", $tester->getErrorOutput());
    }

    public function test_a_coin_of_no_value_is_rejected_and_nothing_is_given_back(): void
    {
        $tester = $this->tester();

        $exitCode = $tester->run(['command' => 'run', 'sequence' => '0'], ['capture_stderr_separately' => true]);

        self::assertSame(0, $exitCode);
        self::assertSame('', $tester->getDisplay());
        self::assertSame("! A coin must have a positive value, got 0 minor units. [COIN_VALUE_IS_NOT_POSITIVE]\n", $tester->getErrorOutput());
    }

    public function test_it_reads_the_sequence_from_standard_input_when_no_argument_is_given(): void
    {
        $tester = $this->tester();
        $tester->setInputs(['1, 0.25, 0.25, GET-SODA']);

        $exitCode = $tester->run(['command' => 'run'], ['capture_stderr_separately' => true]);

        self::assertSame(0, $exitCode);
        self::assertSame("-> SODA\n", $tester->getDisplay());
    }

    public function test_actions_on_separate_lines_of_standard_input_are_separate_actions(): void
    {
        $tester = $this->tester();
        $tester->setInputs(["1\n0.25", "0.25,GET-SODA"]);

        $exitCode = $tester->run(['command' => 'run'], ['capture_stderr_separately' => true]);

        self::assertSame(0, $exitCode, $tester->getErrorOutput());
        self::assertSame("-> SODA\n", $tester->getDisplay());
    }

    public function test_an_empty_sequence_is_a_usage_error(): void
    {
        $tester = $this->tester();

        $exitCode = $tester->run(['command' => 'run', 'sequence' => ' , '], ['capture_stderr_separately' => true]);

        self::assertSame(2, $exitCode);
        self::assertStringContainsString('[SEQUENCE_IS_EMPTY]', $tester->getErrorOutput());
    }

    public function test_a_machine_without_a_preset_is_a_usage_error_for_both_commands(): void
    {
        $run = $this->tester();
        $status = $this->tester();

        self::assertSame(2, $run->run(['command' => 'run', 'sequence' => '1', '--machine' => 'unknown'], ['capture_stderr_separately' => true]));
        self::assertSame(2, $status->run(['command' => 'status', '--machine' => 'unknown'], ['capture_stderr_separately' => true]));
        self::assertStringContainsString('[MACHINE_HAS_NO_PRESET]', $run->getErrorOutput());
        self::assertStringContainsString('[MACHINE_HAS_NO_PRESET]', $status->getErrorOutput());
        self::assertDirectoryDoesNotExist($this->stateDirectory);
    }

    public function test_an_unreadable_stored_state_is_a_storage_failure_for_both_commands(): void
    {
        mkdir($this->stateDirectory);
        file_put_contents($this->stateDirectory . '/default.json', '{not json');
        $run = $this->tester('json');
        $status = $this->tester('json');

        self::assertSame(1, $run->run(['command' => 'run', 'sequence' => '1'], ['capture_stderr_separately' => true]));
        self::assertSame(1, $status->run(['command' => 'status'], ['capture_stderr_separately' => true]));
        self::assertStringContainsString('[STORED_STATE_IS_UNREADABLE]', $run->getErrorOutput());
        self::assertStringContainsString('[STORED_STATE_IS_UNREADABLE]', $status->getErrorOutput());
        self::assertSame('', $run->getDisplay());
    }

    public function test_a_storage_failure_stops_the_sequence_and_gives_the_coin_back(): void
    {
        $this->tester()->run(['command' => 'run', 'sequence' => '0.05']);
        chmod($this->stateDirectory, 0o555);
        $tester = $this->tester();

        try {
            $exitCode = $tester->run(['command' => 'run', 'sequence' => '1, 0.25'], ['capture_stderr_separately' => true]);
        } finally {
            chmod($this->stateDirectory, 0o775);
        }

        self::assertSame(1, $exitCode);
        self::assertSame("-> 1\n", $tester->getDisplay());
        self::assertSame(1, substr_count($tester->getErrorOutput(), '[STORAGE_IS_UNAVAILABLE]'));
    }

    public function test_the_status_shows_the_machine_in_console_notation(): void
    {
        $this->tester()->run(['command' => 'run', 'sequence' => '1, 0.25']);
        $tester = $this->tester();

        $exitCode = $tester->run(['command' => 'status'], ['capture_stderr_separately' => true]);

        self::assertSame(0, $exitCode);
        self::assertStringContainsString('Balance 1.25 of 5', $tester->getDisplay());
        self::assertStringContainsString('Inserted coins: 1, 0.25', $tester->getDisplay());
        self::assertMatchesRegularExpression('/WATER\s+Water\s+0\.65\s+10\/10/', $tester->getDisplay());
        self::assertStringContainsString('Cash box: none', $tester->getDisplay());
    }

    public function test_the_status_marks_a_sold_out_product_and_lists_what_can_be_bought(): void
    {
        $this->tester()->run(['command' => 'run', 'sequence' => 'SERVICE WATER=0 JUICE=4 SODA=1']);

        $display = $this->statusDisplay();

        self::assertMatchesRegularExpression('/^\s+WATER\s+Water\s+0\.65\s+0\/10\s+SOLD OUT$/m', $display);
        self::assertMatchesRegularExpression('/^\s+JUICE\s+Juice\s+1\s+4\/10$/m', $display);
        self::assertMatchesRegularExpression('/^In stock: JUICE, SODA$/m', $display);
    }

    public function test_the_status_says_none_is_in_stock_when_every_slot_is_empty(): void
    {
        $this->tester()->run(['command' => 'run', 'sequence' => 'SERVICE WATER=0 JUICE=0 SODA=0']);

        self::assertMatchesRegularExpression('/^In stock: none$/m', $this->statusDisplay());
    }

    public function test_the_database_storage_keeps_an_sqlite_file_in_the_state_directory(): void
    {
        $this->tester()->run(['command' => 'run', 'sequence' => '1']);

        self::assertFileExists($this->stateDirectory . '/vending.sqlite');
        self::assertFileDoesNotExist($this->stateDirectory . '/default.json');
        self::assertStringContainsString('Balance 1 of 5', $this->statusDisplay());
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function storesAndTheirFiles(): iterable
    {
        yield 'database' => ['database', 'vending.sqlite'];
        yield 'json' => ['json', 'default.json'];
    }

    #[DataProvider('storesAndTheirFiles')]
    public function test_a_state_directory_whose_name_has_url_and_parameter_characters_is_used_as_named(string $storage, string $file): void
    {
        $this->stateDirectory .= '-a#b?c%41d%e';

        self::assertSame(0, $this->tester($storage)->run(['command' => 'run', 'sequence' => '1']));

        self::assertFileExists($this->stateDirectory . '/' . $file);
        self::assertStringContainsString('Balance 1 of 5', $this->statusDisplay($storage));
    }

    public function test_the_json_storage_keeps_one_file_per_machine(): void
    {
        $this->tester('json')->run(['command' => 'run', 'sequence' => '1']);

        self::assertFileExists($this->stateDirectory . '/default.json');
        self::assertFileDoesNotExist($this->stateDirectory . '/vending.sqlite');
        self::assertStringContainsString('Balance 1 of 5', $this->statusDisplay('json'));
    }

    private function statusDisplay(string $storage = 'database'): string
    {
        $tester = $this->tester($storage);
        $tester->run(['command' => 'status']);

        return $tester->getDisplay();
    }

    private function tester(string $storage = 'database'): ApplicationTester
    {
        /** @var callable(string, string, ?string): Application $applicationFor */
        $applicationFor = require dirname(__DIR__, 4) . '/config/application.php';
        $application = $applicationFor($this->stateDirectory, $storage, null);
        $application->setAutoExit(false);

        return new ApplicationTester($application);
    }
}
