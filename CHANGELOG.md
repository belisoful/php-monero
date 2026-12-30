# Changelog

## 0.1.0 (unreleased)

- `examples/plain-php`: a page, a ticket and a gateway without a framework, with invented work or a pool.
- `GatewayClient`: the miner's connection to the site's gateway. `Miner` takes `gatewayUrl` and `ticketUrl`, as `MinerConfig` gives them, sends `result`
  events, and pauses while the connection is lost or there is no work.
- PHP: `TicketSigner` and `Ticket`, `GatewaySession` with `ShareGuard` and `Limits`, the messages between browser and gateway, `MinerConfig`,
  `HeaderPolicy`, and `Address`. The interfaces `UpstreamInterface` and `TicketLedgerInterface` are for the application.
- `Miner`: a consent dialog, a notice with a Stop button, limits the visitor sets, and pauses. It cannot start without the visitor's click.
- `EngineRegistry.open()` checks an engine against known hashes and passes over one that computes wrong in the visitor's browser.
- JavaScript: two RandomX engines behind one `Engine` interface, `EngineRegistry`, `Target`, and the RandomX v2 commitment.
