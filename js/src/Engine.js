import { commitment } from './commitment.js';

/**
 * One proof-of-work algorithm computed by one engine. An engine is synchronous once started, so it belongs in a
 * worker, one per thread. It does nothing by itself: no engine starts a thread, opens a connection or asks
 * for work.
 *
 * Subclasses set `static id` and `static algorithms`, and implement `start()`, `setKey()`, `hash()`, `close()`
 * and `memoryBytes`.
 */
export class Engine {
	/** Short name of the engine. */
	static id = '';

	/** @type {readonly string[]} algorithm names as pools write them, such as `rx/0` */
	static algorithms = [];

	/** @param {string} algorithm */
	constructor(algorithm) {
		if (!new.target.algorithms.includes(algorithm)) {
			throw new RangeError(`${new.target.id || 'Engine'} does not compute ${algorithm}`);
		}
		/** @readonly */
		this.algorithm = algorithm;
	}

	/** Loads the engine's code. @returns {Promise<void>} */
	async start() {
		throw new Error('Not implemented');
	}

	/** Prepares the engine for a seed hash. Takes up to a second. @param {Uint8Array} _key */
	setKey(_key) {
		throw new Error('Not implemented');
	}

	/** @param {Uint8Array} _input @returns {Uint8Array} 32 bytes, the caller's to keep */
	hash(_input) {
		throw new Error('Not implemented');
	}

	/** WebAssembly memory held now, in bytes. @returns {number} */
	get memoryBytes() {
		throw new Error('Not implemented');
	}

	/** Lets go of the engine's memory. The engine cannot be used afterwards. */
	close() {
		throw new Error('Not implemented');
	}

	/**
	 * Tries `count` nonces from `start` and stops at the first that meets the target.
	 *
	 * @param {object} job
	 * @param {Uint8Array} job.blob is not changed
	 * @param {number} job.nonceOffset where the four nonce bytes lie; 39 in a Monero blob
	 * @param {import('./Target.js').Target} job.target
	 * @param {number} start
	 * @param {number} count
	 * @returns {?{nonce: number, result: Uint8Array, hash: Uint8Array}} `result` is what the target is compared
	 *   with. It is the hash itself, but in RandomX v2 the commitment over it.
	 */
	search({ blob, nonceOffset, target }, start, count) {
		if (nonceOffset < 0 || nonceOffset + 4 > blob.length) {
			throw new RangeError('The nonce lies outside the blob');
		}
		if (start < 0 || count < 0 || start + count > 0x100000000) {
			throw new RangeError('The nonces do not fit four bytes');
		}
		const input = blob.slice();
		const view = new DataView(input.buffer);
		for (let nonce = start; nonce < start + count; nonce++) {
			view.setUint32(nonceOffset, nonce, true);
			const hash = this.hash(input);
			const result = this.algorithm === 'rx/2' ? commitment(input, hash) : hash;
			if (target.isMetBy(result)) {
				return { nonce, result, hash };
			}
		}
		return null;
	}
}
