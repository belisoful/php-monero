import { Engine } from '../Engine.js';

/** `l1mey112/randomx.js`: light mode, RandomX v1 only. */
export class RandomXJsEngine extends Engine {
	static id = 'randomx.js';
	static algorithms = ['rx/0'];

	#library;
	#cache;
	#vm;

	async start() {
		this.#library ??= await import('../../vendor/randomx.js/index.js');
	}

	setKey(key) {
		if (!this.#library) {
			throw new Error('The engine is not started');
		}
		// A new cache each time: given one to use again, the library asks for SharedArrayBuffer, which only a
		// cross-origin isolated page has. The old one is let go first, since each takes 256 MiB.
		this.#vm = this.#cache = undefined;
		this.#cache = this.#library.randomx_init_cache(key);
		this.#vm = this.#library.randomx_create_vm(this.#cache);
	}

	hash(input) {
		if (!this.#vm) {
			throw new Error('The engine has no key');
		}
		return this.#vm.calculate_hash(input).slice();
	}

	get memoryBytes() {
		return this.#cache ? this.#cache.handle.memory.buffer.byteLength : 0;
	}

	close() {
		this.#vm = this.#cache = this.#library = undefined;
	}
}
