<?php

declare(strict_types=1);

namespace App\Tests\Integration\Infrastructure\Persistence\InMemory;

use App\Core\Component\Vending\Domain\Machine\VendingMachineRepository;
use App\Infrastructure\Persistence\InMemory\InMemoryVendingMachineRepository;
use App\Tests\Integration\Infrastructure\Persistence\VendingMachineRepositoryContract;
use PHPUnit\Framework\Attributes\Group;

#[Group('BR-22')]
final class InMemoryVendingMachineRepositoryTest extends VendingMachineRepositoryContract
{
    protected function emptyRepository(): VendingMachineRepository
    {
        return new InMemoryVendingMachineRepository();
    }
}
