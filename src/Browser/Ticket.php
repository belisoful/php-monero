<?php

/**
 * Ticket class file.
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @link https://github.com/belisoful/php-monero
 * @license https://github.com/belisoful/php-monero/blob/main/LICENSE
 */

declare(strict_types=1);

namespace Belisoful\Monero\Browser;

/**
 * Lets one browser connect to the gateway once, within a short time. The site gives it out after
 * the visitor agreed. The browser can read all of it: it holds nothing that must stay secret.
 *
 * @since 0.1.0
 */
final readonly class Ticket
{
	/**
	 * @param string $id What tells it from every other, 32 hexadecimal digits.
	 * @param string $site The origin of the page, as browsers send it: `https://example.com`.
	 * @param int $expires The Unix time from which it is no longer valid.
	 * @param ?string $account A random reference to the visitor's account that only the server
	 *   can resolve, or null for a visitor who is not logged in. Never a name, a number that can be
	 *   guessed, or an email address.
	 * @param ?int $seconds The longest time the connection may last, or null for the gateway's limit.
	 * @throws \InvalidArgumentException When a value is malformed.
	 */
	public function __construct(
		public string $id,
		public string $site,
		public int $expires,
		public ?string $account = null,
		public ?int $seconds = null,
	) {
		if (\preg_match('/\A[0-9a-f]{32}\z/', $id) !== 1) {
			throw new \InvalidArgumentException('The id of a ticket has 32 hexadecimal digits.');
		}
		if (\strlen($site) > 255 || \preg_match('~\Ahttps?://(?:[a-z0-9_.-]+|\[[0-9a-f:.]+\])(?::[1-9][0-9]{0,4})?\z~', $site) !== 1) {
			throw new \InvalidArgumentException('The site of a ticket is an origin in lower case, such as https://example.com.');
		}
		if ($account !== null && \preg_match('/\A[A-Za-z0-9_-]{16,64}\z/', $account) !== 1) {
			throw new \InvalidArgumentException('An account reference has 16 to 64 letters, digits, - or _.');
		}
		if ($seconds !== null && $seconds < 1) {
			throw new \InvalidArgumentException('A connection lasts a second or more.');
		}
	}
}
