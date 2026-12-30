<?php

declare(strict_types=1);

namespace Belisoful\Monero\Example;

use Belisoful\Monero\Browser\Message\Job;
use Belisoful\Monero\Browser\Message\Share;
use Belisoful\Monero\Browser\ShareOutcome;
use Belisoful\Stratum\ClientSession;
use Belisoful\Stratum\Credentials;
use Belisoful\Stratum\Dialect\MoneroDialect;
use Belisoful\Stratum\ErrorCode;
use Belisoful\Stratum\Event\Event;
use Belisoful\Stratum\Event\JobReceived;
use Belisoful\Stratum\Event\LoggedIn;
use Belisoful\Stratum\Event\SessionClosed;
use Belisoful\Stratum\Event\ShareAccepted;
use Belisoful\Stratum\Event\ShareEvent;
use Belisoful\Stratum\Event\ShareRejected;
use Belisoful\Stratum\Exception\StratumException;
use Belisoful\Stratum\Work\Job as PoolJob;
use Belisoful\Stratum\Work\NonceSplitter;
use Belisoful\Stratum\Work\Share as PoolShare;

/**
 * One connection to a Monero pool or proxy, shared by at most 255 browsers. Needs the package belisoful/php-stratum.
 *
 * It speaks RandomX as Monero uses it now (`rx/0`).
 */
final class StratumPool implements PoolInterface
{
	/** Seconds before the first new attempt; each further one waits twice as long, up to the last. */
	private const FIRST_DELAY = 5.0;
	private const LAST_DELAY = 120.0;

	/** The jobs a share is still taken for. */
	private const JOBS = 8;

	/** @var ?resource */
	private mixed $stream = null;
	private ?ClientSession $session = null;
	private readonly NonceSplitter $splitter;
	private ?PoolJob $current = null;
	private string $output = '';
	private float $connectAt = 0.0;
	private float $delay = self::FIRST_DELAY;

	/** @var array<string, PoolJob> The pool's jobs, by the id the browsers know them by. */
	private array $jobs = [];
	private int $lastId = 0;

	/** @var array<string, array{?int, callable(?Job): void}> The slot and the listener of each browser. */
	private array $browsers = [];

	/** @var array<int, callable(ShareOutcome): void> Who waits for an answer, by the number of the submit. */
	private array $waiting = [];

	/** @param \Closure(string): void $log */
	public function __construct(
		private readonly string $address,
		private readonly string $login,
		#[\SensitiveParameter]
		private readonly string $password,
		private readonly \Closure $log,
	) {
		$this->splitter = new NonceSplitter();
	}

	public function getStream(): mixed
	{
		return $this->stream;
	}

	public function step(float $now): void
	{
		if ($this->stream === null) {
			if ($now < $this->connectAt) {
				return;
			}
			$this->connect($now);
		}
		if ($this->stream === null || $this->session === null) {
			return;
		}
		$bytes = @\fread($this->stream, 65536);
		$events = \is_string($bytes) && $bytes !== '' ? $this->session->feed($bytes, $now) : [];
		$events = [...$events, ...$this->session->tick($now)];
		if (($bytes === false || $bytes === '') && \feof($this->stream)) {
			$events = [...$events, ...$this->session->end($now, 'The pool closed the connection.')];
		}
		$this->actOn($events, $this->session);
		$this->flush($now);
	}

	public function join(string $browser, callable $onJob): bool
	{
		$slot = $this->splitter->acquire();
		if ($slot === null) {
			return false;
		}
		$this->browsers[$browser] = [$slot, $onJob];
		$onJob($this->current === null ? null : $this->getJob($slot));
		return true;
	}

	public function submit(string $browser, Share $share, callable $onAnswer): void
	{
		$job = $this->jobs[$share->job] ?? null;
		if ($job === null) {
			$onAnswer(ShareOutcome::Stale);
			return;
		}
		try {
			$number = $this->session?->submit(new PoolShare($job->id, $share->getNonceHex(), $share->result, $job->algorithm), \microtime(true));
		} catch (StratumException|\LogicException) {
			$number = null;
		}
		if ($number === null) {
			$onAnswer(ShareOutcome::Unanswered);
		} else {
			$this->waiting[$number] = $onAnswer;
		}
	}

	public function leave(string $browser): void
	{
		$slot = $this->browsers[$browser][0] ?? null;
		if ($slot !== null) {
			$this->splitter->release($slot);
		}
		unset($this->browsers[$browser]);
	}

	private function connect(float $now): void
	{
		// This waits, and everyone with it, for at most five seconds. A larger gateway connects in the background.
		$stream = @\stream_socket_client($this->address, $code, $message, 5);
		if ($stream === false) {
			$this->retry("The pool cannot be reached: $message", $now);
			return;
		}
		\stream_set_blocking($stream, false);
		$this->stream = $stream;
		$this->session = new ClientSession(new MoneroDialect(), new Credentials($this->login, $this->password, 'php-monero-example', ['rx/0']));
		$this->session->start($now);
	}

	/** @param list<Event> $events */
	private function actOn(array $events, ClientSession $session): void
	{
		foreach ($events as $event) {
			if ($this->session !== $session) {
				// An event before this one ended the connection.
				return;
			}
			$this->act($event);
		}
	}

	private function act(Event $event): void
	{
		if ($event instanceof LoggedIn) {
			($this->log)('The pool has let us in.');
			$this->delay = self::FIRST_DELAY;
		} elseif ($event instanceof JobReceived) {
			$this->useJob($event->job);
		} elseif ($event instanceof ShareEvent) {
			$onAnswer = $this->waiting[$event->number] ?? null;
			unset($this->waiting[$event->number]);
			$outcome = match (true) {
				$event instanceof ShareAccepted => ShareOutcome::Accepted,
				$event instanceof ShareRejected => ErrorCode::fromError($event->error) === ErrorCode::StaleJob ? ShareOutcome::Stale : ShareOutcome::Rejected,
				default => ShareOutcome::Unanswered,
			};
			($this->log)('Share ' . $outcome->value . ($event instanceof ShareRejected ? ": {$event->error->message}" : ''));
			$onAnswer === null || $onAnswer($outcome);
		} elseif ($event instanceof SessionClosed) {
			$this->retry("The pool is gone: {$event->reason->name} $event->message", \microtime(true));
		}
	}

	private function useJob(PoolJob $job): void
	{
		if ($job->seedHash === null || $job->getNonce() !== "\0\0\0\0") {
			$this->retry('This pool shares its nonces in a way browsers cannot follow.', \microtime(true));
			return;
		}
		$repeated = $this->splitter->useJob($job);
		$this->current = $job;
		$this->jobs['j' . ++$this->lastId] = $job;
		$this->jobs = \array_slice($this->jobs, -self::JOBS);
		foreach ($this->browsers as $browser => [$slot, $onJob]) {
			if ($slot !== null && \in_array($slot, $repeated, true)) {
				$this->splitter->release($slot);
				$slot = null;
			}
			$slot ??= $this->splitter->acquire();
			$this->browsers[$browser] = [$slot, $onJob];
			$onJob($slot === null ? null : $this->getJob($slot));
		}
	}

	/** The job as one browser gets it. */
	private function getJob(int $slot): Job
	{
		$job = $this->current ?? throw new \LogicException('There is no work.');
		return new Job(
			'j' . $this->lastId,
			$job->algorithm ?? 'rx/0',
			$job->blob,
			$job->target->hex,
			(string) $job->seedHash,
			$slot << 24,
			($slot + 1) << 24,
		);
	}

	private function flush(float $now): void
	{
		if ($this->stream === null || $this->session === null) {
			return;
		}
		$this->output .= $this->session->takeOutput();
		if ($this->output !== '') {
			$written = @\fwrite($this->stream, $this->output);
			if ($written === false) {
				$this->actOn($this->session->end($now, 'The connection was lost.'), $this->session);
				return;
			}
			$this->output = \substr($this->output, $written);
		}
	}

	/** Lets go of the connection and tries again later. */
	private function retry(string $why, float $now): void
	{
		($this->log)("$why Next attempt in $this->delay seconds.");
		if ($this->stream !== null) {
			\fclose($this->stream);
		}
		$waiting = $this->waiting;
		$this->stream = $this->session = $this->current = null;
		$this->output = '';
		$this->jobs = $this->waiting = [];
		$this->connectAt = $now + $this->delay;
		$this->delay = \min(2 * $this->delay, self::LAST_DELAY);
		foreach ($waiting as $onAnswer) {
			$onAnswer(ShareOutcome::Unanswered);
		}
		foreach ($this->browsers as [, $onJob]) {
			$onJob(null);
		}
	}
}
