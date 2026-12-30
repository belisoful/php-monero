<?php

/**
 * MemoryTicketLedger class file.
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @link https://github.com/belisoful/php-monero
 * @license https://github.com/belisoful/php-monero/blob/main/LICENSE
 */

declare(strict_types=1);

namespace Belisoful\Monero\Browser;

/**
 * Remembers used tickets for as long as the process runs. Enough for a single gateway process. After a
 * restart, a ticket that has not expired yet works once more.
 *
 * @since 0.1.0
 */
final class MemoryTicketLedger implements TicketLedgerInterface
{
	/** The seconds between two clearings. */
	private const INTERVAL = 60;

	/** @var array<string, int> When each used ticket expires, by its id. */
	private array $spent = [];

	private int $clearAt = 0;

	/**
	 * Uses a ticket.
	 * @param Ticket $ticket The ticket.
	 * @param int $now The Unix time.
	 * @return bool Whether it was not used before.
	 */
	public function spend(Ticket $ticket, int $now): bool
	{
		if ($now >= $this->clearAt) {
			$this->spent = \array_filter($this->spent, fn (int $expires): bool => $expires > $now);
			$this->clearAt = $now + self::INTERVAL;
		}
		if (isset($this->spent["t$ticket->id"])) {
			return false;
		}
		$this->spent["t$ticket->id"] = $ticket->expires;
		return true;
	}
}
