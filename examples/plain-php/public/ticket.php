<?php

/**
 * Gives the page a ticket for the gateway, after the visitor agreed. On a real site, also limit how many tickets one
 * address gets, with what the site uses for that.
 */

declare(strict_types=1);

use Belisoful\Monero\Browser\TicketSigner;

require __DIR__ . '/../vendor/autoload.php';

$settings = require __DIR__ . '/../config.php';
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || ($_SERVER['HTTP_ORIGIN'] ?? '') !== $settings['site']) {
	\http_response_code(403);
	exit;
}
\header('Content-Type: text/plain');
\header('Cache-Control: no-store');
echo (new TicketSigner($settings['secret']))->issue($settings['site'], \time());
