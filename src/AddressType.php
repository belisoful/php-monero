<?php

/**
 * AddressType class file.
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @link https://github.com/belisoful/php-monero
 * @license https://github.com/belisoful/php-monero/blob/main/LICENSE
 */

declare(strict_types=1);

namespace Belisoful\Monero;

/**
 * What an address stands for.
 *
 * @since 0.1.0
 */
enum AddressType: string
{
	/** The main address of a wallet. */
	case Standard = 'standard';

	/** A main address with a payment id in it. */
	case Integrated = 'integrated';

	/** One of the further addresses a wallet makes. */
	case Subaddress = 'subaddress';
}
