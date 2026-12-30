<?php

/**
 * Target class file.
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @link https://github.com/belisoful/php-monero
 * @license https://github.com/belisoful/php-monero/blob/main/LICENSE
 */

declare(strict_types=1);

namespace Belisoful\Monero\Browser;

/**
 * The value a result must be below, as Monero's pools state it: 4 or 8 bytes in hexadecimal,
 * the lowest byte first.
 *
 * @internal
 * @since 0.1.0
 */
final class Target
{
	/**
	 * Tells whether a text is a target. Zero, which nothing can meet, is none.
	 * @param string $hex The text.
	 * @return bool Whether it is.
	 */
	public static function isWellFormed(string $hex): bool
	{
		return \preg_match('/\A(?!0+\z)(?:[0-9a-f]{8}|[0-9a-f]{16})\z/', $hex) === 1;
	}

	/**
	 * Tells whether a result is below a target.
	 * @param string $hex The target.
	 * @param string $result The result, 64 hexadecimal digits.
	 * @return bool Whether it is.
	 */
	public static function isMetBy(string $hex, string $result): bool
	{
		$bytes = \strrev((string) \hex2bin($hex));
		if (\strlen($bytes) === 4) {
			$bytes = self::widen((int) \hexdec(\bin2hex($bytes)));
		}
		// With the highest byte first, the order of the bytes is the order of the numbers.
		return \strcmp(\strrev((string) \hex2bin(\substr($result, 48))), $bytes) < 0;
	}

	/**
	 * Makes 8 bytes of a target of 4, through its difficulty, as pools do.
	 * @param int $short The target, 1 or more.
	 * @return string The bytes, the highest first.
	 */
	private static function widen(int $short): string
	{
		$difficulty = \intdiv(0xFFFFFFFF, $short);
		if ($difficulty === 1) {
			return "\xFF\xFF\xFF\xFF\xFF\xFF\xFF\xFF";
		}
		// PHP's integers have a sign. 2^64 - 1 is twice PHP_INT_MAX and one more.
		$rest = \PHP_INT_MAX % $difficulty;
		return \pack('J', 2 * \intdiv(\PHP_INT_MAX, $difficulty) + ($rest >= $difficulty - 1 - $rest ? 1 : 0));
	}
}
