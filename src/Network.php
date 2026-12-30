<?php

/**
 * Network class file.
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @link https://github.com/belisoful/php-monero
 * @license https://github.com/belisoful/php-monero/blob/main/LICENSE
 */

declare(strict_types=1);

namespace Belisoful\Monero;

/**
 * Monero's networks.
 *
 * @since 0.1.0
 */
enum Network: string
{
	case Mainnet = 'mainnet';

	case Stagenet = 'stagenet';

	case Testnet = 'testnet';

	/** A private chain for tests. Its addresses are those of the main network and cannot be told from them. */
	case Regtest = 'regtest';
}
