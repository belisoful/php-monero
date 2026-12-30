<?php

/**
 * Share class file.
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @link https://github.com/belisoful/php-monero
 * @license https://github.com/belisoful/php-monero/blob/main/LICENSE
 */

declare(strict_types=1);

namespace Belisoful\Monero\Browser\Message;

/**
 * A result the browser found.
 *
 * @since 0.1.0
 */
final readonly class Share extends Message
{
	public const TYPE = 'share';

	/**
	 * @param string $job The id of the job.
	 * @param int $nonce The nonce, see {@see Job}.
	 * @param string $result What was compared with the target, 64 hexadecimal digits. RandomX v2 calls it the
	 *   commitment; before v2 it is the hash itself.
	 * @param string $hash The hash of RandomX, 64 hexadecimal digits. Before v2 the same as the result.
	 * @throws \Belisoful\Monero\Exception\ProtocolException When a value is malformed.
	 */
	public function __construct(public string $job, public int $nonce, public string $result, public string $hash)
	{
		self::check(\preg_match(Job::ID_PATTERN, $job) === 1, 'job');
		self::check($nonce >= 0 && $nonce < 1 << 32, 'nonce');
		self::check(\preg_match('/\A[0-9a-f]{64}\z/', $result) === 1, 'result');
		self::check(\preg_match('/\A[0-9a-f]{64}\z/', $hash) === 1, 'hash');
	}

	/**
	 * Answers the nonce as pools want it: its four bytes in the order of the blob.
	 * @return string 8 hexadecimal digits.
	 */
	public function getNonceHex(): string
	{
		return \bin2hex(\pack('V', $this->nonce));
	}
}
