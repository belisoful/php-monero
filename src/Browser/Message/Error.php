<?php

/**
 * Error class file.
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @link https://github.com/belisoful/php-monero
 * @license https://github.com/belisoful/php-monero/blob/main/LICENSE
 */

declare(strict_types=1);

namespace Belisoful\Monero\Browser\Message;

use Belisoful\Monero\Browser\CloseReason;
use Belisoful\Monero\Exception\ProtocolException;

/**
 * The gateway's last message before it closes the connection.
 *
 * @since 0.1.0
 */
final readonly class Error extends Message
{
	public const TYPE = 'error';

	/**
	 * @param CloseReason $reason Why it closes.
	 */
	public function __construct(public CloseReason $reason)
	{
	}

	/**
	 * Makes the message of its values.
	 * @param list<mixed> $values The values.
	 * @throws ProtocolException When the reason is unknown.
	 * @return self The message.
	 */
	protected static function fromValues(array $values): self
	{
		return new self(CloseReason::tryFrom($values[0]) ?? throw new ProtocolException('An unknown reason to close.'));
	}
}
