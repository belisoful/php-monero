<?php

/**
 * Base58 class file.
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @link https://github.com/belisoful/php-monero
 * @license https://github.com/belisoful/php-monero/blob/main/LICENSE
 */

declare(strict_types=1);

namespace Belisoful\Monero\Crypto;

/**
 * Monero's Base58: blocks of 8 bytes become 11 characters each, and a shorter last block
 * becomes fewer. Bitcoin's form is another one.
 *
 * @internal
 * @since 0.1.0
 */
final class Base58
{
	private const ALPHABET = '123456789ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnopqrstuvwxyz';

	/** The bytes a block holds, by its number of characters. */
	private const SIZES = [2 => 1, 3 => 2, 5 => 3, 6 => 4, 7 => 5, 9 => 6, 10 => 7, 11 => 8];

	/**
	 * Decodes a text.
	 * @param string $text The text.
	 * @return ?string The bytes, or null when it is not in this form.
	 */
	public static function decode(string $text): ?string
	{
		$bytes = '';
		foreach ($text === '' ? [] : \str_split($text, 11) as $block) {
			$size = self::SIZES[\strlen($block)] ?? null;
			if ($size === null) {
				return null;
			}
			$part = \array_fill(0, $size, 0);
			foreach (\str_split($block) as $character) {
				$carry = \strpos(self::ALPHABET, $character);
				if ($carry === false) {
					return null;
				}
				for ($i = $size - 1; $i >= 0; $i--) {
					$carry += 58 * $part[$i];
					$part[$i] = $carry & 0xFF;
					$carry >>= 8;
				}
				if ($carry !== 0) {
					return null;
				}
			}
			$bytes .= \pack('C*', ...$part);
		}
		return $bytes;
	}
}
