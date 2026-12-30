<?php

/**
 * ShareReceived class file.
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @link https://github.com/belisoful/php-monero
 * @license https://github.com/belisoful/php-monero/blob/main/LICENSE
 */

declare(strict_types=1);

namespace Belisoful\Monero\Browser\Event;

use Belisoful\Monero\Browser\Message\Share;

/**
 * A share that goes to the pool. Its outcome belongs into {@see \Belisoful\Monero\Browser\GatewaySession::answer()}.
 *
 * @since 0.1.0
 */
final readonly class ShareReceived extends Event
{
	/**
	 * @param int $number The number to answer it by.
	 * @param Share $share The share.
	 */
	public function __construct(public int $number, public Share $share)
	{
	}
}
