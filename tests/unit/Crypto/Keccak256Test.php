<?php

declare(strict_types=1);

namespace Belisoful\Monero\Test\Unit\Crypto;

use Belisoful\Monero\Crypto\Keccak256;
use PHPUnit\Framework\TestCase;

final class Keccak256Test extends TestCase
{
	/** From tests/hash/tests-fast.txt of Monero, chosen around the lengths where a block ends. */
	public function testVectorsOfMonero(): void
	{
		$lines = (array) \file(__DIR__ . '/keccak.txt', \FILE_IGNORE_NEW_LINES);
		self::assertGreaterThan(9, \count($lines));
		foreach ($lines as $line) {
			[$hash, $data] = \explode(' ', (string) $line);
			self::assertSame($hash, \bin2hex(Keccak256::hash($data === 'x' ? '' : (string) \hex2bin($data))));
		}
	}

	/** Lengths no vector covers, by the difference from PHP's SHA-3: it is another hash. */
	public function testItIsNotSha3(): void
	{
		self::assertNotSame(\hash('sha3-256', 'abc'), \bin2hex(Keccak256::hash('abc')));
		self::assertSame('4e03657aea45a94fc7d47ba826c8d667c0d1e6e33a64a036ec44f58fa12d6c45', \bin2hex(Keccak256::hash('abc')));
	}
}
