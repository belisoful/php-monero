<?php

declare(strict_types=1);

namespace Belisoful\Monero\Test\Unit\Browser;

use Belisoful\Monero\Browser\Limits;
use Belisoful\Monero\Browser\Message\Share;
use Belisoful\Monero\Browser\ShareGuard;
use Belisoful\Monero\Browser\ShareOutcome;
use Belisoful\Monero\Test\Unit\Fixtures;
use PHPUnit\Framework\TestCase;

final class ShareGuardTest extends TestCase
{
	private function guard(bool $refusesFalse = false, Limits $limits = new Limits(falseShares: 3, falseRatio: 0.1)): ShareGuard
	{
		$guard = new ShareGuard($limits, $refusesFalse);
		$guard->useJob(Fixtures::job());
		return $guard;
	}

	/** @return array{?ShareOutcome, bool} */
	private function check(ShareGuard $guard, Share $share): array
	{
		$verdict = $guard->check($share, 0.0);
		return [$verdict->refusal, $verdict->isCounted];
	}

	public function testARightSharePasses(): void
	{
		$guard = $this->guard();
		self::assertSame([null, false], $this->check($guard, Fixtures::share()));
		self::assertSame([null, false], $this->check($guard, Fixtures::share((1 << 24) - 1)));
	}

	public function testNoncesOfOthersAndInventedJobsAreAlwaysRefused(): void
	{
		$guard = $this->guard();
		self::assertSame([ShareOutcome::WrongNonce, true], $this->check($guard, Fixtures::share(-1)));
		self::assertSame([ShareOutcome::WrongNonce, true], $this->check($guard, Fixtures::share(1 << 24)));
		self::assertSame([ShareOutcome::UnknownJob, true], $this->check($guard, Fixtures::share(job: 'x')));
		self::assertFalse($guard->isExhausted());
		$this->check($guard, Fixtures::share(job: 'x'));
		self::assertTrue($guard->isExhausted());
		self::assertSame([ShareOutcome::UnknownJob, true], $this->check(new ShareGuard(), Fixtures::share()));
	}

	public function testMissedTargetsAndRepeatsAreCountedAndPassOn(): void
	{
		$guard = $this->guard();
		self::assertSame([null, true], $this->check($guard, Fixtures::share(1, result: 'ff')));
		$this->check($guard, Fixtures::share(2));
		self::assertSame([null, true], $this->check($guard, Fixtures::share(2)));
	}

	public function testMissedTargetsAndRepeatsAreRefusedWhenAsked(): void
	{
		$guard = $this->guard(true);
		self::assertSame([ShareOutcome::MissedTarget, true], $this->check($guard, Fixtures::share(1, result: 'ff')));
		$this->check($guard, Fixtures::share(2));
		self::assertSame([ShareOutcome::Repeated, true], $this->check($guard, Fixtures::share(2)));
	}

	/** A pool that changes the difficulty sends the same work under a new id. */
	public function testARepeatIsNoticedUnderAnotherId(): void
	{
		$guard = $this->guard(true);
		$this->check($guard, Fixtures::share(2));
		$guard->useJob(Fixtures::job('b', target: 'ffffffff'));
		self::assertSame(ShareOutcome::Repeated, $this->check($guard, Fixtures::share(2, 'b'))[0]);
		$guard->useJob(Fixtures::job('c', '02'));
		self::assertNull($this->check($guard, Fixtures::share(2, 'c'))[0]);
	}

	public function testTheJobBeforeIsStillTakenAndAnOlderOneIsLate(): void
	{
		$guard = $this->guard();
		$guard->useJob(Fixtures::job('b', '02', start: 9 << 24));
		self::assertSame([null, false], $this->check($guard, Fixtures::share()));
		$guard->useJob(Fixtures::job('c', '03'));
		self::assertSame([ShareOutcome::Stale, false], $this->check($guard, Fixtures::share()));
		for ($i = 0; $i < 20; $i++) {
			$guard->useJob(Fixtures::job("d$i", '04'));
		}
		self::assertSame([ShareOutcome::UnknownJob, true], $this->check($guard, Fixtures::share()));
	}

	/** What a browser may do wrong grows with what it did right. */
	public function testRejectsAreMeasuredByTheAccepted(): void
	{
		$guard = $this->guard();
		$answer = function (ShareOutcome $outcome) use ($guard): void {
			static $nonce = 0;
			$share = Fixtures::share($nonce++);
			$guard->answer($share, $guard->check($share, $nonce * 10.0), $outcome);
		};
		\array_map($answer, \array_fill(0, 3, ShareOutcome::Rejected));
		self::assertFalse($guard->isExhausted());
		\array_map($answer, \array_fill(0, 10, ShareOutcome::Accepted));
		$answer(ShareOutcome::Rejected);
		self::assertFalse($guard->isExhausted());
		\array_map($answer, \array_fill(0, 50, ShareOutcome::Unanswered));
		self::assertFalse($guard->isExhausted());
		$answer(ShareOutcome::Rejected);
		self::assertTrue($guard->isExhausted());
	}

	/** Counted once: when it was seen, not again when the pool says the same. */
	public function testAFalseShareIsCountedOnce(): void
	{
		$guard = $this->guard(limits: new Limits(falseShares: 1, falseRatio: 0.0));
		$share = Fixtures::share(1, result: 'ff');
		$verdict = $guard->check($share, 0.0);
		$guard->answer($share, $verdict, ShareOutcome::Rejected);
		self::assertFalse($guard->isExhausted());
		// And not at all when the pool accepts it.
		$share = Fixtures::share(2, result: 'ff');
		$guard->answer($share, $guard->check($share, 0.0), ShareOutcome::Accepted);
		self::assertFalse($guard->isExhausted());
	}

	/** Three late shares for each job are nobody's fault. More are, or "late" would be a way around the count. */
	public function testLateSharesAreForgivenUpToALimit(): void
	{
		$guard = $this->guard(limits: new Limits(falseShares: 0));
		$share = Fixtures::share();
		$verdict = $guard->check($share, 0.0);
		foreach (['b', 'c'] as $id) {
			$guard->useJob(Fixtures::job($id));
			$guard->answer($share, $verdict, ShareOutcome::Stale);
			$guard->answer($share, $verdict, ShareOutcome::Rejected);
			$guard->answer(Fixtures::share(job: $id), $verdict, ShareOutcome::Stale);
			self::assertFalse($guard->isExhausted());
		}
		$guard->answer($share, $verdict, ShareOutcome::Rejected);
		self::assertTrue($guard->isExhausted());
	}

	public function testTooManySharesAreRefusedAndNotCounted(): void
	{
		$guard = $this->guard(limits: new Limits(shares: 2, shareWindow: 10.0));
		$at = fn (int $nonce, float $now): ?ShareOutcome => $guard->check(Fixtures::share($nonce), $now)->refusal;
		self::assertSame([null, null, ShareOutcome::TooMany], [$at(1, 0.0), $at(2, 0.0), $at(3, 0.0)]);
		self::assertSame([null, ShareOutcome::TooMany], [$at(4, 5.0), $at(5, 5.0)]);
		self::assertFalse($guard->isExhausted());
	}
}
