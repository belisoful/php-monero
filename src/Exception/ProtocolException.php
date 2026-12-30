<?php

/**
 * ProtocolException class file.
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @link https://github.com/belisoful/php-monero
 * @license https://github.com/belisoful/php-monero/blob/main/LICENSE
 */

declare(strict_types=1);

namespace Belisoful\Monero\Exception;

/**
 * A message, job or share is not what it must be.
 *
 * @since 0.1.0
 */
class ProtocolException extends \UnexpectedValueException
{
}
