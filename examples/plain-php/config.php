<?php

/**
 * The settings of the page and of the gateway. Change them here, or set the variables of the environment.
 */

declare(strict_types=1);

$secret = @\file_get_contents(__DIR__ . '/secret.txt');
if ($secret === false) {
	throw new RuntimeException('Make secret.txt first, see README.md.');
}

return [
	// The site as visitors know it, and who receives the money. The dialog shows both.
	'name' => 'Example Site',
	'recipients' => ['Example Site' => 100],
	// The address of the site without a path, as browsers send it in `Origin`.
	'site' => \getenv('MINER_SITE') ?: 'http://127.0.0.1:8000',
	// The gateway as browsers reach it. On a real site it begins with wss://.
	'gatewayUrl' => \getenv('MINER_GATEWAY_URL') ?: 'ws://127.0.0.1:8080/',
	// Where the gateway listens. Keep it on this machine, behind a web server that does the TLS.
	'listen' => \getenv('MINER_LISTEN') ?: '127.0.0.1:8080',
	// Signs the tickets. The page and the gateway need the same.
	'secret' => \trim($secret),
	// The pool, such as tls://pool.example.com:443 or tcp://127.0.0.1:3333, and the login it asks for, at most pools a
	// wallet address. Neither is ever sent to a browser. Without a pool the gateway gives out demonstration work.
	'pool' => \getenv('MINER_POOL') ?: null,
	'login' => \getenv('MINER_LOGIN') ?: '',
	'password' => \getenv('MINER_PASSWORD') ?: 'x',
];
