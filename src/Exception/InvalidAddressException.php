<?php

/**
 * InvalidAddressException class file.
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @link https://github.com/belisoful/php-monero
 * @license https://github.com/belisoful/php-monero/blob/main/LICENSE
 */

declare(strict_types=1);

namespace Belisoful\Monero\Exception;

/**
 * A text is not a Monero address.
 *
 * @since 0.1.0
 */
class InvalidAddressException extends \UnexpectedValueException
{
}
