<?php

/**
 * GatewaySession class file.
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @link https://github.com/belisoful/php-monero
 * @license https://github.com/belisoful/php-monero/blob/main/LICENSE
 */

declare(strict_types=1);

namespace Belisoful\Monero\Browser;

use Belisoful\Monero\Browser\Event\Admitted;
use Belisoful\Monero\Browser\Event\Closed;
use Belisoful\Monero\Browser\Event\Event;
use Belisoful\Monero\Browser\Event\ShareReceived;
use Belisoful\Monero\Browser\Event\ShareRefused;
use Belisoful\Monero\Browser\Message\Error;
use Belisoful\Monero\Browser\Message\Hello;
use Belisoful\Monero\Browser\Message\Job;
use Belisoful\Monero\Browser\Message\Message;
use Belisoful\Monero\Browser\Message\Pause;
use Belisoful\Monero\Browser\Message\Result;
use Belisoful\Monero\Browser\Message\Share;
use Belisoful\Monero\Exception\ProtocolException;
use Belisoful\Monero\Exception\TicketException;

/**
 * One browser at the gateway. It does no input or output: the gateway gives it each text message it
 * receives, acts on the events that come back, and sends what {@see takeOutput()} answers. Times are Unix
 * time in seconds.
 *
 * Nothing but a ticket is accepted first, and a ticket is only valid on the site it was made for. The browser
 * and the messages come from one package, so the first malformed message ends the session.
 *
 * @since 0.1.0
 */
final class GatewaySession
{
	private readonly RateMeter $messages;

	private readonly ShareGuard $guard;

	private ?Ticket $ticket = null;

	private bool $isClosed = false;

	/** @var list<string> */
	private array $output = [];

	/** @var array<int, array{Share, ShareVerdict}> The shares that wait for an answer, by number. */
	private array $pending = [];

	private int $lastNumber = 0;

	/** The time at which the session ends: until the ticket comes, that is when it must have come. */
	private float $endsAt;

	/**
	 * @param string $origin The header `Origin` of the connection, or an empty text when it had none.
	 * @param TicketSigner $signer Reads the tickets.
	 * @param TicketLedgerInterface $ledger Knows the used ones.
	 * @param float $now The time.
	 * @param Limits $limits What the browser is allowed.
	 * @param ?ShareGuard $guard Judges the shares. Each session needs its own; null for the usual one.
	 */
	public function __construct(
		private readonly string $origin,
		private readonly TicketSigner $signer,
		private readonly TicketLedgerInterface $ledger,
		float $now,
		private readonly Limits $limits = new Limits(),
		?ShareGuard $guard = null,
	) {
		$this->guard = $guard ?? new ShareGuard($limits);
		$this->messages = new RateMeter($limits->messages, $limits->messageWindow);
		$this->endsAt = $now + $limits->helloTimeout;
	}

	/**
	 * Takes a text message from the browser.
	 * @param string $text The message, whole.
	 * @param float $now The time.
	 * @return list<Event> What happened, in order.
	 */
	public function receive(string $text, float $now): array
	{
		$events = $this->tick($now);
		if ($this->isClosed) {
			return $events;
		}
		if (!$this->messages->allow($now)) {
			return $this->close(CloseReason::Flood);
		}
		try {
			$message = Message::fromJson($text);
		} catch (ProtocolException $e) {
			return $this->close(CloseReason::Protocol, $e->getMessage());
		}
		return match (true) {
			$message instanceof Hello && $this->ticket === null => $this->admit($message, $now),
			$message instanceof Share && $this->ticket !== null => $this->judge($message, $now),
			default => $this->close(CloseReason::Protocol, "The message '" . $message::TYPE . "' came out of turn."),
		};
	}

	/**
	 * Lets time pass: ends a session whose ticket did not come in time, or that has lasted as long as it may.
	 * @param float $now The time.
	 * @return list<Event> What happened.
	 */
	public function tick(float $now): array
	{
		return $this->isClosed || $now < $this->endsAt ? [] : $this->close($this->ticket === null ? CloseReason::Ticket : CloseReason::Time);
	}

	/**
	 * Sends work. It replaces the work before, and ends a pause.
	 * @param Job $job The work, with nonces no other browser has.
	 * @throws \LogicException When the browser was not admitted yet.
	 */
	public function sendJob(Job $job): void
	{
		if ($this->send($job)) {
			$this->guard->useJob($job);
		}
	}

	/**
	 * Tells the browser to stop working until the next job.
	 * @param PauseReason $reason Why.
	 * @throws \LogicException When the browser was not admitted yet.
	 */
	public function pause(PauseReason $reason): void
	{
		$this->send(new Pause($reason));
	}

	/**
	 * Tells the browser what became of a share. Each {@see ShareReceived} is answered once, also when the
	 * pool did not answer. An answer after the end is ignored.
	 * @param int $number The number of the share.
	 * @param ShareOutcome $outcome Accepted, stale, rejected or unanswered.
	 * @throws \LogicException When no such share is waiting.
	 * @return list<Event> What happened: the session ends when the browser sent too many false shares.
	 */
	public function answer(int $number, ShareOutcome $outcome): array
	{
		if ($this->isClosed) {
			return [];
		}
		[$share, $verdict] = $this->pending[$number] ?? throw new \LogicException("No share $number is waiting for an answer.");
		unset($this->pending[$number]);
		$this->guard->answer($share, $verdict, $outcome);
		$this->send(new Result($share->job, $share->nonce, $outcome));
		return $this->cutOff();
	}

	/**
	 * Ends the session.
	 * @param CloseReason $reason Why.
	 * @param string $detail More for the log.
	 * @return list<Event> The end. Nothing when it was over before.
	 */
	public function close(CloseReason $reason = CloseReason::Ended, string $detail = ''): array
	{
		if ($this->isClosed) {
			return [];
		}
		$this->isClosed = true;
		$this->pending = [];
		$this->output[] = (new Error($reason))->toJson();
		return [new Closed($reason, $detail)];
	}

	/**
	 * Takes the messages that wait to be sent. After the end, close the connection behind them.
	 * @return list<string> The messages, each to be sent as one text message, in order.
	 */
	public function takeOutput(): array
	{
		$output = $this->output;
		$this->output = [];
		return $output;
	}

	/**
	 * Answers the ticket the browser was admitted with.
	 * @return ?Ticket The ticket, or null before.
	 */
	public function getTicket(): ?Ticket
	{
		return $this->ticket;
	}

	/**
	 * Tells whether the session is over.
	 * @return bool Whether it is.
	 */
	public function isClosed(): bool
	{
		return $this->isClosed;
	}

	/**
	 * Looks at the ticket.
	 * @param Hello $hello The browser's first message.
	 * @param float $now The time.
	 * @return list<Event> What happened.
	 */
	private function admit(Hello $hello, float $now): array
	{
		if ($hello->version !== Hello::VERSION) {
			return $this->close(CloseReason::Version, "The browser speaks version $hello->version.");
		}
		try {
			$ticket = $this->signer->read($hello->ticket, (int) $now);
		} catch (TicketException $e) {
			return $this->close(CloseReason::Ticket, $e->getMessage());
		}
		if ($ticket->site !== $this->origin) {
			return $this->close(CloseReason::Ticket, 'The connection comes from another site than the ticket.');
		}
		if (!$this->ledger->spend($ticket, (int) $now)) {
			return $this->close(CloseReason::Ticket, 'The ticket was used before.');
		}
		$this->ticket = $ticket;
		$this->endsAt = $now + \min($this->limits->sessionTime, $ticket->seconds ?? \INF);
		return [new Admitted($ticket)];
	}

	/**
	 * Judges a share.
	 * @param Share $share The share.
	 * @param float $now The time.
	 * @return list<Event> What happened.
	 */
	private function judge(Share $share, float $now): array
	{
		$verdict = \count($this->pending) < $this->limits->pendingShares
			? $this->guard->check($share, $now)
			: new ShareVerdict(ShareOutcome::TooMany, false);
		if ($verdict->refusal === null) {
			$this->pending[++$this->lastNumber] = [$share, $verdict];
			$events = [new ShareReceived($this->lastNumber, $share)];
		} else {
			$this->send(new Result($share->job, $share->nonce, $verdict->refusal));
			$events = [new ShareRefused($share, $verdict->refusal)];
		}
		// Ended at once, the share that is one too many does not reach the pool.
		return $this->cutOff() ?: $events;
	}

	/**
	 * Ends the session when the browser sent too many false shares.
	 * @return list<Event> The end, or nothing.
	 */
	private function cutOff(): array
	{
		return $this->guard->isExhausted() ? $this->close(CloseReason::Shares) : [];
	}

	/**
	 * Puts a message with those that wait to be sent.
	 * @param Message $message The message.
	 * @throws \LogicException When the browser was not admitted yet.
	 * @return bool Whether it will be sent. After the end nothing is.
	 */
	private function send(Message $message): bool
	{
		if ($this->isClosed) {
			return false;
		}
		if ($this->ticket === null) {
			throw new \LogicException('The browser was not admitted yet.');
		}
		$this->output[] = $message->toJson();
		return true;
	}
}
