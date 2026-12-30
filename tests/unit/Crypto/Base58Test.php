<?php

declare(strict_types=1);

namespace Belisoful\Monero\Test\Unit\Crypto;

use Belisoful\Monero\Crypto\Base58;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class Base58Test extends TestCase
{
	/** From tests/unit_tests/base58.cpp of Monero. */
	#[DataProvider('provideGood')]
	public function testDecodes(string $text, string $hex): void
	{
		self::assertSame($hex, \bin2hex((string) Base58::decode($text)));
	}

	/** @return iterable<array{string, string}> */
	public static function provideGood(): iterable
	{
		yield ['', ''];
		yield ['11', '00'];
		yield ['1z', '39'];
		yield ['5Q', 'ff'];
		yield ['15R', '0100'];
		yield ['LUv', 'ffff'];
		yield ['11LUw', '010000'];
		yield ['2UzHL', 'ffffff'];
		yield ['7YXq9G', 'ffffffff'];
		yield ['VtB5VXc', 'ffffffffff'];
		yield ['3CUsUpv9t', 'ffffffffffff'];
		yield ['Ahg1opVcGW', 'ffffffffffffff'];
		yield ['jpXCZedGfVQ', 'ffffffffffffffff'];
		yield ['22222222222', '06156013762879f7'];
		yield ['1z111111111', '05e022ba374b2a00'];
		yield ['jpXCZedGfVQ5Q', 'ffffffffffffffffff'];
	}

	/** Too large for its bytes, of a length no block has, or with a character that is not used. */
	public function testRefuses(): void
	{
		$texts = [
			'1', 'z', '5R', 'zz', 'LUw', 'zzz', '1111', '2UzHM', '7YXq9H', 'VtB5VXd', '11111111', '3CUsUpv9u', 'Ahg1opVcGX', 'jpXCZedGfVR',
			'zzzzzzzzzzz', '01111111111', '11111111110', '11111011111', 'I1111111111', 'O1111111111', 'l1111111111', '_1111111111',
			'123456789AB1', '123456789ABzzzz', '123456789AB11111111',
		];
		self::assertSame([], \array_filter($texts, fn (string $text): bool => Base58::decode($text) !== null));
	}
}
