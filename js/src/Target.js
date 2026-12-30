import { fromHex } from './hex.js';

/**
 * The value a share's hash must stay under. Pools send 4 or 8 bytes, little-endian, and compare them with
 * the last 8 bytes of the hash. A 4-byte target is widened through its difficulty.
 */
export class Target {
	/** @param {string} hex the job's `target` */
	constructor(hex) {
		const bytes = fromHex(hex);
		if (bytes.length !== 4 && bytes.length !== 8) {
			throw new RangeError('A target has 4 or 8 bytes');
		}
		let value = 0n;
		for (let i = bytes.length - 1; i >= 0; i--) {
			value = (value << 8n) | BigInt(bytes[i]);
		}
		if (value === 0n) {
			throw new RangeError('A target of zero cannot be met');
		}
		if (bytes.length === 4) {
			value = 0xffffffffffffffffn / (0xffffffffn / value);
		}
		/** @readonly */
		this.value = value;
	}

	/** @param {Uint8Array} hash 32 bytes */
	isMetBy(hash) {
		return new DataView(hash.buffer, hash.byteOffset + 24, 8).getBigUint64(0, true) < this.value;
	}
}
