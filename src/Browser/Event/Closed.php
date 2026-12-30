<?php

/**
 * Closed class file.
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @link https://github.com/belisoful/php-monero
 * @license https://github.com/belisoful/php-monero/blob/main/LICENSE
 */

declare(strict_types=1);

namespace Belisoful\Monero\Browser\Event;

use Belisoful\Monero\Browser\CloseReason;

/**
 * The session ended. Send what is waiting, close the connection and give the place at the pool back.
 *
 * @since 0.1.0
 */
final readonly class Closed extends Event
{
	/**
	 * @param CloseReason $reason Why, as the browser is told.
	 * @param string $detail More for the log. The browser is not told this.
	 */
	public function __construct(public CloseReason $reason, public string $detail = '')
	{
	}
}
