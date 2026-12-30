<?php

/**
 * HeaderPolicy class file.
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @link https://github.com/belisoful/php-monero
 * @license https://github.com/belisoful/php-monero/blob/main/LICENSE
 */

declare(strict_types=1);

namespace Belisoful\Monero\Browser;

/**
 * The headers of the page the miner is on. The scripts must come from the page's own site.
 *
 * A site with a Content-Security-Policy gives it to {@see addTo()}. Do not send a second one beside it: a
 * browser obeys both, so a second one can only forbid more. Leave the policy off the files of the miner itself,
 * or give them the same one, since a worker follows the policy its own file was sent with.
 *
 * @since 0.1.0
 */
final readonly class HeaderPolicy
{
	/** Where a browser looks when a directive is not there, in order. */
	private const FALLBACKS = [
		'script-src' => ['default-src'],
		'worker-src' => ['child-src', 'script-src', 'default-src'],
		'connect-src' => ['default-src'],
	];

	/** The origin of the gateway. */
	private string $gateway;

	/**
	 * @param string $gatewayUrl The address of the gateway, as in {@see MinerConfig}.
	 * @throws \InvalidArgumentException When it is not a usable one.
	 */
	public function __construct(string $gatewayUrl)
	{
		$this->gateway = MinerConfig::parseGatewayUrl($gatewayUrl);
	}

	/**
	 * Answers what the miner needs of a Content-Security-Policy.
	 * @return array<string, list<string>> The sources by directive.
	 */
	public function getSources(): array
	{
		return [
			'script-src' => ["'self'", "'wasm-unsafe-eval'"],
			'worker-src' => ["'self'"],
			'connect-src' => ["'self'", $this->gateway],
		];
	}

	/**
	 * Adds what the miner needs to the site's policy, and nothing else. What the policy does not limit stays so.
	 * @param string $policy The value of the header Content-Security-Policy.
	 * @throws \InvalidArgumentException When it holds more than one policy.
	 * @return string The new value.
	 */
	public function addTo(string $policy): string
	{
		if (\str_contains($policy, ',')) {
			throw new \InvalidArgumentException('Add the miner to each policy on its own.');
		}
		$directives = [];
		foreach (\explode(';', $policy) as $part) {
			$words = \preg_split('/[ \t\n\f\r]+/', $part, -1, \PREG_SPLIT_NO_EMPTY) ?: [];
			if ($words !== []) {
				// Of a directive that is there twice, browsers use the first.
				$directives[\strtolower($words[0])] ??= \array_slice($words, 1);
			}
		}
		$added = [];
		foreach ($this->getSources() as $name => $sources) {
			foreach ([$name, ...self::FALLBACKS[$name]] as $from) {
				if (isset($directives[$from])) {
					$given = \array_filter($directives[$from], fn (string $source): bool => \strtolower($source) !== "'none'");
					$added[$name] = \array_values(\array_unique([...$given, ...$sources]));
					break;
				}
			}
		}
		$directives = $added + $directives;
		return \implode('; ', \array_map(
			fn (string $name, array $sources): string => \implode(' ', [$name, ...$sources]),
			\array_keys($directives),
			$directives,
		));
	}

	/**
	 * Answers the headers of a page that keeps itself apart from every other site. No engine of this version
	 * needs them. They break content from elsewhere, so use them only on a page of its own.
	 * @return array<string, string> The headers.
	 */
	public static function getIsolationHeaders(): array
	{
		return ['Cross-Origin-Opener-Policy' => 'same-origin', 'Cross-Origin-Embedder-Policy' => 'require-corp'];
	}
}
