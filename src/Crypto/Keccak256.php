<?php

/**
 * Keccak256 class file.
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @link https://github.com/belisoful/php-monero
 * @license https://github.com/belisoful/php-monero/blob/main/LICENSE
 */

declare(strict_types=1);

namespace Belisoful\Monero\Crypto;

/**
 * Keccak-256 as Monero uses it. PHP's `sha3-256` is the later standard, which pads differently
 * and gives other hashes. Only for public data such as addresses.
 *
 * @internal
 * @since 0.1.0
 */
final class Keccak256
{
	/** The bytes taken in at a time. */
	private const RATE = 136;

	/** How far each lane is turned, by x + 5y. */
	private const TURNS = [0, 1, 62, 28, 27, 36, 44, 6, 55, 20, 3, 10, 43, 25, 39, 41, 45, 15, 21, 8, 18, 2, 61, 56, 14];

	/** The constant of each round, as two halves. */
	private const ROUNDS = [
		[0x00000000, 0x00000001], [0x00000000, 0x00008082], [0x80000000, 0x0000808A], [0x80000000, 0x80008000],
		[0x00000000, 0x0000808B], [0x00000000, 0x80000001], [0x80000000, 0x80008081], [0x80000000, 0x00008009],
		[0x00000000, 0x0000008A], [0x00000000, 0x00000088], [0x00000000, 0x80008009], [0x00000000, 0x8000000A],
		[0x00000000, 0x8000808B], [0x80000000, 0x0000008B], [0x80000000, 0x00008089], [0x80000000, 0x00008003],
		[0x80000000, 0x00008002], [0x80000000, 0x00000080], [0x00000000, 0x0000800A], [0x80000000, 0x8000000A],
		[0x80000000, 0x80008081], [0x80000000, 0x00008080], [0x00000000, 0x80000001], [0x80000000, 0x80008008],
	];

	/**
	 * Hashes bytes.
	 * @param string $data The bytes.
	 * @return string The hash, 32 bytes.
	 */
	public static function hash(string $data): string
	{
		$free = self::RATE - \strlen($data) % self::RATE;
		$data .= $free === 1 ? "\x81" : "\x01" . \str_repeat("\0", $free - 2) . "\x80";
		$state = \array_fill(0, 25, 0);
		foreach (\str_split($data, self::RATE) as $block) {
			foreach (\array_values((array) \unpack('P17', $block)) as $i => $lane) {
				$state[$i] ^= $lane;
			}
			$state = self::permute($state);
		}
		return \pack('P4', $state[0], $state[1], $state[2], $state[3]);
	}

	/**
	 * Mixes the state.
	 * @param array<int, int> $a The 25 lanes.
	 * @return array<int, int> The lanes after 24 rounds.
	 */
	private static function permute(array $a): array
	{
		foreach (self::ROUNDS as [$high, $low]) {
			$c = [];
			for ($x = 0; $x < 5; $x++) {
				$c[$x] = $a[$x] ^ $a[$x + 5] ^ $a[$x + 10] ^ $a[$x + 15] ^ $a[$x + 20];
			}
			$b = [];
			for ($x = 0; $x < 5; $x++) {
				$d = $c[($x + 4) % 5] ^ self::turn($c[($x + 1) % 5], 1);
				for ($y = 0; $y < 5; $y++) {
					$b[$y + 5 * ((2 * $x + 3 * $y) % 5)] = self::turn($a[$x + 5 * $y] ^ $d, self::TURNS[$x + 5 * $y]);
				}
			}
			for ($i = 0; $i < 25; $i++) {
				$y = $i - $i % 5;
				$a[$i] = $b[$i] ^ (~$b[$y + ($i + 1) % 5] & $b[$y + ($i + 2) % 5]);
			}
			$a[0] ^= $high << 32 | $low;
		}
		return $a;
	}

	/**
	 * Turns the bits of a lane to the left.
	 * @param int $lane The lane.
	 * @param int $by How far, 0 to 63.
	 * @return int The lane.
	 */
	private static function turn(int $lane, int $by): int
	{
		return $by === 0 ? $lane : $lane << $by | ($lane >> 64 - $by & (1 << $by) - 1);
	}
}
