<?php

/**
 * Pause class file.
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @link https://github.com/belisoful/php-monero
 * @license https://github.com/belisoful/php-monero/blob/main/LICENSE
 */

declare(strict_types=1);

namespace Belisoful\Monero\Browser\Message;

use Belisoful\Monero\Browser\PauseReason;
use Belisoful\Monero\Exception\ProtocolException;

/**
 * Tells the browser to stop working until the next job.
 *
 * @since 0.1.0
 */
final readonly class Pause extends Message
{
	public const TYPE = 'pause';

	/**
	 * @param PauseReason $reason Why.
	 */
	public function __construct(public PauseReason $reason)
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
		return new self(PauseReason::tryFrom($values[0]) ?? throw new ProtocolException('An unknown reason to pause.'));
	}
}
