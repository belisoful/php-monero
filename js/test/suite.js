// Runs the same checks in Node and in a browser's worker, so it uses nothing of either.
import { BonanzaEngine, commitment, EngineRegistry, fromHex, RandomXJsEngine, Target, toHex } from '../src/index.js';
import { COMMITMENT, VECTORS } from './vectors.js';

const ENGINES = { [BonanzaEngine.id]: BonanzaEngine, [RandomXJsEngine.id]: RandomXJsEngine };

/** Input number i of a fixed sequence, 43 to 132 bytes long. */
function input(i) {
	let seed = (0x9e3779b9 + i * 0x6d2b79f5) >>> 0;
	return Uint8Array.from({ length: 43 + (i * 7) % 90 }, () => {
		seed = (Math.imul(seed, 1103515245) + 12345) >>> 0;
		return seed >>> 24;
	});
}

async function open(id, algorithm) {
	const engine = new ENGINES[id](algorithm);
	await engine.start();
	return engine;
}

/** The hashes that differ from the reference, as text. An empty list is a pass. */
export async function vectors({ id, algorithm }) {
	const engine = await open(id, algorithm);
	const version = algorithm === 'rx/2' ? 'v2' : 'v1';
	const wrong = [];
	let key;
	let checked = 0;
	for (const vector of VECTORS.filter((v) => v[version])) {
		if (vector.key !== key) {
			key = vector.key;
			engine.setKey(fromHex(key));
		}
		const got = toHex(engine.hash(fromHex(vector.input)));
		checked++;
		if (got !== vector[version]) {
			wrong.push(`${vector.input}: ${got} is not ${vector[version]}`);
		}
	}
	const compiled = engine.compiledPrograms;
	engine.close();
	return { checked, wrong, compiled };
}

/** The engine the registry chooses in this browser, and what it computes wrong. */
export async function chosen({ algorithm }) {
	const engine = await new EngineRegistry(BonanzaEngine, RandomXJsEngine).open(algorithm);
	engine.setKey(fromHex(VECTORS[4].key));
	const got = toHex(engine.hash(fromHex(VECTORS[4].input)));
	engine.close();
	return { id: engine.constructor.id, wrong: got === VECTORS[4].v1 ? [] : [got] };
}

/** Hashes both engines disagree on. */
export async function agreement({ count }) {
	const key = fromHex(VECTORS[0].key);
	const a = await open(BonanzaEngine.id, 'rx/0');
	const b = await open(RandomXJsEngine.id, 'rx/0');
	a.setKey(key);
	b.setKey(key);
	const wrong = [];
	for (let i = 0; i < count; i++) {
		const [x, y] = [toHex(a.hash(input(i))), toHex(b.hash(input(i)))];
		if (x !== y) {
			wrong.push(`input ${i}: ${x} and ${y}`);
		}
	}
	a.close();
	b.close();
	return wrong;
}

/** Searches a real blob with an easy target and checks what is found by hashing it again. */
export async function search({ id, algorithm }) {
	const engine = await open(id, algorithm);
	engine.setKey(fromHex(VECTORS[4].key));
	const blob = fromHex(VECTORS[4].input);
	const target = new Target('ffffff3f');
	const prefix = 0x07000000;
	const share = engine.search({ blob, nonceOffset: 39, target }, prefix, 64);
	const problems = [];
	if (!share) {
		problems.push('no share in 64 nonces of one in four');
	} else {
		const solved = blob.slice();
		new DataView(solved.buffer).setUint32(39, share.nonce, true);
		const hash = engine.hash(solved);
		if (toHex(hash) !== toHex(share.hash)) {
			problems.push('the hash is not that of the nonce');
		}
		if (toHex(share.result) !== toHex(algorithm === 'rx/2' ? commitment(solved, hash) : hash)) {
			problems.push('the result is not what the algorithm compares');
		}
		if (!target.isMetBy(share.result)) {
			problems.push('the result misses the target');
		}
		if (share.nonce >>> 24 !== 7) {
			problems.push('the fixed nonce byte changed');
		}
	}
	if (toHex(blob) !== VECTORS[4].input) {
		problems.push('the job was changed');
	}
	engine.close();
	return problems;
}

/** Speed of one thread. */
export async function speed({ id, algorithm, seconds }) {
	const engine = await open(id, algorithm);
	const before = performance.now();
	engine.setKey(fromHex(VECTORS[0].key));
	const keyMs = performance.now() - before;
	const blob = fromHex(VECTORS[4].input);
	const view = new DataView(blob.buffer);
	const warm = performance.now() + 1500;
	let nonce = 0;
	while (performance.now() < warm) {
		view.setUint32(39, nonce++, true);
		engine.hash(blob);
	}
	const start = performance.now();
	let hashes = 0;
	while (performance.now() - start < seconds * 1000) {
		view.setUint32(39, nonce++, true);
		engine.hash(blob);
		hashes++;
	}
	const rate = hashes / (performance.now() - start) * 1000;
	const memory = engine.memoryBytes;
	engine.close();
	return { keyMs, rate, memory };
}

export { COMMITMENT };
