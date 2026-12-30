<?php

/**
 * ShareGuard class file.
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @link https://github.com/belisoful/php-monero
 * @license https://github.com/belisoful/php-monero/blob/main/LICENSE
 */

declare(strict_types=1);

namespace Belisoful\Monero\Browser;

use Belisoful\Monero\Browser\Message\Job;
use Belisoful\Monero\Browser\Message\Share;

/**
 * Judges the shares of one browser, so that one with false shares is cut off before the pool drops the
 * connection it has in common with others. PHP cannot compute RandomX, so a share that passes can
 * still be false. Only the pool's answer tells.
 *
 * - Always refused: a share for a job the browser does not have, a nonce that is not its own, and more
 *   shares than allowed.
 * - Counted as false at once, and refused only when asked for: a result that misses the target, and a
 *   share that was handed in before.
 * - Every share the pool rejects is counted. A few for each job are not when they were only late,
 *   which happens to an honest browser whenever a job is replaced.
 *
 * @since 0.1.0
 */
final class ShareGuard
{
	/** The jobs before the last whose ids are remembered, to tell a late share from an invented one. */
	private const MAX_OLD_JOBS = 16;

	/** The late shares of a job that are not counted. */
	private const LATE_SHARES = 3;

	private ?Job $job = null;

	private ?Job $previous = null;

	/** @var array<string, true> The ids of the jobs before the last. */
	private array $old = [];

	/** @var array<string, array<int, true>> The nonces handed in, by blob: a pool can send the same work under another id. */
	private array $nonces = [];

	/** The late shares since the last job. */
	private int $late = 0;

	private int $accepted = 0;

	private int $false = 0;

	private readonly RateMeter $rate;

	/**
	 * @param Limits $limits What the browser is allowed.
	 * @param bool $refusesFalse Whether shares that are certainly false are kept from the pool.
	 */
	public function __construct(private readonly Limits $limits = new Limits(), private readonly bool $refusesFalse = false)
	{
		$this->rate = new RateMeter($limits->shares, $limits->shareWindow);
	}

	/**
	 * Takes the job the browser is sent.
	 * @param Job $job The job.
	 */
	public function useJob(Job $job): void
	{
		if ($this->job !== null && $this->job->id !== $job->id) {
			if ($this->previous !== null) {
				$this->old["j{$this->previous->id}"] = true;
				$this->old = \array_slice($this->old, -self::MAX_OLD_JOBS);
			}
			$this->previous = $this->job;
		}
		$this->job = $job;
		$this->late = 0;
		$this->nonces = \array_intersect_key($this->nonces, [$job->blob => true, $this->previous->blob ?? '' => true]) + [$job->blob => []];
	}

	/**
	 * Judges a share.
	 * @param Share $share The share.
	 * @param float $now The time in seconds.
	 * @return ShareVerdict The verdict.
	 */
	public function check(Share $share, float $now): ShareVerdict
	{
		if (!$this->rate->allow($now)) {
			return new ShareVerdict(ShareOutcome::TooMany, false);
		}
		$job = match ($share->job) {
			$this->job?->id => $this->job,
			$this->previous?->id => $this->previous,
			default => null,
		};
		if ($job === null) {
			return isset($this->old["j$share->job"])
				? new ShareVerdict(ShareOutcome::Stale, false)
				: $this->count(ShareOutcome::UnknownJob);
		}
		if ($share->nonce < $job->nonceStart || $share->nonce >= $job->nonceEnd) {
			return $this->count(ShareOutcome::WrongNonce);
		}
		$isRepeated = isset($this->nonces[$job->blob][$share->nonce]);
		$this->nonces[$job->blob][$share->nonce] = true;
		return match (true) {
			$isRepeated => $this->count($this->refusesFalse ? ShareOutcome::Repeated : null),
			!Target::isMetBy($job->target, $share->result) => $this->count($this->refusesFalse ? ShareOutcome::MissedTarget : null),
			default => new ShareVerdict(null, false),
		};
	}

	/**
	 * Takes the pool's answer to a share that went to it.
	 * @param Share $share The share.
	 * @param ShareVerdict $verdict What {@see check()} said of it.
	 * @param ShareOutcome $outcome The answer.
	 */
	public function answer(Share $share, ShareVerdict $verdict, ShareOutcome $outcome): void
	{
		if ($outcome === ShareOutcome::Accepted) {
			$this->accepted++;
			$this->false -= $verdict->isCounted ? 1 : 0;
		} elseif ($outcome !== ShareOutcome::Unanswered && !$verdict->isCounted) {
			$isLate = $outcome === ShareOutcome::Stale || $share->job !== $this->job?->id;
			if (!$isLate || ++$this->late > self::LATE_SHARES) {
				$this->false++;
			}
		}
	}

	/**
	 * Tells whether the browser sent more false shares than it may.
	 * @return bool Whether it did.
	 */
	public function isExhausted(): bool
	{
		return $this->false > $this->limits->falseShares + $this->accepted * $this->limits->falseRatio;
	}

	/**
	 * Counts a false share.
	 * @param ?ShareOutcome $refusal Why it is refused, or null when it goes to the pool all the same.
	 * @return ShareVerdict The verdict.
	 */
	private function count(?ShareOutcome $refusal): ShareVerdict
	{
		$this->false++;
		return new ShareVerdict($refusal, true);
	}
}
