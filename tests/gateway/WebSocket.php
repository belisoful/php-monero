<?php

declare(strict_types=1);

namespace Belisoful\Monero\Test\Gateway;

/** As much of WebSocket (RFC 6455) as the test needs: text messages in one frame. Not for a site. */
final class WebSocket
{
	private string $input = '';

	/** The header `Origin`, or null until the connection has begun. */
	public ?string $origin = null;

	/** @param resource $stream */
	public function __construct(public readonly mixed $stream)
	{
		\stream_set_blocking($stream, false);
	}

	/** @return ?list<string> The messages that came, or null when the connection is over. */
	public function read(): ?array
	{
		$bytes = @\fread($this->stream, 65536);
		if ($bytes === false || $bytes === '' && \feof($this->stream)) {
			return null;
		}
		$this->input .= $bytes;
		if ($this->origin === null) {
			if (!\str_contains($this->input, "\r\n\r\n")) {
				return [];
			}
			[$head, $this->input] = \explode("\r\n\r\n", $this->input, 2);
			if (\preg_match('/^Sec-WebSocket-Key: *(\S+)/mi', $head, $key) !== 1) {
				return null;
			}
			$this->origin = \preg_match('/^Origin: *(\S+)/mi', $head, $origin) === 1 ? $origin[1] : '';
			$accept = \base64_encode(\sha1($key[1] . '258EAFA5-E914-47DA-95CA-C5AB0DC85B11', true));
			$this->write("HTTP/1.1 101 Switching Protocols\r\nUpgrade: websocket\r\nConnection: Upgrade\r\nSec-WebSocket-Accept: $accept\r\n\r\n");
		}
		$messages = [];
		while (\strlen($this->input) >= 6) {
			$length = \ord($this->input[1]) & 0x7F;
			$at = 2;
			if ($length === 126) {
				$length = \ord($this->input[2]) << 8 | \ord($this->input[3]);
				$at = 4;
			}
			// A whole text message, masked as a browser's are. Anything else ends the connection, its end among them.
			if ($length > 4096 || \ord($this->input[0]) !== 0x81 || \ord($this->input[1]) < 0x80) {
				return $messages ?: null;
			}
			if (\strlen($this->input) < $at + 4 + $length) {
				break;
			}
			$data = \substr($this->input, $at + 4, $length);
			$messages[] = $data ^ \str_pad('', $length, \substr($this->input, $at, 4));
			$this->input = \substr($this->input, $at + 4 + $length);
		}
		return $messages;
	}

	public function send(string $text): void
	{
		$length = \strlen($text);
		$this->write("\x81" . ($length < 126 ? \chr($length) : "\x7E" . \pack('n', $length)) . $text);
	}

	public function close(): void
	{
		$this->write("\x88\x02\x03\xE8");
		$this->cut();
	}

	/** Without a word, as a lost connection is. */
	public function cut(): void
	{
		@\fclose($this->stream);
	}

	private function write(string $bytes): void
	{
		@\fwrite($this->stream, $bytes);
	}
}
