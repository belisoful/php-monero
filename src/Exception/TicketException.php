<?php

/**
 * TicketException class file.
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @link https://github.com/belisoful/php-monero
 * @license https://github.com/belisoful/php-monero/blob/main/LICENSE
 */

declare(strict_types=1);

namespace Belisoful\Monero\Exception;

/**
 * A ticket is not valid: malformed, changed, expired or signed with another secret.
 *
 * @since 0.1.0
 */
class TicketException extends \UnexpectedValueException
{
}
