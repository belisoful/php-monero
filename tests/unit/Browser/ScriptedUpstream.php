<?php

declare(strict_types=1);

namespace Belisoful\Monero\Test\Unit\Browser;

use Belisoful\Monero\Browser\Message\Job;
use Belisoful\Monero\Browser\Message\Share;
use Belisoful\Monero\Browser\ShareOutcome;
use Belisoful\Monero\Browser\UpstreamInterface;
use Belisoful\Monero\Test\Unit\Fixtures;

/** A pool in memory. A share is right when its hash is made of `00`, whatever result it states. */
final class ScriptedUpstream implements UpstreamInterface
{
	/** @var array<string, int> */
	public array $slots = [];

	/** @var array<string, callable> */
	private array $listeners = [];

	/** @var list<array{string, Share, callable}> */
	private array $waiting = [];

	/** @var list<int> */
	public array $accepted = [];

	public int $rejected = 0;

	public function __construct(private readonly int $places, private int $number = 1)
	{
	}

	public function join(string $browser, callable $onJob): bool
	{
		if (\count($this->slots) >= $this->places) {
			return false;
		}
		$this->slots[$browser] = \max([0, ...$this->slots]) + 1;
		$this->listeners[$browser] = $onJob;
		$onJob($this->jobFor($browser));
		return true;
	}

	public function submit(string $browser, Share $share, callable $onAnswer): void
	{
		$this->waiting[] = [$browser, $share, $onAnswer];
	}

	public function leave(string $browser): void
	{
		unset($this->slots[$browser], $this->listeners[$browser]);
	}

	public function answerAll(): void
	{
		$waiting = $this->waiting;
		$this->waiting = [];
		foreach ($waiting as [, $share, $onAnswer]) {
			$isRight = \str_starts_with($share->hash, '00');
			$isRight ? $this->accepted[] = $share->nonce : $this->rejected++;
			$onAnswer($isRight ? ShareOutcome::Accepted : ShareOutcome::Rejected);
		}
	}

	public function nextJob(): void
	{
		$this->number++;
		foreach ($this->listeners as $browser => $listener) {
			$listener($this->jobFor($browser));
		}
	}

	public function fail(): void
	{
		foreach ($this->listeners as $listener) {
			$listener(null);
		}
	}

	private function jobFor(string $browser): Job
	{
		return Fixtures::job("job$this->number", \sprintf('%02x', $this->number), start: $this->slots[$browser] << 24);
	}
}
