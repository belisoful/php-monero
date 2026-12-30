<?php

declare(strict_types=1);

namespace Belisoful\Monero\Test\Unit\Browser;

use Belisoful\Monero\Browser\Target;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class TargetTest extends TestCase
{
	/** Compared with whole numbers of any size, which GMP has and PHP has not. */
	public function testAgreesWithGmp(): void
	{
		$random = new \Random\Randomizer(new \Random\Engine\Mt19937(1));
		$wrong = [];
		$met = 0;
		for ($i = 0; $i < 3000; $i++) {
			$length = $i % 2 ? 4 : 8;
			$bytes = \substr($random->getBytes($length) . \str_repeat("\0", $length), 0, $length - $i % $length) . \str_repeat("\0", $i % $length);
			$target = \bin2hex(\substr($bytes, 0, $length));
			if (!Target::isWellFormed($target)) {
				continue;
			}
			$value = \gmp_import(\strrev((string) \hex2bin($target)));
			if ($length === 4) {
				$value = \gmp_div_q(\gmp_sub(\gmp_pow(2, 64), 1), \gmp_div_q(0xFFFFFFFF, $value));
			}
			foreach ([\gmp_sub($value, 1), $value, \gmp_import($random->getBytes(8))] as $number) {
				$last = \strrev(\str_pad((string) \gmp_export($number), 8, "\0", \STR_PAD_LEFT));
				$expected = \gmp_cmp($number, $value) < 0;
				$met += (int) $expected;
				if (Target::isMetBy($target, \bin2hex($random->getBytes(24) . $last)) !== $expected) {
					$wrong[] = $target;
				}
			}
		}
		self::assertSame([], $wrong);
		self::assertGreaterThan(2000, $met);
	}

	public function testTheEasiestTargetIsMissedByTheHighestResultOnly(): void
	{
		$highest = \str_repeat('00', 24) . \str_repeat('ff', 8);
		foreach (['ffffffff', '000000ff', 'ffffffffffffffff'] as $target) {
			self::assertFalse(Target::isMetBy($target, $highest));
			self::assertTrue(Target::isMetBy($target, \str_repeat('ff', 24) . 'fe' . \str_repeat('ff', 7)));
		}
	}

	#[DataProvider('provideMalformed')]
	public function testRefuses(string $target): void
	{
		self::assertFalse(Target::isWellFormed($target));
	}

	/** @return iterable<array{string}> */
	public static function provideMalformed(): iterable
	{
		yield from [[''], ['00000000'], ['0000000000000000'], ['ffff'], ['FFFF0000'], ["ffff0000\n"], ['ffff00000'], ['gggggggg']];
	}
}
