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
}
