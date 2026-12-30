<?php

declare(strict_types=1);

namespace Belisoful\Monero\Test\Unit\Browser;

use Belisoful\Monero\Browser\CloseReason;
use Belisoful\Monero\Browser\Event\Admitted;
use Belisoful\Monero\Browser\Event\Closed;
use Belisoful\Monero\Browser\Event\ShareReceived;
use Belisoful\Monero\Browser\Event\ShareRefused;
use Belisoful\Monero\Browser\GatewaySession;
use Belisoful\Monero\Browser\Limits;
use Belisoful\Monero\Browser\MemoryTicketLedger;
use Belisoful\Monero\Browser\Message\Hello;
use Belisoful\Monero\Browser\PauseReason;
use Belisoful\Monero\Browser\ShareOutcome;
use Belisoful\Monero\Test\Unit\Fixtures;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class GatewaySessionTest extends TestCase
{
	private MemoryTicketLedger $ledger;

	protected function setUp(): void
	{
		$this->ledger = new MemoryTicketLedger();
	}

	private function session(string $origin = Fixtures::SITE, Limits $limits = new Limits()): GatewaySession
	{
		return new GatewaySession($origin, Fixtures::signer(), $this->ledger, 1000.0, $limits);
	}

	private function hello(?int $seconds = null, int $now = 1000): string
	{
		return (new Hello(1, Fixtures::signer()->issue(Fixtures::SITE, $now, null, 60, $seconds)))->toJson();
	}

	private function admitted(Limits $limits = new Limits()): GatewaySession
	{
		$session = $this->session(limits: $limits);
		$session->receive($this->hello(), 1000.0);
		$session->sendJob(Fixtures::job());
		$session->takeOutput();
		return $session;
	}

	/** @param list<object> $events */
	private function assertClosed(CloseReason $reason, GatewaySession $session, array $events): Closed
	{
		self::assertTrue($session->isClosed());
		$event = \end($events);
		self::assertInstanceOf(Closed::class, $event);
		self::assertSame($reason, $event->reason);
		$output = $session->takeOutput();
		self::assertSame('{"type":"error","reason":"' . $reason->value . '"}', \end($output));
		return $event;
	}

	public function testAShareFromTicketToAnswer(): void
	{
		$session = $this->session();
		self::assertNull($session->getTicket());
		$events = $session->receive($this->hello(), 1000.0);
		self::assertInstanceOf(Admitted::class, $events[0]);
		self::assertSame($session->getTicket(), $events[0]->ticket);
		$session->sendJob(Fixtures::job());
		self::assertSame([Fixtures::job()->toJson()], $session->takeOutput());
		self::assertSame([], $session->takeOutput());

		$events = $session->receive(Fixtures::share()->toJson(), 1001.0);
		self::assertInstanceOf(ShareReceived::class, $events[0]);
		self::assertEquals(Fixtures::share(), $events[0]->share);
		self::assertSame([], $session->takeOutput());
		self::assertSame([], $session->answer($events[0]->number, ShareOutcome::Accepted));
		self::assertSame(['{"type":"result","job":"a","nonce":117440512,"outcome":"accepted"}'], $session->takeOutput());

		$session->pause(PauseReason::NoPool);
		self::assertSame(['{"type":"pause","reason":"no-pool"}'], $session->takeOutput());
	}

	public function testATicketWorksOnce(): void
	{
		$hello = $this->hello();
		$this->session()->receive($hello, 1000.0);
		$session = $this->session();
		$this->assertClosed(CloseReason::Ticket, $session, $session->receive($hello, 1000.0));
	}

	/** Refused elsewhere, it is not used up: another site cannot spoil it. */
	public function testATicketIsForOneSite(): void
	{
		$hello = $this->hello();
		foreach (['https://example.com.evil.example', 'http://example.com', 'null', ''] as $origin) {
			$session = $this->session($origin);
			$this->assertClosed(CloseReason::Ticket, $session, $session->receive($hello, 1000.0));
		}
		self::assertInstanceOf(Admitted::class, $this->session()->receive($hello, 1000.0)[0]);
	}

	#[DataProvider('provideFirstMessages')]
	public function testRefusesAnotherBeginning(CloseReason $reason, string $message): void
	{
		$session = $this->session();
		$this->assertClosed($reason, $session, $session->receive($message, 1000.0));
	}

	/** @return iterable<string, array{CloseReason, string}> */
	public static function provideFirstMessages(): iterable
	{
		yield 'a share' => [CloseReason::Protocol, Fixtures::share()->toJson()];
		yield 'a message only the gateway sends' => [CloseReason::Protocol, Fixtures::job()->toJson()];
		yield 'something else' => [CloseReason::Protocol, 'GET / HTTP/1.1'];
		yield 'an invented ticket' => [CloseReason::Ticket, (new Hello(1, 'a.' . \str_repeat('b', 43)))->toJson()];
		yield 'an expired ticket' => [CloseReason::Ticket, (new Hello(1, Fixtures::signer()->issue(Fixtures::SITE, 900)))->toJson()];
		yield 'another version' => [CloseReason::Version, (new Hello(2, 'a'))->toJson()];
	}

	public function testASecondTicketEndsTheSession(): void
	{
		$session = $this->admitted();
		$this->assertClosed(CloseReason::Protocol, $session, $session->receive($this->hello(), 1000.0));
	}

	public function testTheTicketMustComeInTime(): void
	{
		$session = $this->session();
		self::assertSame([], $session->tick(1009.9));
		$this->assertClosed(CloseReason::Ticket, $session, $session->tick(1010.0));
		self::assertSame([], $session->tick(1011.0));
		$session = $this->session();
		$this->assertClosed(CloseReason::Ticket, $session, $session->receive($this->hello(), 1010.0));
	}

	public function testAConnectionLastsAsLongAsItMay(): void
	{
		$limits = new Limits(sessionTime: 100.0);
		$session = $this->admitted($limits);
		self::assertSame([], $session->tick(1099.0));
		$this->assertClosed(CloseReason::Time, $session, $session->receive(Fixtures::share()->toJson(), 1100.0));
		$session = $this->session(limits: $limits);
		$session->receive($this->hello(20), 1000.0);
		$this->assertClosed(CloseReason::Time, $session, $session->tick(1020.0));
	}

	public function testARefusedShareIsAnsweredAtOnce(): void
	{
		$session = $this->admitted();
		$events = $session->receive(Fixtures::share(-1)->toJson(), 1000.0);
		self::assertInstanceOf(ShareRefused::class, $events[0]);
		self::assertSame(ShareOutcome::WrongNonce, $events[0]->outcome);
		self::assertStringContainsString('"outcome":"wrong-nonce"', $session->takeOutput()[0]);
	}

	/** So the pool never sees more false shares than may wait at once. */
	public function testOnlySoManySharesWait(): void
	{
		$session = $this->admitted(new Limits(pendingShares: 2));
		$numbers = [];
		foreach ([1, 2, 3] as $nonce) {
			$last = $session->receive(Fixtures::share($nonce)->toJson(), 1000.0)[0];
			if ($last instanceof ShareReceived) {
				$numbers[] = $last->number;
			}
		}
		self::assertCount(2, $numbers);
		self::assertInstanceOf(ShareRefused::class, $last);
		self::assertSame(ShareOutcome::TooMany, $last->outcome);
		$session->answer($numbers[0], ShareOutcome::Accepted);
		self::assertInstanceOf(ShareReceived::class, $session->receive(Fixtures::share(4)->toJson(), 1000.0)[0]);
	}

	public function testRejectedSharesEndTheSession(): void
	{
		$session = $this->admitted(new Limits(falseShares: 1));
		$first = $session->receive(Fixtures::share(1)->toJson(), 1000.0)[0];
		$second = $session->receive(Fixtures::share(2)->toJson(), 1000.0)[0];
		$third = $session->receive(Fixtures::share(3)->toJson(), 1000.0)[0];
		\assert($first instanceof ShareReceived && $second instanceof ShareReceived && $third instanceof ShareReceived);
		self::assertSame([], $session->answer($first->number, ShareOutcome::Rejected));
		$this->assertClosed(CloseReason::Shares, $session, $session->answer($second->number, ShareOutcome::Rejected));
		// Late calls of the gateway do no harm.
		self::assertSame([], $session->answer($third->number, ShareOutcome::Accepted));
		self::assertSame([], $session->receive('anything', 1000.0));
		self::assertSame([], $session->close());
		$session->sendJob(Fixtures::job('b'));
		self::assertSame([], $session->takeOutput());
	}

	/** The share that is one too many does not go to the pool. */
	public function testSharesThatAreCertainlyFalseEndTheSession(): void
	{
		$session = $this->admitted(new Limits(falseShares: 0));
		$events = $session->receive(Fixtures::share(1, result: 'ff')->toJson(), 1000.0);
		self::assertCount(1, $events);
		$this->assertClosed(CloseReason::Shares, $session, $events);
	}

	public function testTooManyMessagesEndTheSession(): void
	{
		$session = $this->admitted(new Limits(messages: 3, shares: 1));
		$session->receive(Fixtures::share(1)->toJson(), 1000.0);
		$session->receive(Fixtures::share(2)->toJson(), 1000.0);
		$this->assertClosed(CloseReason::Flood, $session, $session->receive(Fixtures::share(3)->toJson(), 1000.0));
	}

	public function testTheGatewayCanEndIt(): void
	{
		$session = $this->admitted();
		self::assertSame('by request', $this->assertClosed(CloseReason::Withdrawn, $session, $session->close(CloseReason::Withdrawn, 'by request'))->detail);
	}

	public function testNothingIsSentBeforeTheTicket(): void
	{
		$this->expectException(\LogicException::class);
		$this->session()->sendJob(Fixtures::job());
	}

	public function testAnUnknownAnswerIsAMistakeOfTheGateway(): void
	{
		$this->expectException(\LogicException::class);
		$this->admitted()->answer(1, ShareOutcome::Accepted);
	}

	/** Cut, changed and random input: the session ends or refuses, and never raises anything. */
	public function testHostileInput(): void
	{
		$random = new \Random\Randomizer(new \Random\Engine\Mt19937(2));
		$good = [$this->hello(), Fixtures::share()->toJson(), Fixtures::job()->toJson()];
		$admitted = 0;
		for ($i = 0; $i < 4000; $i++) {
			$text = $good[$i % 3];
			$text = match ($i % 4) {
				0 => \substr($text, 0, $random->getInt(0, \strlen($text) - 1)),
				1 => \substr_replace($text, $random->getBytes(1), $random->getInt(0, \strlen($text) - 1), 1),
				2 => $random->getBytes($random->getInt(1, 200)),
				default => \str_replace([':1', '0'], [':' . \str_repeat('[', 9), '{'], $text),
			};
			if (\in_array($text, $good, true)) {
				// The random byte was the one that stood there.
				continue;
			}
			$session = $i % 2 ? $this->session() : $this->admitted();
			foreach ($session->receive($text, 1000.0) as $event) {
				$admitted += $event instanceof Admitted ? 1 : 0;
			}
			\array_map(fn (string $one) => \json_decode($one, false, 9, \JSON_THROW_ON_ERROR), $session->takeOutput());
		}
		self::assertSame(0, $admitted);
	}

	#[DataProvider('provideLimits')]
	public function testLimitsAreChecked(string $name, float|int $value): void
	{
		$this->expectException(\InvalidArgumentException::class);
		new Limits(...[$name => $value]);
	}

	/** @return iterable<array{string, float|int}> */
	public static function provideLimits(): iterable
	{
		yield from [['messages', 0], ['falseShares', -1], ['falseRatio', \NAN], ['sessionTime', \INF], ['pendingShares', -5]];
	}
}
