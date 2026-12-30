# php-monero

Monero in the browser for PHP sites: JavaScript that mines with the visitor's agreement, and the PHP a site needs around it.

**In development, and not released.** In the tests a page mines for a pool that was written for them. No real pool has been tried yet. The plan is in
[PLAN.md](PLAN.md).

**To try it**, follow [examples/plain-php](examples/plain-php/README.md): a page, a ticket and a gateway in plain PHP, from an empty directory, with invented work
or with a pool. A package for PRADO is planned.

## Read this first

- **Nothing mines without the visitor's agreement.** `Miner` loads no engine before it and has no option to start by itself. The
  engines below it are building blocks without a dialog. Do not run them on a visitor's device without asking.
- **It will be blocked.** Ad blockers, browsers and virus scanners block miners, and a site that has one may be listed as harmful. Nothing here tries to get
  around that.
- **Use a separate host name** for the miner's page and the gateway, so that a listing does not take the main site with it.
- **It earns next to nothing.** 1,000 visitor-hours at 300 hashes a second earn about 0.31 USD (difficulty and price of 2026-12-29). The visitor's
  electricity costs more.
- **Ask what the law requires** where you and your visitors are. This is not legal advice.

## The miner

```html
<button id="support" type="button">Support this site</button>
<script type="module">
	import { Miner } from '/miner/src/Miner.js'; // a copy of this package's js directory

	const miner = new Miner({
		site: 'Example Site',
		recipients: [{ name: 'Example Site', percent: 20 }, { name: 'its miners', percent: 80 }],
		gatewayUrl: 'wss://gateway.example.com/',
		ticketUrl: '/miner-ticket', // on the site itself
		maximum: { threads: 4, load: 50 }, // optional: the most a visitor can choose
		policyUrl: '/privacy', // optional
	});
	document.querySelector('#support').addEventListener('click', (event) => miner.requestConsent(event));
</script>
```

- The dialog names who receives the money, the cores, load and memory, and the cost in electricity. Its texts can be translated (`texts`, see
  `js/src/texts.js`), but not emptied, and no fact can be left out.
- Only the visitor's own click agrees. A refusal is remembered for 180 days. After it, `requestConsent()` shows the dialog only when it is given the visitor's click.
- It starts with a quarter of the cores at half load. The visitor can change both within `maximum`, also while it runs.
- A notice with a Stop button stays on screen. If it is removed, mining stops; if it is covered, mining pauses and then stops.
- It pauses in a hidden tab, with data saver on, and on battery (only Chromium tells). It is not offered on phones and tablets.
- Agreement ends with the page. The next page asks again.
- If the browser or a blocker stops it, it says so and does not try again.
- Each engine must compute three known hashes before it mines. One that computes wrong in this browser is passed over.

**The connection.** After agreement the page gets a ticket from `ticketUrl` with a POST request and connects to the gateway. If the first connection fails, it is
not tried again. If a working one is lost, mining pauses and the page tries again with a new ticket, first after about 2 seconds, then more slowly, for about four
minutes. When the gateway ends it on purpose, it stays ended. The `state` event says why in `reason`, and in `cause` for the developer.

Another source of jobs can take the gateway's place: give `connect` instead of the two addresses. `js/src/Miner.js` describes it.

## Engines

| Class | Source | Algorithms | WebAssembly memory a worker |
|---|---|---|--:|
| `BonanzaEngine` | [RandomX-bonanza](https://github.com/aa022/RandomX-bonanza) | `rx/0`, `rx/2` | 308 MiB |
| `RandomXJsEngine` | [randomx.js](https://github.com/l1mey112/randomx.js) | `rx/0` | 256 MiB |

`rx/0` is RandomX as Monero uses it. `rx/2` is RandomX v2, planned for Monero's next hard fork; it is computed correctly here, but by an interpreter
that is several times slower. Both run in light mode, need no special headers, and work under a content security policy with `'wasm-unsafe-eval'`.

```js
// In a module worker: an engine blocks its thread while it computes.
import { BonanzaEngine, EngineRegistry, fromHex, RandomXJsEngine, Target } from './js/src/index.js';

const engines = new EngineRegistry(BonanzaEngine, RandomXJsEngine);
const engine = await engines.open('rx/0'); // the first that computes known hashes right in this browser
engine.setKey(fromHex(job.seed_hash));
const share = engine.search({ blob: fromHex(job.blob), nonceOffset: 39, target: new Target(job.target) }, 0, 100);
// null, or { nonce, result, hash }
```

## PHP

PHP 8.2 or later, 64 bits, no other package. The classes do no input or output: they fit any framework and any WebSocket server.

**On the page.** `MinerConfig` holds the options of `Miner`, and refuses a text with a wallet address in it. `HeaderPolicy` adds what the miner needs to the
site's Content-Security-Policy.

```php
use Belisoful\Monero\Browser\{HeaderPolicy, MinerConfig, TicketSigner};

$config = new MinerConfig(
	site: 'Example Site',
	recipients: ['Example Site' => 20, 'its miners' => 80],
	gatewayUrl: 'wss://gateway.example.com/',
	ticketUrl: '/miner-ticket',
	maxThreads: 4,
);
header('Content-Security-Policy: ' . (new HeaderPolicy($config->gatewayUrl))->addTo("default-src 'self'"));
echo '<script type="application/json" id="miner">', $config->toJson(), '</script>';
```

```js
const miner = new Miner(JSON.parse(document.querySelector('#miner').textContent));
```

**After the visitor agreed**, the page asks for a ticket. It is valid for 60 seconds, for one connection and for this site. Answer only a POST request from your
own page, and limit how many tickets one address gets.

```php
$signer = new TicketSigner($secret); // 32 random bytes or more, the same at the gateway
echo $signer->issue('https://example.com', time());
```

**At the gateway**, a process of its own, each browser has a `GatewaySession`. Give it every text message, act on the events, and send what `takeOutput()` answers.

```php
use Belisoful\Monero\Browser\{Event, GatewaySession, MemoryTicketLedger, PauseReason};

$ledger = new MemoryTicketLedger(); // one for all sessions
$session = new GatewaySession($originHeader, $signer, $ledger, microtime(true));

$act = function (array $events) use (&$act, $session, $upstream): void {
	foreach ($events as $event) {
		$browser = $session->getTicket()?->id ?? '';
		match (true) {
			$event instanceof Event\Admitted => $upstream->join($browser, fn ($job) => $job
				? $session->sendJob($job)
				: $session->pause(PauseReason::NoPool)) || $session->pause(PauseReason::Full),
			$event instanceof Event\ShareReceived => $upstream->submit($browser, $event->share,
				fn ($outcome) => $act($session->answer($event->number, $outcome))),
			$event instanceof Event\Closed => $upstream->leave($browser), // then send the rest and close the connection
			default => null,
		};
	}
};
$act($session->receive($message, microtime(true)));
$act($session->tick(microtime(true))); // every second or so
```

[examples/plain-php/gateway](examples/plain-php/gateway) has the rest: the loop, the WebSocket and a pool. When a browser was told `Full`, call `join()` for it again once a place is free. Send WebSocket pings, so that a connection that is gone is noticed.

`$upstream` is your `UpstreamInterface`, the side towards the pool. The pool's login and the wallet address exist only there.

A browser with false shares is cut off before the pool drops the connection it shares with others. PHP cannot compute RandomX, so the pool's answers
decide; `Limits` sets how many false shares are allowed.

`Address::parse()` checks a Monero address: network, type and checksum.

## Development

```sh
composer install
composer fulltest        # syntax, style, PHPStan and the unit tests, which need GMP
```

The browser tests start `php`, for the example and for the small site and pool in `tests/`. The one for a pool also needs `php-stratum` beside this directory,
or its path in `PHP_STRATUM`, and is skipped without.

```sh
cd js
npm ci
npm test                 # reference hashes and the connection, in Node
npx playwright install chromium firefox webkit
npm run test:browser     # hashes, the consent rules and the whole chain, in three browsers
npm run bench            # speed on this machine, which should be idle
npm run vendor:check     # the engine files are those of vendor/manifest.json
scripts/build-engines.sh # builds the engines from pinned source; needs Emscripten 3.1.69 and bun
```

No test connects to a pool or uses a wallet.

## Licence

BSD-3-Clause, see [LICENSE](LICENSE). The engines keep their own licences, which lie beside them and are summed up in [NOTICE.md](NOTICE.md).
