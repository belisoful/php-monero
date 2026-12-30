<?php

/**
 * MinerConfig class file.
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @link https://github.com/belisoful/php-monero
 * @license https://github.com/belisoful/php-monero/blob/main/LICENSE
 */

declare(strict_types=1);

namespace Belisoful\Monero\Browser;

/**
 * What the page is given for the miner. Everyone can read it, so it has no place for a pool's login, and a
 * text that holds a wallet address is refused.
 *
 * @since 0.1.0
 */
final readonly class MinerConfig implements \JsonSerializable
{
	/** Where the notice can stand. */
	public const POSITIONS = ['bottom-right', 'bottom-left', 'top-right', 'top-left'];

	/**
	 * @param string $site The name of the site, as visitors know it.
	 * @param array<string, float|int> $recipients Everyone who receives the money, each with a percentage. Together
	 *   100. The dialog shows them.
	 * @param string $gatewayUrl The address of the gateway: `wss://`, or `ws://` on this machine for development.
	 * @param string $ticketUrl Where the page gets a ticket after the visitor agreed: a path on the same site.
	 * @param ?int $maxThreads The most processor cores a visitor can choose, or null for the miner's own limit.
	 * @param ?int $maxLoad The highest load of each a visitor can choose, 1 to 100, or null.
	 * @param bool $isRecorded Whether the work is recorded in the visitor's account. The dialog says so.
	 * @param ?string $policyUrl The site's privacy policy: `https://` or a path.
	 * @param string $position Where the notice stands, one of {@see POSITIONS}.
	 * @param array<string, string> $texts Translations by name, see `js/src/texts.js`.
	 * @param ?string $lang Their language, or null for the page's.
	 * @throws \InvalidArgumentException When a value is malformed.
	 */
	public function __construct(
		public string $site,
		public array $recipients,
		public string $gatewayUrl,
		public string $ticketUrl,
		public ?int $maxThreads = null,
		public ?int $maxLoad = null,
		public bool $isRecorded = false,
		public ?string $policyUrl = null,
		public string $position = self::POSITIONS[0],
		public array $texts = [],
		public ?string $lang = null,
	) {
		self::check(\trim($site) !== '', 'The site needs a name.');
		$sum = 0;
		foreach ($recipients as $name => $percent) {
			self::check(\trim((string) $name) !== '' && $percent > 0, 'Each recipient needs a name and a percentage above 0.');
			$sum += $percent;
		}
		self::check(\abs($sum - 100) <= 0.001, 'Name everyone who receives the money, with percentages that add up to 100.');
		self::parseGatewayUrl($gatewayUrl);
		self::check(self::isPath($ticketUrl), 'The address for tickets is a path on the same site.');
		self::check($maxThreads === null || $maxThreads >= 1, 'The most processor cores are 1 or more.');
		self::check($maxLoad === null || ($maxLoad >= 1 && $maxLoad <= 100), 'The highest load is 1 to 100.');
		self::check(
			$policyUrl === null || self::isPath($policyUrl) || \preg_match('~\Ahttps://[^\s/]+(?:/\S*)?\z~', $policyUrl) === 1,
			'The address of the privacy policy is a path or begins with https://.',
		);
		self::check(\in_array($position, self::POSITIONS, true), 'The position is one of ' . \implode(', ', self::POSITIONS) . '.');
		foreach ($texts as $text) {
			self::check(\trim($text) !== '', 'A text is empty.');
		}
		foreach ([$site, $gatewayUrl, $ticketUrl, (string) $policyUrl, ...\array_map(\strval(...), \array_keys($recipients)), ...\array_values($texts)] as $text) {
			self::check(\preg_match('/[1-9A-HJ-NP-Za-km-z]{95}/', $text) !== 1, 'The page must not hold a wallet address.');
		}
	}

	/**
	 * Answers the origin of a gateway.
	 * @param string $url Its address.
	 * @throws \InvalidArgumentException When it is not one a browser can use safely.
	 * @return string The origin, such as `wss://gateway.example.com`.
	 */
	public static function parseGatewayUrl(string $url): string
	{
		if (\preg_match('~\A(wss?)://([a-z0-9.-]+|\[[0-9a-f:]+\])(:[1-9][0-9]{0,4})?(?:/[^\s?#]*)?\z~', $url, $parts) !== 1) {
			throw new \InvalidArgumentException('The address of the gateway begins with wss:// and has a host in lower case, no login and no query.');
		}
		self::check(
			$parts[1] === 'wss' || \preg_match('/\A(?:localhost|.+\.localhost|127\.0\.0\.1|\[::1\])\z/', $parts[2]) === 1,
			'Only a gateway on this machine can do without TLS.',
		);
		return $parts[1] . '://' . $parts[2] . ($parts[3] ?? '');
	}

	/**
	 * Answers the options for the page's script.
	 * @return array<string, mixed> The options. What was not set is left out.
	 */
	public function jsonSerialize(): array
	{
		$recipients = [];
		foreach ($this->recipients as $name => $percent) {
			$recipients[] = ['name' => (string) $name, 'percent' => $percent];
		}
		return \array_filter([
			'site' => $this->site,
			'recipients' => $recipients,
			'gatewayUrl' => $this->gatewayUrl,
			'ticketUrl' => $this->ticketUrl,
			'maximum' => \array_filter(['threads' => $this->maxThreads, 'load' => $this->maxLoad]) ?: null,
			'recorded' => $this->isRecorded,
			'policyUrl' => $this->policyUrl,
			'position' => $this->position,
			'texts' => $this->texts ?: null,
			'lang' => $this->lang,
		], fn (mixed $value): bool => $value !== null);
	}

	/**
	 * Writes the options so that they can stand in a page, inside a script element or an attribute in single quotes.
	 * @return string The JSON.
	 */
	public function toJson(): string
	{
		return \json_encode(
			$this,
			\JSON_THROW_ON_ERROR | \JSON_HEX_TAG | \JSON_HEX_AMP | \JSON_HEX_APOS | \JSON_HEX_QUOT | \JSON_UNESCAPED_SLASHES,
		);
	}

	/**
	 * Tells whether a text is a path on the same site.
	 * @param string $url The text.
	 * @return bool Whether it is.
	 */
	private static function isPath(string $url): bool
	{
		return \preg_match('~\A/(?![/\\\\])[^\s\\\\]*\z~', $url) === 1;
	}

	/**
	 * Refuses a value.
	 * @param bool $isRight Whether it is as it must be.
	 * @param string $message What is wrong otherwise.
	 * @throws \InvalidArgumentException When it is not.
	 */
	private static function check(bool $isRight, string $message): void
	{
		if (!$isRight) {
			throw new \InvalidArgumentException($message);
		}
	}
}
