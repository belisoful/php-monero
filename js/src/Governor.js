/** WebAssembly memory of one worker, in MiB: the larger of the two engines. */
export const MEMORY_PER_THREAD = 308;

const isWhole = (value, least, most) => Number.isInteger(value) && value >= least && value <= most;

/**
 * How much may be used, and when to pause. The visitor chooses within a maximum; the site can lower the maximum
 * and never raise it.
 *
 * Events: `change` when a pause begins or ends, or the limits change.
 */
export class Governor extends EventTarget {
	#maximum;
	#limits;
	#battery;
	#abort;
	#covered = false;

	/** @param {{threads?: number, load?: number}} [maximum] the site's */
	constructor(maximum = {}) {
		super();
		/** Processor cores the browser tells of. @readonly */
		this.cores = navigator.hardwareConcurrency || 1;
		let threads = Math.max(1, this.cores - 1);
		if (navigator.deviceMemory) {
			// At most a quarter of the memory. Browsers name no more than 8 GiB, or 32 in newer ones.
			threads = Math.min(threads, Math.max(1, Math.floor(navigator.deviceMemory * 1024 / 4 / MEMORY_PER_THREAD)));
		}
		this.#maximum = { threads, load: 100 };
		this.#limits = { threads: Math.max(1, Math.floor(this.cores / 4)), load: 50 };
		this.lowerMaximum(maximum);
	}

	/** Why this device is not used at all, or null. */
	static get unavailable() {
		const agent = navigator.userAgent;
		if (navigator.userAgentData?.mobile || /Android|iPhone|iPad|iPod|Mobile/i.test(agent)
			|| (/Macintosh/.test(agent) && navigator.maxTouchPoints > 1)) {
			return 'phone';
		}
		if (typeof WebAssembly !== 'object' || typeof Worker !== 'function') {
			return 'browser';
		}
		return null;
	}

	/** @returns {{threads: number, load: number}} load in percent */
	get maximum() {
		return { ...this.#maximum };
	}

	/** @returns {{threads: number, load: number}} */
	get limits() {
		return { ...this.#limits };
	}

	/** Lowers the maximum. A value above the present one changes nothing. */
	lowerMaximum({ threads = this.#maximum.threads, load = this.#maximum.load } = {}) {
		if (!isWhole(threads, 1, Infinity) || !isWhole(load, 1, 100)) {
			throw new RangeError('A maximum has at least one thread and a load of 1 to 100 percent');
		}
		this.#maximum = { threads: Math.min(threads, this.#maximum.threads), load: Math.min(load, this.#maximum.load) };
		this.choose(this.#limits);
	}

	/** The visitor's choice, kept under the maximum. For the package's own controls. */
	choose({ threads = this.#limits.threads, load = this.#limits.load }) {
		if (!isWhole(threads, 1, Infinity) || !isWhole(load, 1, 100)) {
			throw new RangeError('Not a choice of threads and load');
		}
		this.#limits = { threads: Math.min(threads, this.#maximum.threads), load: Math.min(load, this.#maximum.load) };
		this.#changed();
	}

	/** Set while the indicator cannot be seen. */
	set covered(value) {
		if (value !== this.#covered) {
			this.#covered = value;
			this.#changed();
		}
	}

	/** Every reason to pause now: `hidden`, `battery`, `dataSaver`, `indicator`. */
	get reasons() {
		const reasons = [];
		if (document.visibilityState !== 'visible') {
			reasons.push('hidden');
		}
		if (this.#battery && !this.#battery.charging) {
			reasons.push('battery');
		}
		if (navigator.connection?.saveData) {
			reasons.push('dataSaver');
		}
		if (this.#covered) {
			reasons.push('indicator');
		}
		return reasons;
	}

	/** Begins to watch the device. Resolves once the battery is known, where the browser tells of it. */
	async watch() {
		this.unwatch();
		const { signal } = this.#abort = new AbortController();
		const changed = () => this.#changed();
		document.addEventListener('visibilitychange', changed, { signal });
		navigator.connection?.addEventListener?.('change', changed, { signal });
		try {
			const battery = await navigator.getBattery?.();
			if (battery && !signal.aborted) {
				this.#battery = battery;
				battery.addEventListener('chargingchange', changed, { signal });
			}
		} catch {
			// A page may be refused the battery's state. Then it is not known.
		}
	}

	unwatch() {
		this.#abort?.abort();
		this.#battery = undefined;
		this.#covered = false;
	}

	#changed() {
		this.dispatchEvent(new Event('change'));
	}
}
