<?php

/**
 * RateMeter class file.
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @link https://github.com/belisoful/php-monero
 * @license https://github.com/belisoful/php-monero/blob/main/LICENSE
 */

declare(strict_types=1);

namespace Belisoful\Monero\Browser;

/**
 * Limits how often something may happen: a number of times at once, which come back evenly over
 * a window.
 *
 * @internal
 * @since 0.1.0
 */
final class RateMeter
{
	private float $left;

	private ?float $at = null;

	/**
	 * @param int $limit How many times are allowed at once.
	 * @param float $window The seconds after which all are back.
	 */
	public function __construct(private readonly int $limit, private readonly float $window)
	{
		$this->left = $limit;
	}

	/**
	 * Counts one time.
	 * @param float $now The time in seconds.
	 * @return bool Whether it is allowed. One that is not is not counted.
	 */
	public function allow(float $now): bool
	{
		$passed = \max(0.0, $now - ($this->at ?? $now));
		$this->left = \min((float) $this->limit, $this->left + $passed * $this->limit / $this->window);
		$this->at = $now;
		if ($this->left < 1.0) {
			return false;
		}
		$this->left -= 1.0;
		return true;
	}
}
