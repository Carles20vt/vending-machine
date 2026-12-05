<?php

declare(strict_types=1);

namespace App\Tests\Unit\Presentation\Console;

use App\Core\Component\Vending\Application\Command\InsertCoin;
use App\Core\Component\Vending\Application\Command\ReturnCoins;
use App\Core\Component\Vending\Application\Command\SelectProduct;
use App\Core\Component\Vending\Application\Command\ServiceMachine;
use App\Core\Port\Command;
use App\Presentation\Console\ActionParser;
use App\Presentation\Console\CannotParseAction;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

final class ActionParserTest extends TestCase
{
    /**
     * @return iterable<string, array{string, Command}>
     */
    public static function actions(): iterable
    {
        yield 'a coin' => ['0.25', new InsertCoin('machine-1', 25)];
        yield 'a whole coin' => ['1', new InsertCoin('machine-1', 100)];
        yield 'zero reaches the domain' => ['0', new InsertCoin('machine-1', 0)];
        yield 'a product' => ['GET-WATER', new SelectProduct('machine-1', 'WATER')];
        yield 'any configured product' => ['GET-ICED_TEA', new SelectProduct('machine-1', 'ICED_TEA')];
        yield 'lower case' => ['get-soda', new SelectProduct('machine-1', 'SODA')];
        yield 'surrounding spaces' => ['  RETURN-COIN ', new ReturnCoins('machine-1')];
        yield 'a bare service' => ['SERVICE', new ServiceMachine('machine-1', [], [])];
        yield 'a service with counts' => ['SERVICE WATER=10 0.25=50  0.05=0', new ServiceMachine(
            'machine-1',
            [['selector' => 'WATER', 'units' => 10]],
            [['minorUnits' => 25, 'count' => 50], ['minorUnits' => 5, 'count' => 0]],
        )];
    }

    #[DataProvider('actions')]
    public function test_a_token_becomes_its_command(string $token, Command $command): void
    {
        self::assertEquals($command, new ActionParser()->commandFor($token, 'machine-1'));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function unrecognisedTokens(): iterable
    {
        yield 'a word' => ['FOO'];
        yield 'a product without selector' => ['GET-'];
        yield 'three decimals' => ['0.255'];
        yield 'a negative coin' => ['-1'];
        yield 'a service with a malformed count' => ['SERVICE WATER=ten'];
        yield 'a service with a negative count' => ['SERVICE WATER=-1'];
        yield 'a service with a bare word' => ['SERVICE WATER'];
        yield 'a service glued to its first pair' => ['SERVICEWATER=1'];
    }

    #[Group('BR-23')]
    #[DataProvider('unrecognisedTokens')]
    public function test_an_unrecognised_token_is_refused_by_name(string $token): void
    {
        try {
            new ActionParser()->commandFor($token, 'machine-1');
            self::fail('The token was expected to be refused.');
        } catch (CannotParseAction $refusal) {
            self::assertSame('TOKEN_IS_NOT_RECOGNISED', $refusal->errorCode());
            self::assertSame(['token' => trim($token)], $refusal->context());
        }
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function servicesSettingATargetTwice(): iterable
    {
        yield 'a slot' => ['SERVICE WATER=3 WATER=7', 'WATER'];
        yield 'a slot in another case' => ['service water=3 Water=7', 'WATER'];
        yield 'a coin tube written two ways' => ['SERVICE 0.10=5 0.1=6', '0.1'];
    }

    #[DataProvider('servicesSettingATargetTwice')]
    public function test_a_service_that_sets_the_same_target_twice_is_refused(string $token, string $target): void
    {
        try {
            new ActionParser()->commandFor($token, 'machine-1');
            self::fail('The service was expected to be refused.');
        } catch (CannotParseAction $refusal) {
            self::assertSame('SERVICE_TARGET_IS_REPEATED', $refusal->errorCode());
            self::assertSame(['token' => $token, 'target' => $target], $refusal->context());
        }
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function servicesWithSeveralFaults(): iterable
    {
        yield 'a repetition before a malformed pair' => ['SERVICE WATER=1 WATER=2 BAD', 'SERVICE_TARGET_IS_REPEATED'];
        yield 'a malformed pair before a repetition' => ['SERVICE BAD WATER=1 WATER=2', 'TOKEN_IS_NOT_RECOGNISED'];
    }

    #[DataProvider('servicesWithSeveralFaults')]
    public function test_the_first_faulty_pair_of_a_service_decides_the_error(string $token, string $errorCode): void
    {
        try {
            new ActionParser()->commandFor($token, 'machine-1');
            self::fail('The service was expected to be refused.');
        } catch (CannotParseAction $refusal) {
            self::assertSame($errorCode, $refusal->errorCode());
        }
    }
}
