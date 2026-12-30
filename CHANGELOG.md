# Changelog

## 0.1.0 (unreleased)

- `Miner`: a consent dialog, a notice with a Stop button, limits the visitor sets, and pauses. It cannot start without the visitor's click.
- `EngineRegistry.open()` checks an engine against known hashes and passes over one that computes wrong in the visitor's browser.
- JavaScript: two RandomX engines behind one `Engine` interface, `EngineRegistry`, `Target`, and the RandomX v2 commitment.
