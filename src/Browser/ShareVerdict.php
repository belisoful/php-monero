<?php

/**
 * ShareVerdict class file.
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @link https://github.com/belisoful/php-monero
 * @license https://github.com/belisoful/php-monero/blob/main/LICENSE
 */

declare(strict_types=1);

namespace Belisoful\Monero\Browser;

/**
 * What {@see ShareGuard} says of a share.
 *
 * @since 0.1.0
 */
final readonly class ShareVerdict
{
	/**
	 * @param ?ShareOutcome $refusal Why it is refused, or null when it goes to the pool.
	 * @param bool $isCounted Whether it was counted as false already.
	 */
	public function __construct(public ?ShareOutcome $refusal, public bool $isCounted)
	{
	}
}
