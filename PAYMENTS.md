# php-monero: plan for payments

> **Second part, not decided.** `PLAN.md` now describes the browser miner, which is the purpose of this package.
> This is the earlier plan for accepting payments, with the maintainer's answers up to 2026-12-29.
>
> **One piece is needed either way:** the payouts of `prado-stratum` 0.2 depend on the RPC layer (`RpcInterface`, `CurlRpc`, digest login), `Address`, the amount class
> and the view-only `WalletClient`, even if accepting payments is dropped.

A framework-free PHP library for accepting Monero through the user's own `monero-wallet-rpc`.
`belisoful/prado-monero` is built on it and has its own `PAYMENTS.md`. Written 2026-12-29 against Monero
v0.18.5.5 (wallet RPC 1.39, daemon RPC 3.19). No code exists yet.
Revised the same week with the maintainer's answers; section 12 marks what is decided.

## 1. Result

| | `php-monero` | `prado-monero` |
|---|---|---|
| Holds | amounts, addresses, payment URIs, wallet and daemon clients, invoice logic, the interfaces for storage, RPC and rates | implementations of those interfaces on PRADO's database and `prado-rpc`; configuration, cron, events, controls, permissions |
| Requires | PHP ^8.2, 64-bit, ext-json | `php-monero`, `pradosoft/prado` ^4.4@dev, a QR encoder |
| Suggests | ext-curl | |
| Namespace | `Belisoful\Monero\` | `Belisoful\Prado\Monero\` |
| License | BSD-3-Clause, as `php-bayesian` | the same |

The library holds no secret except an RPC password, and has no method that moves funds.

## 2. Why a new library

| Package | State | License | Why not build on it |
|---|---|---|---|
| `monero-integrations/monerophp` | 127 stars; since January 2024 only a dependency bump; 18 open issues and pull requests | MIT | PHP 7.3 style, needs bcmath, curl and a Keccak package. Includes spending, seeds and key arithmetic in PHP |
| `refring/monero-rpc-php` | 0.8.1, December 2025; one maintainer | MIT | The best RPC client: typed, with digest login. Covers every method, spending included, and brings PSR-18 discovery, `pjson` and bcmath. No payment logic |
| `slowbeardigger/xmr-pay` | 0.2.0, November 2026; 18 installs | MIT | Scans the chain in PHP with the view key, on copied monerophp code. Has to follow every change to Monero's transaction format |
| `it-healer/laravel-monero` | 1.1.1, June 2026 | MIT | Tied to Laravel |

None combines a small client, exact amounts and tested payment rules without dependencies. The
alternative is to depend on `refring/monero-rpc-php` and write only sections 5 and 6. That saves
part of phase 2, and gives up the short dependency list and the "cannot spend" guarantee.

**`pradosoft/prado-rpc` is used, in `prado-monero`.** It cannot be used here, because its client is a
PRADO component. So this library defines `Rpc\RpcInterface`, one method, with a small plain
implementation for use without PRADO; `prado-monero` implements it with `TJsonRpcClient`. What is
written once, here, is the part no JSON-RPC client has: the Monero methods and their types.

`dan-da/subaddress-derive-xmr` and `MalMen/PHP-Monero` are GPL: not to be read for code. Monero itself is
BSD-3-Clause.

## 3. What is in and what is out

| In | Out, and why |
|---|---|
| Wallet RPC: a fixed list of view-only methods | `transfer`, `sweep_*`, `sign_transfer`, multisig: this library receives |
| Daemon RPC: height, sync state, network, block headers | Peer, ban and mining control |
| Address parsing and checksum, all networks | Creating wallets, seeds, mnemonics: never in a web application |
| Payment URIs, build and parse | OpenAlias: DNS trust is a subject of its own |
| Amounts and fiat conversion, exact; live exchange rates, optional | Being a price authority: the application picks the source |
| Invoice logic: detection, confirmations, expiry, reorganization, settling once | SQL: the library has the storage interface, `prado-monero` the tables |
| Payment proofs, checked by the wallet | Checking proofs in PHP |
| | Stratum and mining: `prado-stratum` |

### Cryptography in PHP

**Only Keccak-256 and Base58, to check an address.** Both work on public data, so a mistake refuses
a good address or accepts a mistyped one. It cannot leak a key.

- Keccak-256 is not PHP's `sha3-256`: the padding differs. It is some 80 lines, written from the
  Keccak specification and tested against published vectors.
- Monero's Base58 works on 8-byte blocks, unlike Bitcoin's.
- **Deriving subaddresses stays in the wallet.** It needs Ed25519 point addition, and PHP's sodium
  exposes no arithmetic on those points, only on Ristretto. Pure PHP would put the private view key into the
  web application, for something `create_address` already does.
- **Finding payments stays in the wallet.** The next hard fork (FCMP++ and Carrot) changes the
  output format. A wallet upgrade covers that; a PHP scanner would have to be rewritten.

## 4. Classes

`Belisoful\Monero\`. Value objects are `final readonly`.

| Class | Responsibility |
|---|---|
| `Network` (enum) | `Mainnet`, `Stagenet`, `Testnet`, `Regtest`; address prefixes and default ports. Regtest uses mainnet prefixes, so an address cannot tell the two apart |
| `Amount` | Atomic units (1 XMR = 10^12) in an `int`. From and to a decimal string; add, subtract, compare. Never takes a `float` |
| `Address`, `AddressType` (enum) | Parses and checks an address: network, type (standard, subaddress, integrated), payment ID |
| `SubaddressIndex` | Account and address index |
| `PaymentUri` | `monero:` URI: `tx_amount`, `recipient_name`, `tx_description`. Refuses repeated parameters, as the wallet does |
| `Crypto\Keccak256`, `Crypto\Base58` | Internal |
| **Rpc** | |
| `Rpc\RpcInterface` | `call(string $method, array $params): array`. The seam for JSON-RPC |
| `Rpc\PathRpcInterface` | `post(string $path, array $params): array`, for the node's plain HTTP paths, which are not JSON-RPC. `CurlRpc` implements both |
| `Rpc\CurlRpc` | The plain implementation: JSON-RPC 2.0 through cURL, digest login, timeouts, a size limit, no redirects |
| `Rpc\DigestAuth` | Answers the digest challenge, MD5 or SHA-256, for HTTP clients that cannot |
| `Rpc\Endpoint` | URL and credentials. The password is `#[\SensitiveParameter]` and hidden from dumps |
| `Rpc\WalletClientInterface`, `WalletClient` | The methods below |
| `Rpc\DaemonClientInterface`, `DaemonClient` | `getInfo()`, `getBlockHeaderByHeight()`, `getVersion()`; read-only over plain paths: `getTransactions()` (`/get_transactions`: in a block, in the pool or unknown) and `areKeyImagesSpent()` (`/is_key_image_spent`) |
| `Rpc\Transfer` | One incoming payment as the wallet reports it |
| `Rpc\ProofResult` | Received amount, confirmations, in pool |
| **Payment** | |
| `Payment\ExchangeRate` | Price of 1 XMR as a decimal string, currency, source, time. Converts a fiat amount to an `Amount`, rounded up |
| `Payment\InvoiceTerms` | Amount due, created, expires, grace, confirmations, tolerance |
| `Payment\ReceivedPayment` | A stored payment: key, amount, first seen, height, unlock time, state |
| `Payment\PaymentEvaluator` | Terms + payments + time → `PaymentStatus`. Pure: no clock, network or storage |
| `Payment\PaymentStatus`, `PaymentState` (enum) | The verdict, section 5 |
| `Payment\WalletSnapshot` | One consistent reading: wallet height, daemon height, transfers |
| `Payment\Reconciler` | Known payments + snapshot → new, changed and vanished payments. Pure |
| `Payment\Invoice` | One invoice: reference, address, terms, rate, status |
| `Payment\StoreInterface` | Invoices, payments, the address stock, the last height; `transaction(callable)` |
| `Payment\MemoryStore` | The plain implementation, for tests and examples. Not for production |
| `Payment\ListenerInterface` | Told of each change: `settling()` inside the transaction, the others after it |
| `Payment\InvoiceService` | Creates, cancels and accepts invoices; keeps free addresses in stock |
| `Payment\Watcher` | One pass: snapshot, reconcile, evaluate, settle, tell the listener |
| `Payment\StoreContractTests` | A test suite, shipped, that every implementation of `StoreInterface` must pass |
| **Rate** | |
| `Rate\RateProviderInterface` | `getRate(string $currency): ExchangeRate` |
| `Rate\FixedRate`, `KrakenRate`, `CoinGeckoRate` | A set price; two live sources that need no key |
| `Rate\CheckedRate` | Asks two sources and refuses when they differ by more than a limit (5%) |
| **Exception** | `MoneroException` (interface: `getErrorCode()`, `getArguments()`), `InvalidValueException`, `TransportException`, `RpcException`, `UnhealthyWalletException` |

`WalletClient` has exactly these: `getVersion`, `getHeight`, `getAddress`, `createAddress`,
`labelAddress`, `validateAddress`, `getTransfers`, `getTransferByTxid`, `scanTx`, `checkTxKey`,
`checkTxProof`, `store`. **Not all of them work under `--restricted-rpc`**, as this plan said before: v0.18.5.5 refuses
`get_transfers` and `get_transfer_by_txid` there. So the wallet must run without that option. What
prevents spending is that the wallet is view-only: it holds no spend key. `WalletClient` offers no
"call any method", but `RpcInterface` below it can carry any name.

### Details that decide correctness

- **Large integers.** RPC amounts and lock times are unsigned 64-bit. `json_decode` turns what does
  not fit into a float, so the client decodes with `JSON_BIGINT_AS_STRING`. `Amount` refuses more
  than 9,223,372 XMR and any 32-bit PHP.
- **Live rates** are fetched by cron and kept, never during checkout. The request names only the
  currency; no source learns of an invoice. A rate that is too old refuses a new invoice instead of guessing.
- **Fiat conversion** passes 64 bits quickly. It is long division on decimal digits in one internal
  class, compared with bcmath in the tests. No extension needed at run time.
- **Login.** `--rpc-login` is HTTP digest only. Neither PRADO's `THttpClient` nor `prado-rpc` has
  digest support, hence `DigestAuth`.
- **`min_height` is exclusive** in `get_transfers`: a payment at that height is left out.
- **`locked` is not "time-locked".** It is also true for the first ten blocks of a normal payment. The
  rule uses `unlock_time`.

## 5. When is an invoice paid

One subaddress for one invoice. No integrated addresses for new invoices: Monero's documentation
prefers subaddresses.

| State | Meaning |
|---|---|
| `Waiting` | nothing seen |
| `Partial` | seen, but less than is due |
| `Confirming` | enough seen, not enough confirmed |
| `Paid` | enough confirmed |
| `Expired` | the time and the grace period have passed without enough |

The status also carries `received`, `confirmed`, `missing`, `excess`, `isLate` and the confirmations still
needed.

- **A payment counts** when its `unlock_time` is 0 and `double_spend_seen` is false. Others are kept
  and shown, and never credited.
- **Confirmations.** Default 20, about 40 minutes. The usual 10 is the network's spending lock, but
  the reorganization of 14 September 2025 was 18 blocks deep and undid about 118 transactions. The
  wallet's `suggested_confirmations_threshold` rises with the amount; the larger of the two applies.
- **On time** means first seen in the pool, or mined, before expiry plus grace. The earlier of the
  two counts, so a customer does not lose because the watcher was down.
- **Late** money is recorded and flagged. The application decides, because the rate has moved.
- **Several payments** to one address add up. **Tolerance** for underpayment is 0 by default.
- **Identity of a payment** is `(txid, account, address index)`. The wallet already adds up several
  outputs of one transaction to one address, and counts a repeated one-time output (the "burning bug") only for
  the extra amount. Summing raw outputs would bring that fraud back.

## 6. Reorganizations and unhealthy wallets

After a reorganization the wallet drops the payment, and it may come back in the pool or in another block.
`Reconciler` reads again from `last height − depth` (default 720 blocks, a day) and compares.

**A missing payment is only believed from a healthy wallet.** An empty answer also comes from a
wallet that is rescanning, was restored, or is the wrong one. `Reconciler` refuses with
`UnhealthyWalletException`, and changes nothing, when:

- the wallet's height is more than 3 blocks behind the daemon, or lower than last time by more than
  the depth;
- the daemon reports that it is not synchronized;
- the wallet's primary address is not the configured one, or is of another network;
- heights before and after reading differ by a reorganization (compared by block hash).

## 7. Security model

- **View-only wallet, always.** The owner makes it on another machine from the address and the private
  view key. This library never asks for a key or a seed.
- `monero-wallet-rpc` runs with `--wallet-file` and `--rpc-login`, on loopback or a private network, and
  without `--restricted-rpc`, which refuses the calls that read payments (section 4). Whoever has the login can then
  also stop the wallet and read its view key, so the login is guarded like the view key itself.
  A full wallet is never used, restricted or not: `get_spend_proof`, `sign` and `export_key_images` are
  not on the option's refusal list.
- The view key still reveals every incoming payment. The wallet host needs the protection of a
  customer database.
- **Payment proofs inform a person and never credit.** `check_tx_key` proves an amount was sent, not
  that it can be spent; the RPC documentation says so. Credit comes only from `get_transfers`.
- The daemon decides what the wallet sees. Use the owner's own node; a remote node can hide or
  delay payments and learns the wallet's IP address.
- Messages, dumps and logs contain no passwords. Addresses, amounts and transaction ids are not
  logged by default.

## 8. Tests

| Level | What | Where |
|---|---|---|
| Unit | Vectors for Keccak, Base58, addresses of every network and type; amounts at the limits; URIs; every row of section 5 | everywhere, no network |
| Recorded | Answers of real RPC servers from regtest, with errors and odd integers | everywhere |
| Regtest | `monerod --regtest --offline` with two throwaway wallets: pay, underpay, pay twice, confirm; `pop_blocks` for a reorganization | CI job, Monero release pinned by hash |
| Stagenet | Manual checklist before a release, with worthless coins | by hand |

Regtest wallets are created by the test and thrown away. Their sending calls live in `tests/`
only. The test helper refuses to run unless the daemon reports `fakechain`, since regtest addresses look
like mainnet ones. A test also fails if `src` names a spending method.

## 9. Order of work

| Phase | Work | Done when |
|---|---|---|
| 1 | Repository, tooling, CI; `Network`, `Amount`, `Keccak256`, `Base58`, `Address`, `PaymentUri` | vectors pass on PHP 8.2 to 8.5 with no optional extension |
| 2 | `RpcInterface`, `CurlRpc`, digest, `WalletClient`, `DaemonClient` | recorded answers pass; regtest: log in with MD5 and SHA-256, make an address, list a transfer |
| 3 | `ExchangeRate`, terms, evaluator, reconciler; store interface, service, watcher | every state and unhealthy case has a unit test; `MemoryStore` passes the contract tests; regtest: payment, then reorganization |
| 4 | README, a plain PHP example, wallet setup guide; tag 0.1.0, Packagist | it installs in an empty project and the example works on stagenet |
| 5 | Live rates: Kraken, CoinGecko, the comparison; 0.2.0 | recorded answers pass, wrong and stale ones are refused; each source's terms are read and noted |
| 6 | FCMP++ release of Monero | the regtest suite passes against it; no change to `src` expected |

`prado-monero` can begin after phase 3. It needs `php-monero` on Packagist before its own release.

## 10. Risks

| Risk | Answer |
|---|---|
| **Hard fork to FCMP++ and Carrot.** No height or mainnet release yet; press reports say March to May 2027 | Carrot keeps existing addresses valid. Keep all scanning in the wallet. Say in the README that the wallet and node must be upgraded in time |
| **An address is given out twice.** `create_address` does not save the wallet, so after a crash the wallet repeats indices | `store` is called after each batch of new addresses. The caller also must hold a unique key on the address. `prado-monero` does, and asks again on a clash |
| The wallet answers slowly while it refreshes | Short timeouts, and no wallet call needed at checkout (see `prado-monero`) |
| RPC fields change | Read only the fields used, check their types, test against a pinned and the newest release |
| Deeper reorganizations | Confirmations and depth are settings; vanished payments are reported |

## 11. Shared with the Stratum work

A mining pool for Monero needs address checks, amounts and a daemon client (`get_block_template`,
`submit_block`). `Address`, `Amount`, `Network` and `Rpc\RpcInterface` do not depend on wallets or
payments, so a Stratum library can require `php-monero` for them. The two block methods would live there
or be added here on request. RandomX hashing is not possible in reasonable time in PHP and is in neither plan.

## 12. Decisions

| # | Question | Answer |
|---|---|---|
| 1 | Why an own RPC client? | **Proposed:** `prado-rpc` in `prado-monero`; here an interface with a small plain implementation. The alternative is `refring/monero-rpc-php` |
| 2 | Leave out sending and refunds? | **Open.** Recommended: yes, for this package. A view-only wallet cannot send, so a break-in cannot either. Refunds are made by hand. **Decided 2026-12-29:** the payouts for `prado-stratum` go into a third package in a repository of its own (`prado-monero-payout`), with a separate wallet |
| 3 | Default confirmations | **Decided: 20** |
| 4 | Invoice storage | **Decided:** interfaces here, implemented in `prado-monero` |
| 5 | Live exchange rates | **Decided: wanted, as an addition.** Phase 5, so 0.1.0 does not wait for it |
| 6 | Namespace | **Decided:** `Belisoful\Monero\` |
| 7 | Create `belisoful/php-monero` on GitHub? | **Done:** public, 2026-12-29, empty |

## 13. Sources

- Rates, both answered without a key on 2026-12-29: [Kraken ticker](https://api.kraken.com/0/public/Ticker?pair=XMRUSD,XMREUR) (USD and EUR) and [CoinGecko](https://docs.coingecko.com/docs/keyless-public-api), which requires attribution where its data is shown. Kraken's terms are not checked yet
- [Wallet RPC](https://docs.getmonero.org/rpc-library/wallet-rpc/), [daemon RPC](https://docs.getmonero.org/rpc-library/monerod-rpc/) and [`monero-wallet-rpc` options](https://docs.getmonero.org/interacting/monero-wallet-rpc-reference/)
- [Subaddresses](https://docs.getmonero.org/public-address/subaddress/)
- Read from [Monero's source](https://github.com/monero-project/monero) on 2026-12-29: `wallet_rpc_server.cpp` (restricted methods, `create_address`, `locked`), `wallet2.cpp` (URIs, repeated outputs, reorganizations), `cryptonote_config.h` (prefixes, ports), `http_auth.cpp` (digest)
- [Carrot specification](https://github.com/jeffro256/carrot/blob/master/carrot.md); [FCMP++ test releases](https://github.com/seraphis-migration/monero/releases). Dates: [Crypto Daily, 12 December 2026](https://cryptodaily.co.uk/2026/12/xmr-developer-calls-march-2027-upgrade-optimistic-sees-may-1-as-more-realistic), a press report and not an announcement
- Reorganization of September 2025: [The Block](https://www.theblock.co/post/370628), [Decrypt](https://decrypt.co/339424/moneros-largest-reorg-erases-36-minutes-transaction-history)
