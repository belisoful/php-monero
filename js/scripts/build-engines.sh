#!/usr/bin/env bash
# Builds both engines from the pinned commits of their sources and puts the results into vendor/.
#
# Needs git, node, make, bun and an activated Emscripten SDK, of the version below (`source emsdk_env.sh`). The SDK's
# clang, wasm-ld and wasm-opt build both engines; wat2wasm and wasm-strip come from the npm package wabt.
set -euo pipefail

EMSCRIPTEN=3.1.69
WABT=1.0.37
BONANZA=25741e126a687e39d715f3b921192e6125f450f2
RANDOMXJS=7d2f09996da98207ebd7c143fa030e183fcadf89

cd "$(dirname "$0")/.."
ROOT=$PWD
WORK=$ROOT/build
VENDOR=$ROOT/vendor

[ -n "${EMSDK:-}" ] || { echo 'Activate the Emscripten SDK first' >&2; exit 1; }
export PATH="$EMSDK/upstream/bin:$EMSDK/upstream/emscripten:$PATH"
emcc --version | head -1 | grep -qF "$EMSCRIPTEN" || { echo "Emscripten $EMSCRIPTEN is wanted" >&2; exit 1; }

fetch() { # directory, repository, commit
	rm -rf "$WORK/$1"
	git init -q "$WORK/$1"
	git -C "$WORK/$1" fetch -q --depth 1 "https://github.com/$2" "$3"
	git -C "$WORK/$1" checkout -q FETCH_HEAD
}

mkdir -p "$WORK/tools"
npm install --silent --no-audit --no-fund --prefix "$WORK/tools" "wabt@$WABT"
export PATH="$WORK/tools/node_modules/.bin:$PATH"

fetch randomx-bonanza aa022/RandomX-bonanza "$BONANZA"
(cd "$WORK/randomx-bonanza" && bash wasm/build.sh)
OUT=$VENDOR/randomx-bonanza
mkdir -p "$OUT"
# The glue is a classic script; the last line makes it a module.
{ cat "$WORK/randomx-bonanza/wasm/randomx_st.js"; printf '\nexport default createRandomX;\n'; } > "$OUT/randomx_st.js"
install -m 644 "$WORK/randomx-bonanza/wasm/randomx_st.wasm" "$OUT/randomx_st.wasm"
install -m 644 "$WORK/randomx-bonanza/LICENSE" "$OUT/LICENSE"
install -m 644 "$WORK/randomx-bonanza/dist/LICENSE" "$OUT/LICENSE.dist"
install -m 644 "$WORK/randomx-bonanza/dist/RandomX.LICENSE" "$OUT/LICENSE.RandomX"

fetch randomx.js l1mey112/randomx.js "$RANDOMXJS"
(
	cd "$WORK/randomx.js"
	bun install --frozen-lockfile
	# Everything but the project's native tests, which are for x86.
	targets=()
	for package in pkg-randomx.js pkg-randomwow.js pkg-randomx.js-shared pkg-randomwow.js-shared; do
		targets+=("$package/dataset.wasm" "$package/vm.wasm")
	done
	while IFS= read -r wat; do targets+=("${wat%.wat}.wasm"); done < <(find src -name '*.wat')
	INSTRUMENT=0 make "${targets[@]}"
	NOMAKE=1 bun scripts/build.ts
)
OUT=$VENDOR/randomx.js
mkdir -p "$OUT"
sed '/^\/\/# sourceMappingURL/d' "$WORK/randomx.js/pkg-randomx.js/dist/web/index.js" > "$OUT/index.js"
install -m 644 "$WORK/randomx.js/LICENSE" "$OUT/LICENSE"

node scripts/check-vendor.js --write
