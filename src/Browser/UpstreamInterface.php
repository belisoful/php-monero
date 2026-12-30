<?php

/**
 * UpstreamInterface interface file.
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
 * The gateway's side towards the pools. An implementation holds the pool's login and the wallet
 * address, which no browser is ever sent, and lets many browsers share few connections.
 *
 * @since 0.1.0
 */
interface UpstreamInterface
{
	/**
	 * Finds a browser a place.
	 * @param string $browser What the gateway calls the browser, such as the id of its ticket.
	 * @param callable(?Job): void $onJob Called with each job, whose nonces no other browser has or had for the
	 *   same work, and with null when there is no work for now. The first call can come before this method returns.
	 * @return bool Whether there was a place.
	 */
	public function join(string $browser, callable $onJob): bool;

	/**
	 * Hands in a share.
	 * @param string $browser The browser.
	 * @param Share $share A share for a job the browser was given.
	 * @param callable(ShareOutcome): void $onAnswer Called exactly once: with accepted, stale or rejected, or with
	 *   unanswered when the pool did not answer in time or the connection was lost.
	 */
	public function submit(string $browser, Share $share, callable $onAnswer): void;

	/**
	 * Takes a browser's place back. It gets no more jobs. Shares that wait are still answered.
	 * @param string $browser The browser. One without a place is ignored.
	 */
	public function leave(string $browser): void;
}
