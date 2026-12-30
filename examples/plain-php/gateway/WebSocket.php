<?php

declare(strict_types=1);

namespace Belisoful\Monero\Example;

/**
 * The server's side of a WebSocket (RFC 6455), as much of it as the gateway needs: short text messages, each in one
 * frame, which is how browsers send them. Anything else ends the connection.
 */
final class WebSocket
{
	private const MAX_MESSAGE = 4096;
	private const MAX_HEAD = 8192;
	private const MAX_OUTPUT = 65536;
	private const PING_EVERY = 30.0;
	/** Seconds without a word, not even an answer to a ping. */
	private const SILENCE = 90.0;
	/** Seconds until the connection must have begun. */
	private const HEAD_TIMEOUT = 10.0;

	/** The header `Origin`, empty when there was none. Null until the connection has begun. */
	public ?string $origin = null;

	private string $input = '';
	private string $output = '';
	private float $heardAt;
	private float $pingedAt;

	/** @param resource $stream */
	public function __construct(public readonly mixed $stream, float $now)
	{
		\stream_set_blocking($stream, false);
		$this->heardAt = $this->pingedAt = $now;
	}

	/** @return ?list<string> The messages that came, or null when the connection is over. */
	public function read(float $now): ?array
	{
		$bytes = @\fread($this->stream, 65536);
		if ($bytes === false || ($bytes === '' && \feof($this->stream))) {
			return null;
		}
		if ($bytes === '') {
			return [];
		}
		$this->heardAt = $now;
		$this->input .= $bytes;
		if ($this->origin === null) {
			$end = \strpos($this->input, "\r\n\r\n");
			if ($end === false) {
				return \strlen($this->input) > self::MAX_HEAD ? null : [];
			}
			if (!$this->begin(\substr($this->input, 0, $end + 2))) {
				return null;
			}
			$this->input = \substr($this->input, $end + 4);
		}
		$messages = [];
		while (\strlen($this->input) >= 2) {
			$first = \ord($this->input[0]);
			$second = \ord($this->input[1]);
			$length = $second & 0x7F;
			$at = 2;
			if ($length === 126) {
				if (\strlen($this->input) < 4) {
					break;
				}
				$length = \ord($this->input[2]) << 8 | \ord($this->input[3]);
				$at = 4;
			}
			// Whole text messages (0x81), pings and their answers, each masked, as a browser's are.
			if (!\in_array($first, [0x81, 0x89, 0x8A], true) || $second < 0x80 || $length > self::MAX_MESSAGE) {
				return $messages ?: null;
			}
			if (\strlen($this->input) < $at + 4 + $length) {
				break;
			}
			$data = \substr($this->input, $at + 4, $length) ^ \str_pad('', $length, \substr($this->input, $at, 4));
			$this->input = \substr($this->input, $at + 4 + $length);
			if ($first === 0x81) {
				$messages[] = $data;
			} elseif ($first === 0x89) {
				$this->put(0x8A, $data);
			}
		}
		return $messages;
	}

	public function send(string $text): void
	{
		$this->put(0x81, $text);
	}

	public function wantsToWrite(): bool
	{
		return $this->output !== '';
	}

	/** Writes what the connection takes, and pings. @return bool Whether the connection still stands. */
	public function flush(float $now): bool
	{
		if ($this->origin === null) {
			return $now - $this->heardAt < self::HEAD_TIMEOUT;
		}
		if ($now - $this->pingedAt >= self::PING_EVERY) {
			$this->pingedAt = $now;
			$this->put(0x89, '');
		}
		if ($this->output !== '') {
			$written = @\fwrite($this->stream, $this->output);
			if ($written === false) {
				return false;
			}
			$this->output = \substr($this->output, $written);
		}
		return \strlen($this->output) <= self::MAX_OUTPUT && $now - $this->heardAt < self::SILENCE;
	}

	/** Says goodbye and closes. What the browser does not take at once is lost. */
	public function close(): void
	{
		if ($this->origin !== null) {
			$this->put(0x88, "\x03\xE8");
			@\fwrite($this->stream, $this->output);
		}
		$this->cut();
	}

	/** Closes without a word. */
	public function cut(): void
	{
		@\fclose($this->stream);
	}

	private function begin(string $head): bool
	{
		\preg_match_all('/^([\w-]+): *(.*?) *\r$/m', $head, $found);
		$headers = \array_combine(\array_map(\strtolower(...), $found[1]), $found[2]);
		$key = $headers['sec-websocket-key'] ?? '';
		if (!\str_starts_with($head, 'GET ') || \strcasecmp($headers['upgrade'] ?? '', 'websocket') !== 0
			|| ($headers['sec-websocket-version'] ?? '') !== '13' || \strlen((string) \base64_decode($key, true)) !== 16) {
			return false;
		}
		$this->origin = $headers['origin'] ?? '';
		$accept = \base64_encode(\sha1($key . '258EAFA5-E914-47DA-95CA-C5AB0DC85B11', true));
		$this->output = "HTTP/1.1 101 Switching Protocols\r\nUpgrade: websocket\r\nConnection: Upgrade\r\nSec-WebSocket-Accept: $accept\r\n\r\n";
		return true;
	}

	private function put(int $type, string $data): void
	{
		$length = \strlen($data);
		$this->output .= \chr($type) . ($length < 126 ? \chr($length) : "\x7E" . \pack('n', $length)) . $data;
	}
}
