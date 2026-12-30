<?php

/**
 * Hello class file.
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @link https://github.com/belisoful/php-monero
 * @license https://github.com/belisoful/php-monero/blob/main/LICENSE
 */

declare(strict_types=1);

namespace Belisoful\Monero\Browser\Message;

use Belisoful\Monero\Browser\TicketSigner;

/**
 * The browser's first message.
 *
 * @since 0.1.0
 */
final readonly class Hello extends Message
{
	public const TYPE = 'hello';

	/** The version of these messages. */
	public const VERSION = 1;

	/**
	 * @param int $version The version the browser speaks.
	 * @param string $ticket The ticket.
	 * @throws \Belisoful\Monero\Exception\ProtocolException When a value is malformed.
	 */
	public function __construct(public int $version, #[\SensitiveParameter] public string $ticket)
	{
		self::check($ticket !== '' && \strlen($ticket) <= TicketSigner::MAX_LENGTH, 'ticket');
	}
}
