<?php

declare(strict_types=1);

use Belisoful\Monero\Browser\HeaderPolicy;
use Belisoful\Monero\Browser\MinerConfig;

require __DIR__ . '/../vendor/autoload.php';

$settings = require __DIR__ . '/../config.php';
$miner = new MinerConfig(
	site: $settings['name'],
	recipients: $settings['recipients'],
	gatewayUrl: $settings['gatewayUrl'],
	ticketUrl: '/ticket.php',
);
\header('Content-Security-Policy: ' . (new HeaderPolicy($settings['gatewayUrl']))->addTo("default-src 'none'"));
?>
<!doctype html>
<html lang="en">
<meta charset="utf-8">
<meta name="viewport" content="width=device-width">
<title><?= \htmlspecialchars($settings['name']) ?></title>
<h1><?= \htmlspecialchars($settings['name']) ?></h1>
<p>Everything on this site works without mining.</p>
<button id="support" type="button" hidden>Support this site by mining</button>
<script type="application/json" id="miner"><?= $miner->toJson() ?></script>
<script type="module" src="/support.js"></script>
</html>
