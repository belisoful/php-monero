<?php

/**
 * TicketLedgerInterface interface file.
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @link https://github.com/belisoful/php-monero
 * @license https://github.com/belisoful/php-monero/blob/main/LICENSE
 */

declare(strict_types=1);

namespace Belisoful\Monero\Browser;

/**
 * Remembers which tickets were used, so that each works once.
 *
 * @since 0.1.0
 */
interface TicketLedgerInterface
{
	/**
	 * Uses a ticket. Two calls for one ticket at the same moment must not both answer true. A
	 * site can call this as well, to cancel a ticket when the visitor withdraws their agreement.
	 * @param Ticket $ticket The ticket. It can be forgotten once it has expired.
	 * @param int $now The Unix time.
	 * @return bool Whether it was not used before.
	 */
	public function spend(Ticket $ticket, int $now): bool;
}
