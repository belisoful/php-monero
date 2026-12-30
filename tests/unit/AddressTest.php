<?php

declare(strict_types=1);

namespace Belisoful\Monero\Test\Unit;

use Belisoful\Monero\Address;
use Belisoful\Monero\AddressType;
use Belisoful\Monero\Exception\InvalidAddressException;
use Belisoful\Monero\Network;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class AddressTest extends TestCase
{
	private const GOOD = '42ey1afDFnn4886T7196doS9GPMzexD9gXpsZJDwVjeRVdFCSoHnv7KPbBeGpzJBzHRCAs9UxqeoyFQMYbqSWYTfJJQAWDm';

	/** From tests/functional_tests/validate_address.py of Monero. */
	#[DataProvider('provideAddresses')]
	public function testParses(Network $network, AddressType $type, ?string $paymentId, string $text): void
	{
		$address = Address::parse($text);
		self::assertSame([$network, $type, $paymentId, $text], [$address->network, $address->type, $address->paymentId, (string) $address]);
		self::assertTrue($address->isFor($network));
		self::assertSame($network === Network::Mainnet, $address->isFor(Network::Regtest));
		self::assertSame($network === Network::Stagenet, $address->isFor(Network::Stagenet));
	}

	/** @return iterable<array{Network, AddressType, ?string, string}> */
	public static function provideAddresses(): iterable
	{
		yield [Network::Mainnet, AddressType::Standard, null, self::GOOD];
		yield [Network::Mainnet, AddressType::Integrated, '7ecf637941e80436', '4BxSHvcgTwu25WooY4BVmgdcKwZu5EksVZSZkDd6ooxSVVqQ4ubxXkhLF6hEqtw96i9cf3cVfLw8UWe95bdDKfRQeYtPwLm1Jiw7AKt2LY'];
		yield [Network::Mainnet, AddressType::Subaddress, null, '8AsN91rznfkBGTY8psSNkJBg9SZgxxGGRUhGwRptBhgr5XSQ1XzmA9m8QAnoxydecSh5aLJXdrgXwTDMMZ1AuXsN1EX5Mtm'];
		yield [Network::Testnet, AddressType::Standard, null, '9ujeXrjzf7bfeK3KZdCqnYaMwZVFuXemPU8Ubw335rj2FN1CdMiWNyFV3ksEfMFvRp9L9qum5UxkP5rN9aLcPxbH1au4WAB'];
		yield [Network::Testnet, AddressType::Integrated, '19adfa88f98a0cad', 'AApMA1VuhiCaHzr5X2KXi2Zc9oJ3VaGjkfChxxpRpxkyKf1NetvbRbQTbFMrGkr85DjnEH7JsBaoUFsgKwZnmtnVWnoB8MDotCsLb7eWwz'];
		yield [Network::Testnet, AddressType::Subaddress, null, 'BdKg9udkvckC5T58a8Nmtb6BNsgRAxs7uA2D49sWNNX5HPW5Us6Wxu8QMXrnSx3xPBQQ2iu9kwEcRGAoiz6EPmcZKbF62GS'];
		yield [Network::Stagenet, AddressType::Standard, null, '53teqCAESLxeJ1REzGMAat1ZeHvuajvDiXqboEocPaDRRmqWoVPzy46GLo866qRFjbNhfkNckyhST3WEvBviDwpUDd7DSzB'];
		yield [Network::Stagenet, AddressType::Integrated, 'c9cacaa2456f3a1e', '5K8mwfjumVseCcQEjNbf59Um6R9NfVUNkHTLhhPCmNvgDLVS88YW5tScnm83rw9mfgYtchtDDTW5jEfMhygi27j1QYphX38hg6m4VMtN29'];
		yield [Network::Stagenet, AddressType::Subaddress, null, '73LhUiix4DVFMcKhsPRG51QmCsv8dYYbL6GcQoLwEEFvPvkVvc7BhebfA4pnEFF9Lq66hwvLqBvpHjTcqvpJMHmmNjPPBqa'];
	}

	/** Every single mistyped character is noticed: here at each place, one wrong one. */
	public function testNoticesEachWrongCharacter(): void
	{
		$passed = [];
		for ($i = 0; $i < \strlen(self::GOOD); $i++) {
			$text = self::GOOD;
			$text[$i] = $text[$i] === 'x' ? 'y' : 'x';
			try {
				Address::parse($text);
				$passed[] = $text;
			} catch (InvalidAddressException) {
			}
		}
		self::assertSame([], $passed);
	}

	#[DataProvider('provideBad')]
	public function testRefuses(string $text, string $message): void
	{
		$this->expectException(InvalidAddressException::class);
		$this->expectExceptionMessage($message);
		Address::parse($text);
	}

	/** @return iterable<string, array{string, string}> */
	public static function provideBad(): iterable
	{
		yield 'empty' => ['', '95 or 106'];
		yield 'one character short' => [\substr(self::GOOD, 0, -1), '95 or 106'];
		yield 'a character of another alphabet' => ['0' . \substr(self::GOOD, 1), '95 or 106'];
		yield 'a line end after it' => [self::GOOD . "\n", '95 or 106'];
		yield 'an unknown network' => [Fixtures::address(1, 64), 'no network'];
		yield 'an integrated address without payment id' => [Fixtures::address(19, 64), 'length'];
		yield 'a standard address with one' => [Fixtures::address(18, 72), 'length'];
	}
}
