<?php

/**
 * TicketSigner class file.
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @link https://github.com/belisoful/php-monero
 * @license https://github.com/belisoful/php-monero/blob/main/LICENSE
 */

declare(strict_types=1);

namespace Belisoful\Monero\Browser;

use Belisoful\Monero\Exception\TicketException;

/**
 * Writes tickets and reads them back. The site and the gateway need the same secret and
 * clocks that agree within a few seconds.
 *
 * @since 0.1.0
 */
final readonly class TicketSigner
{
	/** The fewest bytes of a secret. */
	public const MIN_SECRET_LENGTH = 32;

	/** The most bytes of a written ticket. */
	public const MAX_LENGTH = 1024;

	/** Keeps a signature made here from being valid for anything else, and the other way round. */
	private const PURPOSE = 'belisoful/php-monero ticket 1';

	/** @var list<string> The secrets that are accepted. The first signs. */
	private array $secrets;

	/**
	 * @param string $secret At least 32 random bytes.
	 * @param list<string> $formerSecrets Secrets whose tickets are still accepted, for a change of the secret.
	 * @throws \InvalidArgumentException When a secret is too short.
	 */
	public function __construct(#[\SensitiveParameter] string $secret, #[\SensitiveParameter] array $formerSecrets = [])
	{
		$this->secrets = [$secret, ...$formerSecrets];
		foreach ($this->secrets as $one) {
			if (\strlen($one) < self::MIN_SECRET_LENGTH) {
				throw new \InvalidArgumentException('A secret has at least ' . self::MIN_SECRET_LENGTH . ' bytes.');
			}
		}
	}

	/**
	 * Makes a new ticket. Call this only after the visitor agreed.
	 * @param string $site The origin of the page.
	 * @param int $now The Unix time.
	 * @param ?string $account A random reference to the visitor's account, see {@see Ticket}.
	 * @param int $lifetime The seconds it is valid.
	 * @param ?int $seconds The longest time the connection may last.
	 * @throws \InvalidArgumentException When a value is malformed.
	 * @return string The ticket, in characters that need no escaping.
	 */
	public function issue(string $site, int $now, ?string $account = null, int $lifetime = 60, ?int $seconds = null): string
	{
		if ($lifetime < 1) {
			throw new \InvalidArgumentException('A ticket is valid for a second or more.');
		}
		return $this->write(new Ticket(\bin2hex(\random_bytes(16)), $site, $now + $lifetime, $account, $seconds));
	}

	/**
	 * Writes a ticket.
	 * @param Ticket $ticket The ticket.
	 * @return string The text.
	 */
	public function write(Ticket $ticket): string
	{
		$payload = self::encode(\json_encode(
			[$ticket->id, $ticket->site, $ticket->expires, $ticket->account, $ticket->seconds],
			\JSON_THROW_ON_ERROR | \JSON_UNESCAPED_SLASHES,
		));
		return $payload . '.' . self::encode(self::sign($payload, $this->secrets[0]));
	}

	/**
	 * Reads a ticket. Whether it was used before is for {@see TicketLedgerInterface} to say.
	 * @param string $text The text.
	 * @param int $now The Unix time.
	 * @throws TicketException When it is not valid.
	 * @return Ticket The ticket.
	 */
	public function read(#[\SensitiveParameter] string $text, int $now): Ticket
	{
		if (\strlen($text) > self::MAX_LENGTH || \preg_match('/\A([A-Za-z0-9_-]+)\.([A-Za-z0-9_-]{43})\z/', $text, $parts) !== 1) {
			throw new TicketException('The ticket is malformed.');
		}
		$isSigned = false;
		foreach ($this->secrets as $secret) {
			$isSigned = \hash_equals(self::encode(self::sign($parts[1], $secret)), $parts[2]) || $isSigned;
		}
		if (!$isSigned) {
			throw new TicketException('The signature of the ticket is wrong.');
		}
		$ticket = new Ticket(...\json_decode((string) \base64_decode(\strtr($parts[1], '-_', '+/'), true), true, 2, \JSON_THROW_ON_ERROR));
		if ($ticket->expires <= $now) {
			throw new TicketException('The ticket has expired.');
		}
		return $ticket;
	}

	/**
	 * Signs a payload.
	 * @param string $payload The payload.
	 * @param string $secret The secret.
	 * @return string The signature, 32 bytes.
	 */
	private static function sign(string $payload, #[\SensitiveParameter] string $secret): string
	{
		return \hash_hmac('sha256', self::PURPOSE . "\0" . $payload, $secret, true);
	}

	/**
	 * Writes bytes in the form of Base64 made for URLs.
	 * @param string $bytes The bytes.
	 * @return string The text.
	 */
	private static function encode(string $bytes): string
	{
		return \rtrim(\strtr(\base64_encode($bytes), '+/', '-_'), '=');
	}
}
