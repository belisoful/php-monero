// One thread of the miner. Loaded only after the visitor agreed.
import { BonanzaEngine } from './engines/BonanzaEngine.js';
import { RandomXJsEngine } from './engines/RandomXJsEngine.js';
import { EngineRegistry } from './EngineRegistry.js';
import { fromHex, toHex } from './hex.js';
import { Target } from './Target.js';

/** Work is done in pieces of this many milliseconds, with a rest after each that makes up the load. */
const PIECE = 100;

const engines = new EngineRegistry(BonanzaEngine, RandomXJsEngine);
let engine;
let key;
let job;
let work;
let portion;
let wanted = false;
let pace = { load: 1, paused: true };
let busy = false;

self.onmessage = ({ data }) => {
	if (data.type === 'job') {
		job = data.job;
		work = portion = undefined;
		wanted = false;
	} else if (data.type === 'portion') {
		if (data.job === job.id) {
			portion = { next: data.start, end: data.start + data.count };
			wanted = false;
		}
	} else {
		pace = data;
	}
	run();
};

/** Makes the engine ready for the present job. */
async function prepare() {
	const wants = job;
	if (engine?.algorithm !== wants.algo) {
		engine?.close();
		engine = key = undefined;
		if (!engines.find(wants.algo).length) {
			throw Object.assign(new Error(`No engine computes ${wants.algo}`), { reason: 'algorithm' });
		}
		const fresh = engines.create(wants.algo);
		await fresh.start();
		engine = fresh;
	}
	if (key !== wants.seed) {
		engine.setKey(fromHex(wants.seed));
		key = wants.seed;
	}
	if (job === wants) {
		work = { blob: fromHex(wants.blob), nonceOffset: 39, target: new Target(wants.target) };
	}
}

async function run() {
	if (busy) {
		return;
	}
	busy = true;
	try {
		while (job && !pace.paused) {
			if (!work) {
				await prepare();
			} else if (!portion) {
				if (!wanted) {
					wanted = true;
					self.postMessage({ type: 'want', job: job.id });
				}
				break;
			} else {
				const spent = piece();
				await new Promise((resolve) => setTimeout(resolve, spent * (100 - pace.load) / pace.load));
			}
		}
	} catch (error) {
		job = undefined;
		self.postMessage({ type: 'failed', reason: error.reason ?? 'worker', message: String(error?.message ?? error) });
	}
	busy = false;
}

/** @returns {number} milliseconds spent */
function piece() {
	const begun = performance.now();
	let count = 0;
	let spent;
	do {
		const share = engine.search(work, portion.next++, 1);
		count++;
		if (share) {
			self.postMessage({ type: 'share', share: { job: job.id, nonce: share.nonce, result: toHex(share.result), hash: toHex(share.hash) } });
		}
		spent = performance.now() - begun;
	} while (portion.next < portion.end && spent < PIECE);
	if (portion.next >= portion.end) {
		portion = undefined;
	}
	self.postMessage({ type: 'hashes', count });
	return spent;
}
