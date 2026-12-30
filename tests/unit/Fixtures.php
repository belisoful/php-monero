<?php

declare(strict_types=1);

namespace Belisoful\Monero\Test\Unit;

use Belisoful\Monero\Browser\Message\Job;
use Belisoful\Monero\Browser\Message\Share;
use Belisoful\Monero\Browser\TicketSigner;
use Belisoful\Monero\Crypto\Keccak256;

final class Fixtures
{
	public const SITE = 'https://example.com';

	/** The nonces of slot 7. */
	public const START = 7 << 24;

	/** An address of zeros with a right checksum: nobody's. Needs GMP. */
	public static function address(int $prefix, int $length): string
	{
		$bytes = \chr($prefix) . \str_repeat("\0", $length);
		$bytes .= \substr(Keccak256::hash($bytes), 0, 4);
		$text = '';
		foreach (\str_split($bytes, 8) as $block) {
			$digits = \strtr(
				\gmp_strval(\gmp_import($block), 58),
				'0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuv',
				'123456789ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnopqrstuvwxyz',
			);
			$text .= \str_pad($digits, [0, 2, 3, 5, 6, 7, 9, 10, 11][\strlen($block)], '1', \STR_PAD_LEFT);
		}
		return $text;
	}

	public static function signer(): TicketSigner
	{
		return new TicketSigner(\str_repeat('s', 32));
	}

	/** A job for slot 7. With the usual target, a result of zeros is a share and one of `ff` is not. */
	public static function job(string $id = 'a', string $fill = '01', string $target = 'ffff0000', int $start = self::START, int $count = 1 << 24): Job
	{
		return new Job($id, 'rx/0', \str_repeat($fill, 76), $target, \str_repeat('ab', 32), $start, $start + $count);
	}

	public static function share(int $nonce = 0, string $job = 'a', string $result = '00'): Share
	{
		return new Share($job, self::START + $nonce, \str_repeat($result, 32), \str_repeat($result, 32));
	}
}
