<?php

/**
 * Limits class file.
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @link https://github.com/belisoful/php-monero
 * @license https://github.com/belisoful/php-monero/blob/main/LICENSE
 */

declare(strict_types=1);

namespace Belisoful\Monero\Browser;

/**
 * What the gateway allows one browser. Times are in seconds.
 *
 * @since 0.1.0
 */
final readonly class Limits
{
	/**
	 * @param float $helloTimeout The time until the ticket must have come.
	 * @param float $sessionTime The longest time a connection lasts. A ticket can shorten it.
	 * @param int $messages The messages allowed at once; one more ends the session.
	 * @param float $messageWindow The time after which that many are allowed again.
	 * @param int $shares The shares allowed at once; more are refused, and that is not held against the
	 *   browser. Choose a difficulty at which a browser stays far below this.
	 * @param float $shareWindow The time after which that many are allowed again.
	 * @param int $pendingShares The most shares that wait for the pool's answer. So many false ones reach
	 *   the pool at once, at most, before the first is found out.
	 * @param int $falseShares How many false shares a browser may send, plus...
	 * @param float $falseRatio ...this part of its accepted ones. Keep it well below what the pool allows
	 *   the whole connection.
	 * @throws \InvalidArgumentException When a value is out of range.
	 */
	public function __construct(
		public float $helloTimeout = 10.0,
		public float $sessionTime = 86400.0,
		public int $messages = 120,
		public float $messageWindow = 60.0,
		public int $shares = 60,
		public float $shareWindow = 60.0,
		public int $pendingShares = 8,
		public int $falseShares = 3,
		public float $falseRatio = 0.02,
	) {
		foreach (\get_object_vars($this) as $name => $value) {
			$zeroAllowed = $name === 'falseShares' || $name === 'falseRatio';
			if (!($value > 0 || ($zeroAllowed && $value == 0)) || $value === \INF) {
				throw new \InvalidArgumentException("The limit '$name' must be positive and finite.");
			}
		}
	}
}
