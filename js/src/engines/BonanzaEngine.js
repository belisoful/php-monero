import { Engine } from '../Engine.js';

const FLAG_V2 = 128;
const MAX_INPUT = 1024;

/** Whether the browser accepts one relaxed SIMD opcode that takes `arity` vectors and gives one. */
function accepts(opcode, arity) {
	const v128 = 0x7b;
	const code = [0, ...Array.from({ length: arity }, (_, i) => [0x20, i]).flat(), 0xfd, ...opcode, 0x0b];
	return WebAssembly.validate(new Uint8Array([
		0, 0x61, 0x73, 0x6d, 1, 0, 0, 0,
		1, arity + 5, 1, 0x60, arity, ...Array(arity).fill(v128), 1, v128,
		3, 2, 1, 0,
		10, code.length + 2, 1, code.length, ...code,
	]));
}

/**
 * Whether the processor is an x86. A swizzle index past the vector is masked there and gives zero on ARM, which
 * is the one difference a page can see.
 */
function isX86() {
	const code = [
		0, 0xfd, 0x0c, ...Array.from({ length: 16 }, (_, i) => 10 + i), 0xfd, 0x0c, ...Array(16).fill(0x11),
		0xfd, 0x80, 0x02, 0xfd, 0x16, 0, 0x0b,
	];
	try {
		const module = new WebAssembly.Module(new Uint8Array([
			0, 0x61, 0x73, 0x6d, 1, 0, 0, 0,
			1, 5, 1, 0x60, 0, 1, 0x7f,
			3, 2, 1, 0,
			7, 5, 1, 1, 0x66, 0, 0,
			10, code.length + 2, 1, code.length, ...code,
		]));
		return new WebAssembly.Instance(module).exports.f() === 11;
	} catch {
		return false;
	}
}

/**
 * `aa022/RandomX-bonanza`, its build without threads, in light mode. RandomX v1 runs in its compiler; v2 only in
 * its interpreter, which is correct and slow.
 */
export class BonanzaEngine extends Engine {
	static id = 'randomx-bonanza';
	static algorithms = ['rx/0', 'rx/2'];

	#module;
	#cache = 0;
	#vm = 0;
	#input = 0;
	#output = 0;

	async start() {
		if (this.#module) {
			return;
		}
		const base = new URL('../../vendor/randomx-bonanza/', import.meta.url);
		const { default: create } = await import('../../vendor/randomx-bonanza/randomx_st.js');
		const module = await create({ locateFile: (name) => new URL(name, base).href });
		module._rxjit_set_max_memory_pages(65536);
		// The settings the project's own worker runs with: 1 relaxed SIMD, 2 with fused multiply-add, 4 inline rounding.
		const relaxed = accepts([0x80, 0x02], 2);
		module._rxjit_set_use_threaded_interp(1);
		module._rxjit_set_regs_in_memory(1);
		module._rxjit_set_split_inner_dispatch(1);
		module._rxjit_set_feature(4 | (relaxed ? 1 : 0) | (relaxed && accepts([0x87, 0x02], 3) ? 2 : 0));
		module._rxjit_set_profile(isX86() ? 1 : 0);
		module._rxSetJitEnabled(1);
		this.#input = module._malloc(MAX_INPUT);
		this.#output = module._malloc(32);
		this.#module = module;
	}

	setKey(key) {
		const module = this.#module;
		if (!module) {
			throw new Error('The engine is not started');
		}
		if (key.length > MAX_INPUT) {
			throw new RangeError('The key is too long');
		}
		this.#cache ||= module._randomx_alloc_cache(0);
		if (!this.#cache) {
			throw new Error('No memory for the RandomX cache');
		}
		module.HEAPU8.set(key, this.#input);
		module._randomx_init_cache(this.#cache, this.#input, key.length);
		if (this.#vm) {
			module._randomx_vm_set_cache(this.#vm, this.#cache);
			return;
		}
		this.#vm = module._randomx_create_vm(this.algorithm === 'rx/2' ? FLAG_V2 : 0, this.#cache, 0);
		if (!this.#vm) {
			throw new Error('No memory for the RandomX machine');
		}
	}

	hash(input) {
		if (!this.#vm) {
			throw new Error('The engine has no key');
		}
		if (input.length > MAX_INPUT) {
			throw new RangeError('The input is too long');
		}
		const module = this.#module;
		module.HEAPU8.set(input, this.#input);
		module._randomx_calculate_hash(this.#vm, this.#input, input.length, this.#output);
		return module.HEAPU8.slice(this.#output, this.#output + 32);
	}

	/** RandomX programs run by the compiler so far, eight a hash. Zero means the interpreter did the work. */
	get compiledPrograms() {
		return this.#module ? this.#module._rxjit_stat_light_runs() >>> 0 : 0;
	}

	get memoryBytes() {
		return this.#module ? this.#module.wasmMemory.buffer.byteLength : 0;
	}

	close() {
		this.#module = undefined;
		this.#cache = this.#vm = this.#input = this.#output = 0;
	}
}
