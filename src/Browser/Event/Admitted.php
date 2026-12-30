<?php

/**
 * Admitted class file.
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @link https://github.com/belisoful/php-monero
 * @license https://github.com/belisoful/php-monero/blob/main/LICENSE
 */

declare(strict_types=1);

namespace Belisoful\Monero\Browser\Event;

use Belisoful\Monero\Browser\Ticket;

/**
 * The browser showed a valid ticket. The gateway now finds it a place at the pool, and sends it a job
 * or lets it pause.
 *
 * @since 0.1.0
 */
final readonly class Admitted extends Event
{
	/**
	 * @param Ticket $ticket The ticket.
	 */
	public function __construct(public Ticket $ticket)
	{
	}
}
