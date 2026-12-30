<?php

/**
 * The gateway: a process of its own between the browsers and the pool. Start it with `php gateway.php` and keep it running
 * with what the server uses for that, such as systemd.
 */

declare(strict_types=1);

use Belisoful\Monero\Address;
use Belisoful\Monero\Browser\Event\Admitted;
use Belisoful\Monero\Browser\Event\Closed;
use Belisoful\Monero\Browser\MemoryTicketLedger;
use Belisoful\Monero\Browser\TicketSigner;
use Belisoful\Monero\Example\DemoPool;
use Belisoful\Monero\Example\Gateway;
use Belisoful\Monero\Example\StratumPool;

require __DIR__ . '/vendor/autoload.php';
foreach (['WebSocket', 'PoolInterface', 'Gateway', 'DemoPool', 'StratumPool'] as $class) {
	require __DIR__ . "/gateway/$class.php";
}

$log = function (string $text): void {
	echo \date('H:i:s'), ' ', $text, "\n";
};
$settings = require __DIR__ . '/config.php';
if ($settings['pool'] === null) {
	$log('No pool is set. The work is for demonstration and earns nothing.');
	$pool = new DemoPool();
} elseif (!\class_exists(\Belisoful\Stratum\ClientSession::class)) {
	exit("Working for a pool needs the package belisoful/php-stratum.\n");
} else {
	if (\preg_match('/\A[1-9A-Za-z]{95,}\z/', $settings['login']) === 1) {
		// A mistyped address would send the money to nobody.
		Address::parse($settings['login']);
	}
	$pool = new StratumPool($settings['pool'], $settings['login'], $settings['password'], $log);
}
$server = \stream_socket_server("tcp://{$settings['listen']}", $code, $message) ?: exit("Cannot listen on {$settings['listen']}: $message\n");
$gateway = new Gateway($server, new TicketSigner($settings['secret']), new MemoryTicketLedger(), $pool, function ($event) use ($log): void {
	if ($event instanceof Admitted) {
		$log('A browser has joined.');
	} elseif ($event instanceof Closed) {
		$log("A browser has left: {$event->reason->value} $event->detail");
	}
});
$log("Listening on {$settings['listen']}.");
while (true) {
	$gateway->step();
}
