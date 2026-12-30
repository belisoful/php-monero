<?php

/**
 * ShareOutcome class file.
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @link https://github.com/belisoful/php-monero
 * @license https://github.com/belisoful/php-monero/blob/main/LICENSE
 */

declare(strict_types=1);

namespace Belisoful\Monero\Browser;

/**
 * What became of a share.
 *
 * @since 0.1.0
 */
enum ShareOutcome: string
{
	/** The pool accepted it. */
	case Accepted = 'accepted';

	/** It came too late: its job was replaced. The gateway or the pool says so. */
	case Stale = 'stale';

	/** The pool refused it for another reason. */
	case Rejected = 'rejected';

	/** The pool did not answer, or the connection to it was lost. */
	case Unanswered = 'unanswered';

	/** Refused by the gateway: the browser never had such a job. */
	case UnknownJob = 'unknown-job';

	/** Refused by the gateway: the nonce belongs to another browser. */
	case WrongNonce = 'wrong-nonce';

	/** Refused by the gateway: its result is not below the target. */
	case MissedTarget = 'missed-target';

	/** Refused by the gateway: it was handed in before. */
	case Repeated = 'repeated';

	/** Refused by the gateway: too many shares at a time. */
	case TooMany = 'too-many';
}
