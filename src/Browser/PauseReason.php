<?php

/**
 * PauseReason class file.
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @link https://github.com/belisoful/php-monero
 * @license https://github.com/belisoful/php-monero/blob/main/LICENSE
 */

declare(strict_types=1);

namespace Belisoful\Monero\Browser;

/**
 * Why a browser has no work.
 *
 * @since 0.1.0
 */
enum PauseReason: string
{
	/** The connection to the pool is lost. */
	case NoPool = 'no-pool';

	/** Every place at the pool is taken. */
	case Full = 'full';
}
