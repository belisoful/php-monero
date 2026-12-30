<?php

declare(strict_types=1);

namespace Belisoful\Monero\Example;

use Belisoful\Monero\Browser\CloseReason;
use Belisoful\Monero\Browser\Event\Admitted;
use Belisoful\Monero\Browser\Event\Closed;
use Belisoful\Monero\Browser\Event\Event;
use Belisoful\Monero\Browser\Event\ShareReceived;
use Belisoful\Monero\Browser\GatewaySession;
use Belisoful\Monero\Browser\Limits;
use Belisoful\Monero\Browser\Message\Job;
use Belisoful\Monero\Browser\PauseReason;
use Belisoful\Monero\Browser\ShareOutcome;
use Belisoful\Monero\Browser\TicketLedgerInterface;
use Belisoful\Monero\Browser\TicketSigner;

/** Joins browsers, their sessions and the pool, in one process and one loop. */
class Gateway
{
	/** Seconds after which those without a place are asked for one again. */
	private const RETRY = 5.0;

	/** @var array<int, WebSocket> */
	protected array $sockets = [];

	/** @var array<int, GatewaySession> Those whose connection has begun. */
	protected array $sessions = [];

	/** @var array<int, true> Those the pool had no place for. */
	private array $waiting = [];

	private float $retryAt = 0.0;

	/**
	 * @param resource $server A listening socket.
	 * @param \Closure(Event): void $listener Told of everything that happens.
	 * @param int $most The most connections. PHP can wait for fewer than 1,024.
	 * @param TicketSigner $signer
	 * @param TicketLedgerInterface $ledger
	 * @param PoolInterface $pool
	 * @param Limits $limits
	 */
	public function __construct(
		private readonly mixed $server,
		private readonly TicketSigner $signer,
		private readonly TicketLedgerInterface $ledger,
		private readonly PoolInterface $pool,
		private readonly \Closure $listener,
		private readonly Limits $limits = new Limits(),
		private readonly int $most = 500,
	) {
		\stream_set_blocking($server, false);
	}

	/**
	 * Waits until something happens, at most a second, and does what there is to do.
	 * @param list<resource> $others Further streams to wait for.
	 */
	public function step(array $others = []): void
	{
		$read = [$this->server, ...$others, ...\array_map(fn (WebSocket $socket): mixed => $socket->stream, \array_values($this->sockets))];
		if ($this->pool->getStream() !== null) {
			$read[] = $this->pool->getStream();
		}
		$write = [];
		foreach ($this->sockets as $socket) {
			if ($socket->wantsToWrite()) {
				$write[] = $socket->stream;
			}
		}
		$except = null;
		if (@\stream_select($read, $write, $except, 1) === false) {
			// Interrupted by a signal.
			return;
		}
		$now = \microtime(true);
		if (\in_array($this->server, $read, true) && ($stream = @\stream_socket_accept($this->server, 0))) {
			if (\count($this->sockets) < $this->most) {
				$this->sockets[(int) $stream] = new WebSocket($stream, $now);
			} else {
				\fclose($stream);
			}
		}
		foreach ($this->sockets as $id => $socket) {
			if (\in_array($socket->stream, $read, true)) {
				$this->read($id, $socket, $now);
			}
			if (isset($this->sessions[$id])) {
				$this->act($id, $this->sessions[$id]->tick($now));
			}
		}
		// After the browsers, so that their shares go out at once.
		$this->pool->step($now);
		if ($now >= $this->retryAt) {
			$this->retryAt = $now + self::RETRY;
			\array_map($this->join(...), \array_keys($this->waiting));
		}
		$this->write($now);
	}

	private function read(int $id, WebSocket $socket, float $now): void
	{
		$messages = $socket->read($now);
		if ($messages === null) {
			$this->lose($id);
			return;
		}
		if ($socket->origin !== null) {
			$this->sessions[$id] ??= new GatewaySession($socket->origin, $this->signer, $this->ledger, $now, $this->limits);
		}
		foreach ($messages as $message) {
			$this->act($id, $this->sessions[$id]->receive($message, $now));
		}
	}

	private function write(float $now): void
	{
		foreach ($this->sockets as $id => $socket) {
			$session = $this->sessions[$id] ?? null;
			\array_map($socket->send(...), $session?->takeOutput() ?? []);
			if ($session?->isClosed()) {
				$socket->close();
				unset($this->sockets[$id], $this->sessions[$id]);
			} elseif (!$socket->flush($now)) {
				$this->lose($id);
			}
		}
	}

	/** The connection of a browser is gone. */
	protected function lose(int $id): void
	{
		if (isset($this->sessions[$id])) {
			$this->act($id, $this->sessions[$id]->close(CloseReason::Ended));
		}
		$this->sockets[$id]->cut();
		unset($this->sockets[$id], $this->sessions[$id]);
	}

	/** @param list<Event> $events */
	protected function act(int $id, array $events): void
	{
		$session = $this->sessions[$id];
		$browser = (string) $session->getTicket()?->id;
		foreach ($events as $event) {
			($this->listener)($event);
			if ($event instanceof Admitted) {
				$this->join($id);
			} elseif ($event instanceof ShareReceived) {
				$this->pool->submit($browser, $event->share, function (ShareOutcome $outcome) use ($id, $session, $event): void {
					// The browser may have left meanwhile, and another have its number.
					if (($this->sessions[$id] ?? null) === $session) {
						$this->act($id, $session->answer($event->number, $outcome));
					}
				});
			} elseif ($event instanceof Closed) {
				$this->pool->leave($browser);
				unset($this->waiting[$id]);
				$this->retryAt = 0.0;
			}
		}
	}

	private function join(int $id): void
	{
		$session = $this->sessions[$id];
		$hasPlace = $this->pool->join((string) $session->getTicket()?->id, function (?Job $job) use ($session): void {
			$job === null ? $session->pause(PauseReason::NoPool) : $session->sendJob($job);
		});
		if ($hasPlace) {
			unset($this->waiting[$id]);
		} elseif (!isset($this->waiting[$id])) {
			$this->waiting[$id] = true;
			$session->pause(PauseReason::Full);
		}
	}
}
