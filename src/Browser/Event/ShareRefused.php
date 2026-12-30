<?php

/**
 * ShareRefused class file.
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @link https://github.com/belisoful/php-monero
 * @license https://github.com/belisoful/php-monero/blob/main/LICENSE
 */

declare(strict_types=1);

namespace Belisoful\Monero\Browser\Event;

use Belisoful\Monero\Browser\Message\Share;
use Belisoful\Monero\Browser\ShareOutcome;

/**
 * A share that does not go to the pool. The browser was told.
 *
 * @since 0.1.0
 */
final readonly class ShareRefused extends Event
{
	/**
	 * @param Share $share The share.
	 * @param ShareOutcome $outcome Why.
	 */
	public function __construct(public Share $share, public ShareOutcome $outcome)
	{
	}
}
