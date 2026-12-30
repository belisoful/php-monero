<?php

declare(strict_types=1);

namespace Belisoful\Monero\Example;

use Belisoful\Monero\Browser\Message\Job;
use Belisoful\Monero\Browser\Message\Share;
use Belisoful\Monero\Browser\ShareOutcome;
use Belisoful\Monero\Browser\Target;

/** Invented work, to try the page without a pool. The browsers really compute it, and it is worth nothing. */
final class DemoPool implements PoolInterface
{
	/** One hash in 64 is a share. */
	private const TARGET = 'ffffff03';

	/** Seconds until there is new work. */
	private const RENEWAL = 120.0;

	/** @var array<string, array{int, callable(?Job): void}> The number and the listener of each browser. */
	private array $browsers = [];

	private string $blob = '';
	private int $number = 0;
	private int $last = 0;
	private float $renewAt = 0.0;

	public function getStream(): mixed
	{
		return null;
	}

	public function step(float $now): void
	{
		if ($now >= $this->renewAt) {
			$this->renewAt = $now + self::RENEWAL;
			$this->renew();
		}
	}

	public function join(string $browser, callable $onJob): bool
	{
		if ($this->blob === '') {
			$this->renew();
		}
		if ($this->last === 255) {
			// Every number was used on this work. The next work begins anew.
			return false;
		}
		$this->browsers[$browser] = [++$this->last, $onJob];
		$onJob($this->getJob($this->last));
		return true;
	}

	public function submit(string $browser, Share $share, callable $onAnswer): void
	{
		$onAnswer(match (true) {
			$share->job !== "demo$this->number" => ShareOutcome::Stale,
			Target::isMetBy(self::TARGET, $share->result) => ShareOutcome::Accepted,
			default => ShareOutcome::Rejected,
		});
	}

	public function leave(string $browser): void
	{
		unset($this->browsers[$browser]);
	}

	private function renew(): void
	{
		$this->number++;
		$this->blob = \bin2hex(\random_bytes(39) . "\0\0\0\0" . \random_bytes(33));
		$this->last = 0;
		foreach ($this->browsers as $browser => [, $onJob]) {
			$this->browsers[$browser] = [++$this->last, $onJob];
			$onJob($this->getJob($this->last));
		}
	}

	private function getJob(int $number): Job
	{
		return new Job("demo$this->number", 'rx/0', $this->blob, self::TARGET, \hash('sha256', 'demo'), $number << 24, ($number + 1) << 24);
	}
}
