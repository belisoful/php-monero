<?php

declare(strict_types=1);

namespace Belisoful\Monero\Example;

use Belisoful\Monero\Browser\UpstreamInterface;

/** A source of work that the gateway's loop keeps going. */
interface PoolInterface extends UpstreamInterface
{
	/** @return ?resource The connection to wait for, if there is one. */
	public function getStream(): mixed;

	/** Does what there is to do, without waiting. Called at least once a second. */
	public function step(float $now): void;
}
