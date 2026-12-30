<?php

/**
 * Result class file.
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @link https://github.com/belisoful/php-monero
 * @license https://github.com/belisoful/php-monero/blob/main/LICENSE
 */

declare(strict_types=1);

namespace Belisoful\Monero\Browser\Message;

use Belisoful\Monero\Browser\ShareOutcome;
use Belisoful\Monero\Exception\ProtocolException;

/**
 * Tells the browser what became of a share.
 *
 * @since 0.1.0
 */
final readonly class Result extends Message
{
	public const TYPE = 'result';

	/**
	 * @param string $job The id of the share's job.
	 * @param int $nonce The nonce of the share.
	 * @param ShareOutcome $outcome What became of it.
	 */
	public function __construct(public string $job, public int $nonce, public ShareOutcome $outcome)
	{
	}

	/**
	 * Makes the message of its values.
	 * @param list<mixed> $values The values.
	 * @throws ProtocolException When the outcome is unknown.
	 * @return self The message.
	 */
	protected static function fromValues(array $values): self
	{
		[$job, $nonce, $outcome] = $values;
		return new self($job, $nonce, ShareOutcome::tryFrom($outcome) ?? throw new ProtocolException('An unknown outcome.'));
	}
}
