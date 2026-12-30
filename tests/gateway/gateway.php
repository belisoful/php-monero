<?php

/**
 * A small gateway for the browser tests: one process on this machine, with a pool in memory. It is told what to do on
 * standard input and answers each command with a line of JSON. Not for a site: it has no TLS and trusts whoever starts it.
 *
 *     MONERO_TEST_SECRET=... php gateway.php [port]
 */

declare(strict_types=1);

use Belisoful\Monero\Browser\CloseReason;
use Belisoful\Monero\Browser\Event\Admitted;
use Belisoful\Monero\Browser\Event\Closed;
use Belisoful\Monero\Browser\Event\ShareReceived;
use Belisoful\Monero\Browser\GatewaySession;
use Belisoful\Monero\Browser\MemoryTicketLedger;
use Belisoful\Monero\Browser\PauseReason;
use Belisoful\Monero\Browser\TicketSigner;
use Belisoful\Monero\Test\Gateway\ScriptedPool;
use Belisoful\Monero\Test\Gateway\WebSocket;

require __DIR__ . '/../../vendor/autoload.php';
require __DIR__ . '/WebSocket.php';
require __DIR__ . '/ScriptedPool.php';

$server = \stream_socket_server('tcp://127.0.0.1:' . (int) ($argv[1] ?? 0)) ?: exit(1);
$signer = new TicketSigner((string) \getenv('MONERO_TEST_SECRET'));
$ledger = new MemoryTicketLedger();
$pool = new ScriptedPool();
/** @var array<int, WebSocket> $sockets */
$sockets = [];
/** @var array<int, GatewaySession> $sessions */
$sessions = [];
/** @var array<int, true> $waiting Those there was no place for. */
$waiting = [];
$log = [];

$join = function (int $id) use (&$sessions, &$waiting, $pool): void {
	$session = $sessions[$id];
	$isIn = $pool->join((string) $session->getTicket()?->id, function ($job) use ($session): void {
		$job === null ? $session->pause(PauseReason::NoPool) : $session->sendJob($job);
	});
	if ($isIn) {
		unset($waiting[$id]);
	} elseif (!isset($waiting[$id])) {
		$waiting[$id] = true;
		$session->pause(PauseReason::Full);
	}
};
$act = function (int $id, array $events) use (&$act, &$sessions, &$waiting, &$log, $pool, $join): void {
	$session = $sessions[$id];
	foreach ($events as $event) {
		if ($event instanceof Admitted) {
			$log[] = 'admitted';
			$join($id);
		} elseif ($event instanceof ShareReceived) {
			$pool->submit($event->share->job, $event->share, fn ($outcome) => $act($id, $session->answer($event->number, $outcome)));
		} elseif ($event instanceof Closed) {
			$log[] = \trim("closed {$event->reason->value} $event->detail");
			unset($waiting[$id]);
			$pool->leave((string) $session->getTicket()?->id);
			\array_map($join, \array_keys($waiting));
		}
	}
};

echo \json_encode(['port' => (int) \substr((string) \strrchr((string) \stream_socket_get_name($server, false), ':'), 1)]), "\n";
while (true) {
	$readable = [$server, \STDIN, ...\array_map(fn (WebSocket $socket) => $socket->stream, $sockets)];
	$none = null;
	\stream_select($readable, $none, $none, 1);
	$now = \microtime(true);
	if (\in_array($server, $readable, true) && ($stream = @\stream_socket_accept($server, 0))) {
		$sockets[(int) $stream] = new WebSocket($stream);
	}
	foreach ($sockets as $id => $socket) {
		$messages = \in_array($socket->stream, $readable, true) ? $socket->read() : [];
		if ($socket->origin !== null) {
			$sessions[$id] ??= new GatewaySession($socket->origin, $signer, $ledger, $now);
		}
		if ($messages === null) {
			isset($sessions[$id]) && $act($id, $sessions[$id]->close());
			$socket->cut();
			unset($sockets[$id], $sessions[$id]);
			continue;
		}
		foreach ($messages as $message) {
			$act($id, $sessions[$id]->receive($message, $now));
		}
		isset($sessions[$id]) && $act($id, $sessions[$id]->tick($now));
	}
	if (\in_array(\STDIN, $readable, true)) {
		$line = \fgets(\STDIN);
		if ($line === false) {
			// The test is over.
			exit;
		}
		[$command, $value] = \explode(' ', \trim($line)) + [1 => ''];
		switch ($command) {
			case 'job':
				$pool->hasWork = true;
				$pool->announce();
				break;
			case 'same':
				$pool->hasWork = true;
				$pool->announce(false);
				break;
			case 'nowork':
				$pool->hasWork = false;
				$pool->announce(false);
				break;
			case 'reject':
				$pool->rejects = true;
				break;
			case 'places':
				$pool->places = (int) $value;
				break;
			case 'end':
				foreach ($sessions as $id => $session) {
					$act($id, $session->close(CloseReason::from($value)));
				}
				break;
			case 'say':
				\array_walk($sockets, fn (WebSocket $socket) => $socket->send($value));
				break;
			case 'cut':
				foreach ($sockets as $id => $socket) {
					$act($id, $sessions[$id]->close());
					$socket->cut();
				}
				$sockets = $sessions = [];
				break;
		}
		echo \json_encode(['shares' => $pool->shares, 'log' => $log, 'open' => \count($sockets)]), "\n";
	}
	foreach ($sessions as $id => $session) {
		\array_map($sockets[$id]->send(...), $session->takeOutput());
		if ($session->isClosed()) {
			$sockets[$id]->close();
			unset($sockets[$id], $sessions[$id]);
		}
	}
}
