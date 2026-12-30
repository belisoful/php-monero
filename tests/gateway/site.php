<?php

/**
 * A small site for the browser tests, for PHP's own server: the page with the miner, the ticket and the script files.
 *
 *     MONERO_TEST_SECRET=... MONERO_TEST_GATEWAY=ws://127.0.0.1:8080/ php -S 127.0.0.1:8000 site.php
 */

declare(strict_types=1);

use Belisoful\Monero\Browser\HeaderPolicy;
use Belisoful\Monero\Browser\MinerConfig;
use Belisoful\Monero\Browser\TicketSigner;

require __DIR__ . '/../../vendor/autoload.php';

$path = (string) \parse_url((string) $_SERVER['REQUEST_URI'], \PHP_URL_PATH);
$config = new MinerConfig(
	site: 'Example Site',
	recipients: ['Example Site' => 20, 'its miners' => 80],
	gatewayUrl: (string) \getenv('MONERO_TEST_GATEWAY'),
	ticketUrl: '/ticket',
	maxThreads: 1,
);
\header('Content-Security-Policy: ' . (new HeaderPolicy($config->gatewayUrl))->addTo("default-src 'none'"));
\header('X-Content-Type-Options: nosniff');

if ($path === '/ticket') {
	$origin = 'http://' . $_SERVER['HTTP_HOST'];
	if ($_SERVER['REQUEST_METHOD'] !== 'POST' || ($_SERVER['HTTP_ORIGIN'] ?? '') !== $origin) {
		\http_response_code(403);
		return;
	}
	\header('Content-Type: text/plain');
	\header('Cache-Control: no-store');
	echo (new TicketSigner((string) \getenv('MONERO_TEST_SECRET')))->issue($origin, \time());
} elseif ($path === '/') {
	\header('Content-Type: text/html; charset=utf-8');
	echo '<!doctype html><html lang="en"><title>Example Site</title><h1>Example Site</h1>',
	'<button id="offer" type="button">Support this site</button>',
	'<script type="application/json" id="miner">', $config->toJson(), '</script>',
	'<script type="module" src="/js/test/browser/gateway-page.js"></script></html>';
} else {
	$file = \realpath(__DIR__ . '/../..' . $path);
	$type = ['js' => 'text/javascript', 'wasm' => 'application/wasm'][\pathinfo($path, \PATHINFO_EXTENSION)] ?? null;
	if ($file === false || $type === null || !\str_starts_with($file, \dirname(__DIR__, 2) . '/js/')) {
		\http_response_code(404);
		return;
	}
	\header("Content-Type: $type");
	\readfile($file);
}
