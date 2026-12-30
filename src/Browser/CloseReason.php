<?php

/**
 * CloseReason class file.
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @link https://github.com/belisoful/php-monero
 * @license https://github.com/belisoful/php-monero/blob/main/LICENSE
 */

declare(strict_types=1);

namespace Belisoful\Monero\Browser;

/**
 * Why a session ended.
 *
 * @since 0.1.0
 */
enum CloseReason: string
{
	/** The connection was lost, or the gateway ends. */
	case Ended = 'ended';

	/** The visitor withdrew their agreement. */
	case Withdrawn = 'withdrawn';

	/** No usable ticket came in time. */
	case Ticket = 'ticket';

	/** The browser speaks another version, as a page does that was open during an update. */
	case Version = 'version';

	/** A message was malformed or came out of turn. */
	case Protocol = 'protocol';

	/** Too many messages came. */
	case Flood = 'flood';

	/** Too many shares were false. */
	case Shares = 'shares';

	/** The connection has lasted as long as it may. */
	case Time = 'time';
}
