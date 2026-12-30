<?php

declare(strict_types=1);

namespace Belisoful\Monero\Test\Gateway;

use Belisoful\Monero\Browser\Message\Job;
use Belisoful\Monero\Browser\Message\Share;
use Belisoful\Monero\Browser\ShareOutcome;
use Belisoful\Monero\Browser\Target;
use Belisoful\Monero\Example\PoolInterface;

/** A pool in memory, with work of its own. It takes the stated result as true; the test computes the hashes again. */
final class ScriptedPool implements PoolInterface
{
	private const SEED = '746573742d6b65792d6f662d7068702d6d6f6e65726f2d746573742d67617465';

	/** One hash in sixteen is a share. */
	private const TARGET = 'ffffff0f';

	/** @var array<string, array{int, callable}> The place and the listener of each browser. */
	private array $browsers = [];

	/** @var list<array{share: array<string, mixed>, blob: string, seed: string, outcome: string}> */
	public array $shares = [];

	private bool $hasWork = true;

	public bool $rejects = false;

	private int $number = 1;

	public function __construct(public int $places = 2)
	{
	}

	public function getStream(): mixed
	{
		return null;
	}

	public function step(float $now): void
	{
	}

	public function join(string $browser, callable $onJob): bool
	{
		$free = \array_diff(\range(1, $this->places), \array_column($this->browsers, 0));
		if ($free === []) {
			return false;
		}
		$this->browsers[$browser] = [\min($free), $onJob];
		$onJob($this->jobFor(\min($free)));
		return true;
	}

	public function submit(string $browser, Share $share, callable $onAnswer): void
	{
		$isRight = !$this->rejects && Target::isMetBy(self::TARGET, $share->result);
		$outcome = $isRight ? ShareOutcome::Accepted : ShareOutcome::Rejected;
		$this->shares[] = [
			'share' => \json_decode($share->toJson(), true),
			'blob' => $this->blob((int) \substr($share->job, 3)),
			'seed' => self::SEED,
			'outcome' => $outcome->value,
		];
		$onAnswer($outcome);
	}

	public function leave(string $browser): void
	{
		unset($this->browsers[$browser]);
	}

	/** Gives everyone new work, or says that there is none. */
	public function announce(bool $hasWork = true): void
	{
		$this->hasWork = $hasWork;
		$this->number += (int) $hasWork;
		foreach ($this->browsers as [$place, $onJob]) {
			$onJob($this->jobFor($place));
		}
	}

	private function blob(int $number): string
	{
		return \str_repeat(\sprintf('%02x', $number), 76);
	}

	private function jobFor(int $place): ?Job
	{
		$start = $place << 24;
		return $this->hasWork
			? new Job("job$this->number", 'rx/0', $this->blob($this->number), self::TARGET, self::SEED, $start, $start + (1 << 24))
			: null;
	}
}
