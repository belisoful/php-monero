<?php

declare(strict_types=1);

namespace Belisoful\Monero\Test\Unit\Browser;

use Belisoful\Monero\Browser\CloseReason;
use Belisoful\Monero\Browser\Event\Admitted;
use Belisoful\Monero\Browser\Event\Closed;
use Belisoful\Monero\Browser\Event\Event;
use Belisoful\Monero\Browser\Event\ShareReceived;
use Belisoful\Monero\Browser\GatewaySession;
use Belisoful\Monero\Browser\MemoryTicketLedger;
use Belisoful\Monero\Browser\Message\Hello;
use Belisoful\Monero\Browser\Message\Job;
use Belisoful\Monero\Browser\Message\Message;
use Belisoful\Monero\Browser\Message\Pause;
use Belisoful\Monero\Browser\Message\Share;
use Belisoful\Monero\Browser\PauseReason;
use Belisoful\Monero\Test\Unit\Fixtures;
use PHPUnit\Framework\TestCase;

/** Browsers, sessions and a pool together, wired as a gateway does it. */
final class GatewayChainTest extends TestCase
{
	/** @var array<string, GatewaySession> */
	private array $sessions = [];

	/** @var array<string, CloseReason> */
	private array $closed = [];

	private ScriptedUpstream $pool;

	/** @param list<Event> $events */
	private function act(string $name, array $events): void
	{
		$session = $this->sessions[$name];
		foreach ($events as $event) {
			if ($event instanceof Admitted) {
				$hasPlace = $this->pool->join($name, function (?Job $job) use ($session): void {
					$job === null ? $session->pause(PauseReason::NoPool) : $session->sendJob($job);
				});
				$hasPlace || $session->pause(PauseReason::Full);
			} elseif ($event instanceof ShareReceived) {
				$this->pool->submit($name, $event->share, fn ($outcome) => $this->act($name, $session->answer($event->number, $outcome)));
			} elseif ($event instanceof Closed) {
				$this->closed[$name] = $event->reason;
				$this->pool->leave($name);
			}
		}
	}

	private function receive(string $name, Message $message): void
	{
		$this->act($name, $this->sessions[$name]->receive($message->toJson(), 1000.0));
	}

	private function lastMessage(string $name): Message
	{
		$output = $this->sessions[$name]->takeOutput();
		return Message::fromJson((string) \end($output));
	}

	public function testOneBrowserWithFalseSharesDoesNotHarmTheOthers(): void
	{
		$this->pool = new ScriptedUpstream(3);
		$ledger = new MemoryTicketLedger();
		foreach (['honest', 'false', 'other', 'fourth'] as $name) {
			$this->sessions[$name] = new GatewaySession(Fixtures::SITE, Fixtures::signer(), $ledger, 1000.0);
			$this->receive($name, new Hello(1, Fixtures::signer()->issue(Fixtures::SITE, 1000)));
		}
		self::assertEquals(new Pause(PauseReason::Full), $this->lastMessage('fourth'));

		$jobs = [];
		foreach (['honest', 'false', 'other'] as $name) {
			$job = $this->lastMessage($name);
			\assert($job instanceof Job);
			$jobs[$name] = $job;
		}
		// The false one states a result that meets the target, so only the pool can tell.
		for ($i = 0; $i < 6; $i++) {
			foreach ($jobs as $name => $job) {
				$hash = \str_repeat($name === 'false' ? 'ff' : '00', 32);
				$this->receive($name, new Share($job->id, $job->nonceStart + $i, \str_repeat('00', 32), $hash));
			}
			$this->pool->answerAll();
		}
		self::assertSame(['false' => CloseReason::Shares], $this->closed);
		self::assertSame(4, $this->pool->rejected);
		self::assertCount(12, \array_unique($this->pool->accepted));

		$this->pool->nextJob();
		$job = $this->lastMessage('honest');
		self::assertInstanceOf(Job::class, $job);
		self::assertSame('job2', $job->id);
		$this->pool->fail();
		self::assertEquals(new Pause(PauseReason::NoPool), $this->lastMessage('other'));
		self::assertArrayNotHasKey('false', $this->pool->slots);
	}
}
