<?php

/**
 * Job class file.
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @link https://github.com/belisoful/php-monero
 * @license https://github.com/belisoful/php-monero/blob/main/LICENSE
 */

declare(strict_types=1);

namespace Belisoful\Monero\Browser\Message;

use Belisoful\Monero\Browser\Target;

/**
 * Work for one browser, with the nonces it may try. A nonce is the number its four bytes in the blob
 * make with the lowest byte first. So a gateway that fixes the last byte for each browser gives
 * the browser of byte `b` the nonces from `b << 24` up to, and without, `b + 1 << 24`.
 *
 * @since 0.1.0
 */
final readonly class Job extends Message
{
	public const TYPE = 'job';

	/** Where the four nonce bytes begin in Monero's blob. */
	public const NONCE_OFFSET = 39;

	/** The most bytes of a blob. */
	public const MAX_BLOB_LENGTH = 512;

	/** What an id must look like: printable ASCII. */
	public const ID_PATTERN = '/\A[\x21-\x7E]{1,128}\z/';

	/**
	 * @param string $id The id of the job.
	 * @param string $algo The algorithm, such as `rx/0`.
	 * @param string $blob The work, in hexadecimal and lower case.
	 * @param string $target What a share must reach, 8 or 16 hexadecimal digits.
	 * @param string $seed The key of RandomX, 64 hexadecimal digits.
	 * @param int $nonceStart The first nonce.
	 * @param int $nonceEnd The nonce after the last.
	 * @throws \Belisoful\Monero\Exception\ProtocolException When a value is malformed.
	 */
	public function __construct(
		public string $id,
		public string $algo,
		public string $blob,
		public string $target,
		public string $seed,
		public int $nonceStart,
		public int $nonceEnd,
	) {
		self::check(\preg_match(self::ID_PATTERN, $id) === 1, 'id');
		self::check(\preg_match('~\A[a-z0-9/._-]{1,32}\z~', $algo) === 1, 'algo');
		self::check(
			\preg_match('/\A(?:[0-9a-f]{2})+\z/', $blob) === 1
			&& \strlen($blob) >= 2 * (self::NONCE_OFFSET + 4)
			&& \strlen($blob) <= 2 * self::MAX_BLOB_LENGTH,
			'blob',
		);
		self::check(Target::isWellFormed($target), 'target');
		self::check(\preg_match('/\A[0-9a-f]{64}\z/', $seed) === 1, 'seed');
		self::check($nonceStart >= 0 && $nonceStart < $nonceEnd && $nonceEnd <= 1 << 32, 'nonceEnd');
	}
}
