# php-monero: plan

Monero in the browser for PHP sites: JavaScript that mines with the visitor's agreement and sends its work to a
pool, with the PHP a site needs around it. `belisoful/prado-monero` puts it into PRADO, `prado-stratum` or any other pool
server receives the work. Written 2026-12-29. Phases 1 to 4 are done, and phase 5 but for the release (section 8).

Accepting payments, the subject of the first version of this plan, is kept in [PAYMENTS.md](PAYMENTS.md) as a possible second part.
Whether it stays is open (section 10).

## 1. What it can and cannot do

| | Light mode | Full mode |
|---|---|---|
| Memory | about 256 MB for the cache, per worker; shared only with the headers of full mode | over 2 GB |
| Speed on an Apple M4, all cores, as its author measured | about 290 H/s | 850 to 880 H/s in Chrome |
| Needs | a current browser | cross-origin isolation (COOP and COEP headers) to share memory |

**The yield is tiny.** At the difficulty, reward and price of 2026-12-29 (8.3 × 10^11, 0.602 XMR, about 398 USD), 1,000 visitor-hours
at 300 H/s earn about **0.31 USD**, and at 850 H/s about 0.88 USD, before pool fees. The visitor's electricity costs more. It
makes sense as a voluntary "support this site", a demonstration, or for the owner's own machines. It does not replace advertising.

## 2. How the parts fit

```
browser                               site's server                              pool
page ─ consent ─ workers (RandomX) ──WebSocket──> gateway ──TCP/TLS, Stratum──> prado-stratum proxy ──> pool
      php-monero (JS)                 prado-monero + php-stratum                └─ or any pool directly
```

A browser cannot open a TCP connection, and pools speak Stratum over TCP. So there is always a gateway.

| Part | Package |
|---|---|
| RandomX engine, workers, consent dialog, WebSocket client | `php-monero` (JavaScript) |
| Signed tickets, messages between page and gateway, limits, address check | `php-monero` (PHP) |
| WebSocket gateway process, page control, configuration, statistics | `prado-monero` |
| Monero's Stratum dialect, the connection to the pool, splitting the nonce range | `php-stratum` |
| Monitoring proxy that many gateways and real miners can share | `prado-stratum` |

## 3. The engine: use one, do not write one

| Project | License | State |
|---|---|---|
| `l1mey112/randomx.js` | BSD-3-Clause | JIT to WebAssembly; light mode only; 26 H/s a thread in Node on a Ryzen 3800X; on npm; last push January 2026 |
| `aa022/RandomX-bonanza` | 0BSD, with BSD-3 parts | Light and full mode, the speeds above; about 430 KB; its own consent tests; since May 2026, 17 stars; last push October 2026 |
| Forks of xmrig | GPL-3.0 | Not to be used or copied |

Both permissive engines solve what RandomX's own FAQ calls infeasible: the rounding modes WebAssembly lacks. **Recommended:** an
`Engine` interface in JavaScript with `RandomX-bonanza` first and `randomx.js` as the second implementation. Both are built from pinned source in CI,
compared with the RandomX reference vectors and with each other, and shipped with their notices. The speeds above are their authors'; what phase 1 measured is below.

**RandomX v2 is coming.** Monero has an open change for it (`monero-project/monero#10038`), planned with the next hard fork. An engine
without it earns nothing from that block on. **Neither engine is ready**, from their source and from phase 1:

- `RandomX-bonanza` contains the reference code for v2, but its fast path switches itself off for v2 and falls back to the slow interpreter: correct, but about a seventh of the speed or less. Its worker has no way to choose v2.
- `randomx.js` has no v2 code. It fixes 256 instructions per program at build time; v2 uses 384.
- The Monero change also makes the block's proof a *commitment*, a Blake2b hash over the blob and the RandomX hash. A miner must then compare that with the target, and
  pools may want both hashes in a share. XMRig's current source, read as a fact about the format and not for code, calls the algorithm `rx/2`, sends the commitment as `result` and the RandomX hash in an extra
  field `commitment`. No pool using this was seen, so it is XMRig's format and not a standard.

### What phase 1 found (2026-12-29)

- Both engines, built from the pinned source with Emscripten 3.1.69, give the RandomX reference hashes in Node, Chromium 151 and WebKit 26.5: six for v1, and with
  `RandomX-bonanza` five for v2. Both agree on 60 further inputs in Node and 40 in the browsers. The v2 commitment matches the reference.
- Firefox passes the same checks in CI on Linux. Firefox 162 also runs on the development Mac; older ones from Playwright did not start there. One CI run was very slow in Firefox, about half a hash a second, for a reason not known; the next measured 18.5 with one worker, against 28.4 in Chromium and 16.2 in WebKit.
- **`RandomX-bonanza` computes v1 wrong in WebKit 27.2 on x86** (found in CI on Linux). On ARM the same version is right, as are its interpreter and `randomx.js`. The cause is not known.
  So `EngineRegistry.open()` checks each engine against three known hashes before it mines and passes over one that is wrong. That takes about a second for each worker.
- No engine needs special headers. A content security policy with `'wasm-unsafe-eval'` is enough.
- CI on Linux builds the same bytes as the Mac did. They differ from the files the projects ship, but compute the same.
- `randomx.js` asks for `SharedArrayBuffer` when it is given a used cache for a new key, and fails on an ordinary page. The adapter makes a new cache each time.

Speed in light mode on an Apple M1 Max with 10 cores. **Other programs kept all cores busy during both runs, so these are lower bounds**, and
the comparisons between rows are rough. `npm run bench` repeats them.

| Engine | Algorithm | Workers | Chromium, H/s | WebKit, H/s | WebAssembly memory |
|---|---|--:|--:|--:|--:|
| `RandomX-bonanza` | v1 | 1 | 27 | 25 | 308 MiB |
| | v1 | 4 | 95 | 93 | 1.2 GiB |
| | v1 | 10 | 205 | 180 | 3.0 GiB |
| `randomx.js` | v1 | 1 | 16 | 13 | 256 MiB |
| | v1 | 4 | 63 | 26 | 1.0 GiB |
| | v1 | 10 | 125 | 22 | 2.5 GiB |
| `RandomX-bonanza` | v2 | 1 | 3.5 | 2.5 | 308 MiB |
| | v2 | 10 | 25 | 16 | 3.0 GiB |

A new key takes about a second. **Each worker holds its own cache**, so memory grows with the workers: at the default of a quarter of the cores
(section 4), two workers take about 600 MiB. Sharing one cache needs the headers of full mode. `RandomX-bonanza` stays the first choice; in WebKit `randomx.js` got no faster past four workers.

**Other algorithms.** `Engine` names the algorithm it computes (`rx/0`, later `rx/wow` and others), and `EngineRegistry` picks one for the job's `algo`. That makes the package
a collection point for several mining scripts. `randomx.js` has a sister package for Wownero, `randomwow.js`; `RandomX-bonanza` does Monero only.
The JavaScript is a package of its own in this repository, usable without the PHP, and can move to a separate repository later.

## 4. Consent is part of the design

Mining without agreement is what gave browser mining its name as malware. These are rules of the package, held by tests:

1. **Nothing starts by itself.** `start()` works only from a click on the package's own consent dialog. There is no autostart option, and no engine file
   is downloaded before it.
2. **The dialog says** what runs, who receives the money (with `prado-stratum`: the site and its miners, with the configured share of each), how much processor and memory it takes, that it uses electricity, and that the site works without it.
   Refusing is as easy as agreeing, and is remembered for 180 days: until then only the visitor's own click brings the question back.
3. **A visible indicator** with a stop button stays on screen for as long as it runs. The site can style it but not hide it; removed, mining stops at once; covered or hidden, it pauses within about two seconds and stops after five more.
4. **Modest by default:** a quarter of the cores, at most 50 % load, light mode. The visitor can change it; the site can only lower the maximum.
5. **It pauses** in a hidden tab, on battery where the browser tells (only Chromium does; the dialog says which it is), in data-saver mode, and it is off on phones.
6. **Agreement ends with the page.** Another page of the site asks again. Carrying it over would mean that mining starts there without a click, which rule 1 forbids.
7. **No disguise.** Files and connections keep honest names. Where a blocker or virus scanner stops it, it stays stopped, and the page says so. Nothing tries to get around it.

The PHP side enforces the same: the gateway accepts only a ticket issued after agreement.

## 5. Parts

**JavaScript** (`js/`, with the built engines in `js/vendor/`, for sites without Node; also usable alone)

| Module | Responsibility |
|---|---|
| `Miner` | Public API: `requestConsent()`, `stop()`, `lowerMaximum()`, events `state`, `hashrate`, `share`. There is no `start()` |
| `ConsentDialog`, `Indicator` | Rules 1 to 3, in a shadow root; texts can be translated, the required facts cannot be left out |
| `Governor` | Threads, load, the pauses of rule 5 |
| `Engine`, `EngineRegistry`, `BonanzaEngine`, `RandomXJsEngine` | Name of the algorithm; start, set key, hash a job, stop |
| `worker.js` | One thread: job in, share out |
| `GatewayClient` | WebSocket with ticket, jobs, shares. A first connection that fails is not tried again (rule 7); a lost one is, with a new ticket and increasing delay, for about four minutes. What the gateway ends on purpose stays ended |

**PHP** (`Belisoful\Monero\`, PHP 8.2, no dependencies)

| Class | Responsibility |
|---|---|
| `Browser\MinerConfig` | What the page is given: gateway URL, limits, texts, who receives the income and what share. Never a pool login or a wallet |
| `Browser\Ticket`, `TicketSigner`, `TicketLedgerInterface` | Short-lived HMAC ticket: the site's origin, expiry, longest connection, random id, and an optional random account reference that only the server can resolve. One connection each: the ledger remembers used ones, `MemoryTicketLedger` within one process |
| `Browser\Message\Message` and one class per message | `hello`, `job`, `share`, `result`, `pause`, `error`; strict checks of type and length. `share` has an optional second hash for RandomX v2 |
| `Browser\GatewaySession` | One browser's state, no I/O: bytes in, events out, as `php-stratum` does |
| `Browser\ShareGuard`, `Limits` | Always refuses an unknown job (its nonce range cannot be told), a nonce outside the browser's range, and too many shares. Repeat and missed target are passed on by default and refused as an option. Every failed check and every reject by the pool counts for this browser at once, but too many shares do not, nor the first three late ones of each job. Allowed: 3, plus 2 % of the accepted. At most 8 shares wait for the pool, so no more false ones reach it before the first is found out. A malformed message ends the session |
| `Browser\UpstreamInterface` | `join()`, `submit()`, `leave()`; implemented with `php-stratum` in `prado-monero` |
| `Browser\HeaderPolicy` | The COOP, COEP and CSP headers a page needs |
| `Address`, `Network`, `Crypto\Keccak256`, `Crypto\Base58` | Check the owner's address in the configuration. Shared with the payment part |

PHP cannot check a RandomX hash, so the pool's answer decides. `ShareGuard` only stops what is plainly wrong.

## 6. Security

| Threat | Answer |
|---|---|
| Another site uses the gateway | Ticket, `Origin` check, one connection per ticket |
| A visitor redirects the money | The address and pool login exist only on the server. The browser gets a job, a target and a nonce range |
| False shares get the owner banned by the pool | `ShareGuard` counts the pool's rejects per browser and disconnects that one before the shared connection is at risk |
| A changed script on the site mines in secret | Files from the same origin, integrity hashes, a published hash per release. An attacker who controls the page can still load another miner; no library can prevent that |
| Full mode's headers break other content | Off by default; if wanted, on a page of its own |
| Privacy | Visitors who are not logged in are only counted together, without their address. Work is recorded per user only for logged-in users, and the consent dialog says so |

**Being blocked is normal.** Ad blockers, browsers and virus scanners block miners, and a site may be listed as harmful. Use a separate host name for the
gateway and the miner page, so a listing does not take the main site with it. The README says this first.

## 7. Tests

- Engine: RandomX reference vectors in Node and in Chromium, Firefox and WebKit with Playwright.
- Consent: no worker, engine download or connection before the click; hidden indicator stops the work; a refusal stays.
- Protocol: recorded messages, random and cut-off input to `GatewaySession`.
- Whole chain (`js/test/browser/gateway.spec.js`): page, gateway and a **scripted pool** on localhost with a very low target. Then `monerod --regtest` through `prado-stratum`, if that gets Monero support.
- Example (`js/test/browser/example.spec.js`): the steps of its README in an empty directory, then the same with a pool made with `php-stratum`.
- No test connects to a public pool, and none uses a real wallet.

## 8. Order of work

| Phase | Work | Done when |
|---|---|---|
| 1 (done 2026-12-29) | Both engines behind `Engine`, built in CI | the vectors pass in three browsers; speed and memory measured and written down, for v2 through the interpreter as well |
| 2 (done 2026-12-29) | Consent, indicator, governor | every rule of section 4 has a browser test |
| 3 (done 2026-12-29) | PHP: ticket, messages, session, guard, address | unit tests; no `Prado\` in `src` |
| 4 (done 2026-12-29) | `GatewayClient` and a small test gateway | a page mines a share for the scripted pool |
| 5 (example done 2026-12-30) | README, plain PHP example, 0.1.0 | it works from an empty project. The release waits until a real pool program has accepted shares, on regtest |
| R (proposed) | RPC layer: `RpcInterface`, `PathRpcInterface`, `CurlRpc`, digest login, `DaemonClient`, `WalletClient`, with `Address`, `Amount`, `Network` | recorded answers pass; on regtest, log in with MD5 and SHA-256 and make every call once |

Phase R depends on none of the others, nor on whether [PAYMENTS.md](PAYMENTS.md) is accepted. The payout package needs it for its phase 2, and `prado-stratum` for
the network's figures. The maintainer has not started it yet. Its classes are described in PAYMENTS.md, section 4.

## 9. Risks

| Risk | Answer |
|---|---|
| RandomX v2 at the next hard fork | No engine has it in usable form today (section 3). About a seventh of the speed through the interpreter. To decide before the fork: wait for the engines' authors, contribute it, or accept that mining stops at the fork |
| Hardly any income | Section 1, repeated in the README and in the dashboard |
| Reputation of the site and of the other packages | Section 4; no wording that suggests hidden use |
| Law: consent to use a visitor's device | Agreement before anything loads. Not legal advice; the README says to check |
| Young engine by one author | Interface, second engine, pinned source, and a check in the visitor's browser: a new browser version has already broken it once |

## 10. Decisions

| # | Question | Recommended |
|---|---|---|
| 1 | Is the purpose right: voluntary browser mining, as in section 4? | Yes; phase 1 was started on it |
| 2 | Keep payments ([PAYMENTS.md](PAYMENTS.md)) as a second part? | Yes, later, in the same packages; they share only address and amount |
| 3 | Go on although 1,000 visitor-hours earn about 0.31 USD? | Yes, as a voluntary extra and not as income; phase 1 found nothing better |
| 4 | Full mode | Leave it out of 0.1.0 |

Decided: namespaces `Belisoful\Monero\` and `Belisoful\Prado\Monero\`; public repository, created 2026-12-29, phase 1 pushed 2026-12-29; pool work goes through `prado-stratum` or another pool.

## 11. Sources

- [RandomX](https://github.com/tevador/RandomX) and its [v2 changes](https://github.com/tevador/RandomX/blob/master/doc/design_v2.md); [Monero change 10038](https://github.com/monero-project/monero/issues/10038)
- [randomx.js](https://github.com/l1mey112/randomx.js), [RandomX-bonanza](https://github.com/aa022/RandomX-bonanza)
- [Monero Stratum messages](https://github.com/xmrig/xmrig-proxy/blob/master/doc/STRATUM.md), read as a description of the protocol, not for code
- Difficulty and reward: [localmonero.co](https://localmonero.co/blocks/api/get_stats); price: [Kraken](https://api.kraken.com/0/public/Ticker?pair=XMRUSD), both on 2026-12-29
- [Chrome Web Store's ban on mining extensions, 2018](https://blog.chromium.org/2018/04/protecting-users-from-extension-cryptojacking.html)
