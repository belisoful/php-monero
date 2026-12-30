import { computesRight } from './selfCheck.js';

/** The engines a page may use, in order of preference. A job's `algo` decides which one computes it. */
export class EngineRegistry {
	#engines = [];

	/** @param {...typeof import('./Engine.js').Engine} engines */
	constructor(...engines) {
		engines.forEach((engine) => this.add(engine));
	}

	/** @param {typeof import('./Engine.js').Engine} engine */
	add(engine) {
		if (!engine.id || !engine.algorithms.length) {
			throw new TypeError('An engine needs an id and at least one algorithm');
		}
		if (this.#engines.some(({ id }) => id === engine.id)) {
			throw new RangeError(`There already is an engine ${engine.id}`);
		}
		this.#engines.push(engine);
		return this;
	}

	/** Every algorithm at least one engine computes, for the login's `algo` list. */
	get algorithms() {
		return [...new Set(this.#engines.flatMap(({ algorithms }) => algorithms))];
	}

	/** Every engine for an algorithm, the preferred one first. @param {string} algorithm */
	find(algorithm) {
		return this.#engines.filter(({ algorithms }) => algorithms.includes(algorithm));
	}

	/** @param {string} algorithm @returns {import('./Engine.js').Engine} not started yet */
	create(algorithm) {
		const [engine] = this.find(algorithm);
		if (!engine) {
			throw new RangeError(`No engine computes ${algorithm}`);
		}
		return new engine(algorithm);
	}

	/**
	 * Starts the preferred engine that computes right in this browser. One that computes wrong is passed over. One that
	 * does not load is not: a blocker may have stopped it, and that is not got around.
	 *
	 * @param {string} algorithm
	 * @returns {Promise<import('./Engine.js').Engine>} started, still without the key of a job
	 */
	async open(algorithm) {
		const engines = this.find(algorithm);
		if (!engines.length) {
			throw Object.assign(new RangeError(`No engine computes ${algorithm}`), { reason: 'algorithm' });
		}
		for (const type of engines) {
			const engine = new type(algorithm);
			await engine.start();
			if (computesRight(engine)) {
				return engine;
			}
			engine.close();
		}
		throw Object.assign(new Error(`Every engine computes ${algorithm} wrong here`), { reason: 'wrong' });
	}
}
