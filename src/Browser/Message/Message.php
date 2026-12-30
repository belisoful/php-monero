<?php

/**
 * Message class file.
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @link https://github.com/belisoful/php-monero
 * @license https://github.com/belisoful/php-monero/blob/main/LICENSE
 */

declare(strict_types=1);

namespace Belisoful\Monero\Browser\Message;

use Belisoful\Monero\Exception\ProtocolException;

/**
 * A message between the browser and the gateway: one JSON object in one text message. Its fields
 * are exactly those of its class. Another field, a missing one or another type is refused.
 *
 * @since 0.1.0
 */
abstract readonly class Message
{
	/** The most bytes of a message. */
	public const MAX_LENGTH = 4096;

	/** What the field `type` says. */
	public const TYPE = '';

	/** The kinds of message, each with the names of its fields and whether each is a number. */
	private const KINDS = [
		Hello::class => ['version' => 'int', 'ticket' => 'string'],
		Job::class => [
			'id' => 'string', 'algo' => 'string', 'blob' => 'string', 'target' => 'string', 'seed' => 'string',
			'nonceStart' => 'int', 'nonceEnd' => 'int',
		],
		Share::class => ['job' => 'string', 'nonce' => 'int', 'result' => 'string', 'hash' => 'string'],
		Result::class => ['job' => 'string', 'nonce' => 'int', 'outcome' => 'string'],
		Pause::class => ['reason' => 'string'],
		Error::class => ['reason' => 'string'],
	];

	/**
	 * Reads a message.
	 * @param string $json The message as it was received.
	 * @throws ProtocolException When it is not one of the messages.
	 * @return self The message.
	 */
	public static function fromJson(#[\SensitiveParameter] string $json): self
	{
		if (\strlen($json) > self::MAX_LENGTH) {
			throw new ProtocolException('The message is too long.');
		}
		$fields = \json_decode($json, true, 2);
		$type = \is_array($fields) ? $fields['type'] ?? null : null;
		foreach (self::KINDS as $class => $kinds) {
			if ($type === $class::TYPE) {
				unset($fields['type']);
				if (\count($fields) !== \count($kinds)) {
					throw new ProtocolException("The message '$type' has other fields than it must have.");
				}
				$values = [];
				foreach ($kinds as $name => $kind) {
					$value = $fields[$name] ?? null;
					if (\get_debug_type($value) !== $kind) {
						throw new ProtocolException("The message '$type' has no usable '$name'.");
					}
					$values[] = $value;
				}
				return $class::fromValues($values);
			}
		}
		throw new ProtocolException('That is not a message of the miner.');
	}

	/**
	 * Writes the message.
	 * @return string The JSON.
	 */
	public function toJson(): string
	{
		return \json_encode(['type' => static::TYPE] + \get_object_vars($this), \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_SLASHES);
	}

	/**
	 * Makes the message of its values, whose types were checked.
	 * @param list<mixed> $values The values in the order of the constructor.
	 * @throws ProtocolException When a value is malformed.
	 * @return self The message.
	 */
	protected static function fromValues(array $values): self
	{
		// @phpstan-ignore new.static (each class takes the fields listed for it above)
		return new static(...$values);
	}

	/**
	 * Refuses a value that has another form than it must have.
	 * @param bool $isRight Whether it is as it must be.
	 * @param string $name The name of the field.
	 * @throws ProtocolException When it is not.
	 */
	protected static function check(bool $isRight, string $name): void
	{
		if (!$isRight) {
			throw new ProtocolException("The message '" . static::TYPE . "' has a malformed '$name'.");
		}
	}
}
