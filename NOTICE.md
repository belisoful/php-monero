# Included software

The files in `js/vendor/` are built by `js/scripts/build-engines.sh` from these commits, and are not changed otherwise, except that a line is added to
`randomx_st.js` that makes it a JavaScript module.

| Directory | Project | Commit | Licence |
|---|---|---|---|
| `randomx-bonanza` | [aa022/RandomX-bonanza](https://github.com/aa022/RandomX-bonanza) | `25741e126a687e39d715f3b921192e6125f450f2` | `LICENSE` (0BSD), `LICENSE.dist` (CC0-1.0), and `LICENSE.RandomX` (BSD-3-Clause) for the RandomX code in it |
| `randomx.js` | [l1mey112/randomx.js](https://github.com/l1mey112/randomx.js) | `7d2f09996da98207ebd7c143fa030e183fcadf89` | `LICENSE` (BSD-3-Clause) |

The test values in `tests/unit/Crypto` and `tests/unit/AddressTest.php` are from [Monero](https://github.com/monero-project/monero) v0.18.5.5 (BSD-3-Clause).

The reference hashes in `js/test/vectors.js` are from [tevador/RandomX](https://github.com/tevador/RandomX) (BSD-3-Clause), commit
`d59ab5814c99799dd9505cb317cbbb9062c11fde`.
