<?php

/**
 * The gateway of examples/plain-php with a pool in memory, for the browser tests. It is told what to do on standard input
 * and answers each command with a line of JSON.
 *
 *     MONERO_TEST_SECRET=... php gateway.php [port]
 */

declare(strict_types=1);

use Belisoful\Monero\Browser\CloseReason;
use Belisoful\Monero\Browser\Event\Admitted;
use Belisoful\Monero\Browser\Event\Closed;
use Belisoful\Monero\Browser\Event\Event;
use Belisoful\Monero\Browser\MemoryTicketLedger;
use Belisoful\Monero\Browser\TicketSigner;
use Belisoful\Monero\Example\Gateway;
use Belisoful\Monero\Test\Gateway\ScriptedPool;

$example = __DIR__ . '/../../examples/plain-php/gateway';
require __DIR__ . '/../../vendor/autoload.php';
require "$example/WebSocket.php";
require "$example/PoolInterface.php";
require "$example/Gateway.php";
require __DIR__ . '/ScriptedPool.php';

$server = \stream_socket_server('tcp://127.0.0.1:' . (int) ($argv[1] ?? 0)) ?: exit(1);
$pool = new ScriptedPool();
$log = [];
$listener = function (Event $event) use (&$log): void {
	if ($event instanceof Admitted) {
		$log[] = 'admitted';
	} elseif ($event instanceof Closed) {
		$log[] = \trim("closed {$event->reason->value} $event->detail");
	}
};
$signer = new TicketSigner((string) \getenv('MONERO_TEST_SECRET'));
$gateway = new class ($server, $signer, new MemoryTicketLedger(), $pool, $listener) extends Gateway {
	public function end(CloseReason $reason): void
	{
		foreach ($this->sessions as $id => $session) {
			$this->act($id, $session->close($reason));
		}
	}

	public function say(string $text): void
	{
		foreach ($this->sockets as $socket) {
			$socket->send($text);
		}
	}

	public function cut(): void
	{
		\array_map($this->lose(...), \array_keys($this->sockets));
	}

	public function count(): int
	{
		return \count($this->sockets);
	}
};

\stream_set_blocking(\STDIN, false);
echo \json_encode(['port' => (int) \substr((string) \strrchr((string) \stream_socket_get_name($server, false), ':'), 1)]), "\n";
while (!\feof(\STDIN)) {
	$gateway->step([\STDIN]);
	$line = \fgets(\STDIN);
	if ($line === false) {
		continue;
	}
	[$command, $value] = \explode(' ', \trim($line), 2) + [1 => ''];
	match ($command) {
		'job' => $pool->announce(),
		'nowork' => $pool->announce(false),
		'reject' => $pool->rejects = true,
		'places' => $pool->places = (int) $value,
		'end' => $gateway->end(CloseReason::from($value)),
		'say' => $gateway->say($value),
		'cut' => $gateway->cut(),
		'look' => null,
	};
	echo \json_encode(['shares' => $pool->shares, 'log' => $log, 'open' => $gateway->count()]), "\n";
}
