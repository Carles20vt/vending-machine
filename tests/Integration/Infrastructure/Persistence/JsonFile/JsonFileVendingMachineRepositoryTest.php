<?php

declare(strict_types=1);

namespace App\Tests\Integration\Infrastructure\Persistence\JsonFile;

use App\Core\Component\Vending\Domain\Coin\Coin;
use App\Core\Component\Vending\Domain\Exception\CannotFindMachine;
use App\Core\Component\Vending\Domain\Exception\CannotLoadMachine;
use App\Core\Component\Vending\Domain\Exception\CannotSaveMachine;
use App\Core\Component\Vending\Domain\Machine\MachineId;
use App\Core\Component\Vending\Domain\Machine\VendingMachine;
use App\Core\Component\Vending\Domain\Machine\VendingMachineRepository;
use App\Core\Component\Vending\Domain\Money\Money;
use App\Core\Component\Vending\Domain\Product\Inventory;
use App\Core\Component\Vending\Domain\Product\Product;
use App\Core\Component\Vending\Domain\Product\Selector;
use App\Core\Component\Vending\Domain\Product\Slot;
use App\Infrastructure\Persistence\JsonFile\JsonFileVendingMachineRepository;
use App\Tests\Integration\Infrastructure\Persistence\VendingMachineRepositoryContract;
use App\Tests\Unit\Core\Component\Vending\Domain\Machine\VendingMachineMother;
use PHPUnit\Framework\Attributes\Group;

#[Group('BR-22')]
final class JsonFileVendingMachineRepositoryTest extends VendingMachineRepositoryContract
{
    private string $stateDirectory;

    protected function setUp(): void
    {
        $this->stateDirectory = sys_get_temp_dir() . '/vending-' . bin2hex(random_bytes(6));
        parent::setUp();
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

    protected function emptyRepository(): VendingMachineRepository
    {
        return new JsonFileVendingMachineRepository($this->stateDirectory);
    }

    public function test_the_state_is_stored_as_a_readable_document(): void
    {
        $this->emptyRepository()->save(VendingMachineMother::installed());

        $document = json_decode((string) file_get_contents($this->stateDirectory . '/machine-1.json'), true);

        self::assertIsArray($document);
        self::assertSame(1, $document['version']);
        self::assertSame(500, $document['maximumBalanceMinorUnits']);
    }

    #[Group('AC-15')]
    public function test_two_repositories_on_the_same_directory_detect_a_concurrent_save(): void
    {
        $this->emptyRepository()->save(VendingMachineMother::installed());
        $first = $this->emptyRepository();
        $second = $this->emptyRepository();
        $loadedByFirst = $first->get(MachineId::fromString('machine-1'));
        $loadedBySecond = $second->get(MachineId::fromString('machine-1'));
        $loadedByFirst->insertCoin(Coin::ofMinorUnits(25));
        $loadedBySecond->insertCoin(Coin::ofMinorUnits(10));
        $first->save($loadedByFirst);

        $this->expectExceptionObject(CannotSaveMachine::becauseItWasModifiedConcurrently(MachineId::fromString('machine-1'), 1, 2));

        $second->save($loadedBySecond);
    }

    #[Group('AC-15')]
    public function test_two_processes_saving_the_same_machine_lose_no_update(): void
    {
        $this->emptyRepository()->save(VendingMachineMother::installed());
        $coinsPerProcess = 40;

        $processes = [];
        for ($process = 0; $process < 2; ++$process) {
            $processes[] = proc_open(
                [PHP_BINARY, dirname(__DIR__) . '/insert-coins-concurrently.php', 'json', $this->stateDirectory, (string) $coinsPerProcess],
                [],
                $pipes,
            );
        }
        foreach ($processes as $process) {
            self::assertIsResource($process);
            self::assertSame(0, proc_close($process));
        }

        $machine = $this->emptyRepository()->get(MachineId::fromString('machine-1'));
        self::assertSame(2 * $coinsPerProcess * 5, $machine->balance()->minorUnits());
        self::assertSame(1 + 2 * $coinsPerProcess, $machine->version());
    }

    public function test_a_corrupt_file_cannot_be_loaded(): void
    {
        mkdir($this->stateDirectory);
        file_put_contents($this->stateDirectory . '/machine-1.json', '{not json');

        $this->expectException(CannotLoadMachine::class);

        $this->emptyRepository()->get(MachineId::fromString('machine-1'));
    }

    public function test_a_stored_state_that_breaks_an_invariant_cannot_be_loaded(): void
    {
        $this->emptyRepository()->save(VendingMachineMother::installed());
        $file = $this->stateDirectory . '/machine-1.json';
        $document = json_decode((string) file_get_contents($file), true);
        self::assertIsArray($document);
        $document['insertedCoins'] = [['minorUnits' => 100, 'count' => 6]];
        file_put_contents($file, json_encode($document));

        try {
            $this->emptyRepository()->get(MachineId::fromString('machine-1'));
            self::fail('A balance above the maximum was expected to be refused.');
        } catch (CannotLoadMachine $refusal) {
            self::assertSame('STORED_STATE_IS_UNREADABLE', $refusal->errorCode());
        }
    }

    public function test_a_stored_state_with_an_object_where_a_list_belongs_cannot_be_loaded(): void
    {
        $this->emptyRepository()->save(VendingMachineMother::installed());
        $file = $this->stateDirectory . '/machine-1.json';
        $document = json_decode((string) file_get_contents($file), true);
        self::assertIsArray($document);
        self::assertIsArray($document['slots']);
        $document['slots'] = ['first' => $document['slots'][0]];
        file_put_contents($file, json_encode($document));

        try {
            $this->emptyRepository()->get(MachineId::fromString('machine-1'));
            self::fail('Slots stored as an object were expected to be refused.');
        } catch (CannotLoadMachine $refusal) {
            self::assertSame('STORED_STATE_IS_UNREADABLE', $refusal->errorCode());
        }
    }

    public function test_a_storage_that_cannot_be_written_is_reported(): void
    {
        file_put_contents($this->stateDirectory, 'a file where the directory should be');

        try {
            $this->emptyRepository()->save(VendingMachineMother::installed());
            self::fail('The save was expected to fail.');
        } catch (CannotSaveMachine $failure) {
            self::assertSame('STORAGE_IS_UNAVAILABLE', $failure->errorCode());
        } finally {
            unlink($this->stateDirectory);
        }
    }

    public function test_a_failed_write_reports_its_cause(): void
    {
        $this->emptyRepository()->save(VendingMachineMother::installed());
        $machine = $this->emptyRepository()->get(MachineId::fromString('machine-1'));
        $machine->insertCoin(Coin::ofMinorUnits(25));
        chmod($this->stateDirectory, 0o555);

        try {
            $this->emptyRepository()->save($machine);
            self::fail('The save was expected to fail.');
        } catch (CannotSaveMachine $failure) {
            self::assertSame('STORAGE_IS_UNAVAILABLE', $failure->errorCode());
            self::assertStringContainsString('Permission denied', (string) $failure->context()['reason']);
        } finally {
            chmod($this->stateDirectory, 0o775);
        }
    }

    public function test_a_state_that_cannot_be_encoded_is_reported_and_stores_nothing(): void
    {
        $machine = VendingMachine::install(
            MachineId::fromString('machine-1'),
            VendingMachineMother::challengeCoinSet(),
            Inventory::of(Slot::holding(Selector::fromCode('WATER'), Product::named("Agua \xB1", Money::ofMinorUnits(65)), 1, 10)),
            VendingMachineMother::coinTubes([25 => 0, 10 => 0, 5 => 0]),
            Money::ofMinorUnits(500),
        );

        try {
            $this->emptyRepository()->save($machine);
            self::fail('A product name that is not UTF-8 was expected to be refused by the store.');
        } catch (CannotSaveMachine $failure) {
            self::assertSame('STORAGE_IS_UNAVAILABLE', $failure->errorCode());
            self::assertStringContainsString('the state cannot be encoded', (string) $failure->context()['reason']);
        }
        $this->expectExceptionObject(CannotFindMachine::becauseItDoesNotExist(MachineId::fromString('machine-1')));
        $this->emptyRepository()->get(MachineId::fromString('machine-1'));
    }

    public function test_a_state_that_cannot_be_put_in_place_reports_its_cause_and_leaves_no_temporary_file(): void
    {
        mkdir($this->stateDirectory . '/machine-1.json', 0o775, true);
        touch($this->stateDirectory . '/machine-1.json/blocker');

        try {
            $this->emptyRepository()->save(VendingMachineMother::installed());
            self::fail('The save was expected to fail.');
        } catch (CannotSaveMachine $failure) {
            self::assertSame('STORAGE_IS_UNAVAILABLE', $failure->errorCode());
            self::assertStringContainsString('rename', (string) $failure->context()['reason']);
            self::assertSame([], glob($this->stateDirectory . '/*.tmp'));
        } finally {
            unlink($this->stateDirectory . '/machine-1.json/blocker');
            rmdir($this->stateDirectory . '/machine-1.json');
        }
    }
}
