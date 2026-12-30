import { ConsentDialog } from './ConsentDialog.js';
import { Governor } from './Governor.js';
import { Indicator } from './Indicator.js';
import { checkOptions } from './options.js';

const REFUSED = 'monero-miner-refused';
const REFUSAL_DAYS = 180;
/** Nonces a worker is given at a time: a few seconds of work. */
const PORTION = 64;

/**
 * Mines while the visitor of a page agrees to it. Asking is all a site can do; there is no way to start without the
 * visitor's click in the dialog. Agreement lasts until the visitor stops it or leaves the page.
 *
 * Work comes from the site's gateway (`GatewayClient`), or from another source that `connect` gives: an `EventTarget` with
 * `open()`, `close()` and `submit(share)`. It is asked for after agreement. It sends `job` events, whose `detail` is
 * `{ id, algo, blob, target, seed, nonceStart, nonceEnd }` (hex, and a range of nonces whose end is not part of it), and may
 * send `pause` `{ reason }` until the next job, `result`, and `close` `{ reason }` when it ends by itself.
 *
 * Events, with `detail`: `state` `{ state, reason, cause }`, `hashrate` `{ rate }`, `share` (what was given to the source),
 * `result` `{ nonce, outcome }`, what became of a share (src/Browser/ShareOutcome.php). `cause` says more about the reason `connection`; it is for the site's developer.
 * States: `idle`, `asking`, `starting`, `running`, `paused`, `failed`.
 */
export class Miner extends EventTarget {
	#options;
	#governor;
	#state = 'idle';
	#reason;
	#asking;
	#refused = false;
	#indicator;
	#source;
	#abort;
	#workers = new Set();
	#job;
	/** Why the source has no work now. */
	#idle;
	#next = 0;
	#hashes = 0;

	/**
	 * @param {object} options
	 * @param {string} options.site name of the site, as visitors know it
	 * @param {{name: string, percent: number}[]} options.recipients everyone who receives the money
	 * @param {string} [options.gatewayUrl] the site's gateway, `wss://…`
	 * @param {string} [options.ticketUrl] where the page gets its ticket for the gateway
	 * @param {() => EventTarget} [options.connect] another source of jobs, in the place of these two
	 * @param {boolean} [options.recorded] whether the work is recorded in the visitor's account
	 * @param {string} [options.policyUrl] the site's privacy policy
	 * @param {{threads?: number, load?: number}} [options.maximum] the most a visitor can choose
	 * @param {'bottom-right'|'bottom-left'|'top-right'|'top-left'} [options.position] of the indicator
	 * @param {Record<string, string>} [options.texts] translations, see texts.js
	 * @param {string} [options.lang] default: the page's
	 */
	constructor(options) {
		super();
		this.#options = checkOptions(options);
		this.#governor = new Governor(this.#options.maximum);
	}

	/** Why mining is not offered on this device: `phone`, `browser`, or null when it is. */
	static get unavailable() {
		return Governor.unavailable;
	}

	get state() {
		return this.#state;
	}

	/** Why it is paused or has failed. */
	get reason() {
		return this.#reason;
	}

	/** Whether the visitor refused within the last 180 days. */
	get isRefused() {
		try {
			const at = Number(localStorage.getItem(REFUSED));
			return this.#refused || (at > 0 && Date.now() - at < REFUSAL_DAYS * 86_400_000);
		} catch {
			return this.#refused;
		}
	}

	/** Lowers the most a visitor can choose, also while it runs. It cannot be raised. */
	lowerMaximum(maximum) {
		this.#governor.lowerMaximum(maximum);
	}

	/**
	 * Asks the visitor, and starts when they agree. After a refusal the question comes only when the visitor asks for
	 * it: give the event of their click on the site's own button.
	 *
	 * @param {Event} [event]
	 * @returns {Promise<boolean>} whether it was started
	 */
	requestConsent(event) {
		if (['starting', 'running', 'paused'].includes(this.#state)) {
			return Promise.resolve(true);
		}
		if (Miner.unavailable || (this.isRefused && !(event instanceof Event && event.isTrusted && event.type === 'click'))) {
			return Promise.resolve(false);
		}
		return this.#asking ??= this.#ask().finally(() => {
			this.#asking = undefined;
		});
	}

	/** Stops, lets go of the memory and closes the connection. */
	stop() {
		if (this.#abort) {
			this.#end();
		}
		if (this.#indicator) {
			this.#indicator.hide();
			this.#indicator = undefined;
			this.#become('idle');
		}
	}

	async #ask() {
		this.stop();
		this.#become('asking');
		const agreed = await new ConsentDialog(this.#options, this.#governor).ask();
		this.#remember(!agreed);
		if (agreed) {
			this.#start();
		} else {
			this.#become('idle');
		}
		return agreed;
	}

	#remember(refused) {
		this.#refused = refused;
		try {
			if (refused) {
				localStorage.setItem(REFUSED, String(Date.now()));
			} else {
				localStorage.removeItem(REFUSED);
			}
		} catch {
			// Without storage it is remembered for as long as the page is open.
		}
	}

	#start() {
		const { signal } = this.#abort = new AbortController();
		const indicator = this.#indicator = new Indicator(this.#options, this.#governor);
		indicator.addEventListener('stop', () => this.stop());
		indicator.addEventListener('lost', () => this.stop());
		indicator.addEventListener('covered', () => {
			this.#governor.covered = true;
		});
		indicator.addEventListener('seen', () => {
			this.#governor.covered = false;
		});
		indicator.show();
		addEventListener('pagehide', () => this.stop(), { signal });
		this.#become('starting');

		this.#governor.watch().then(() => {
			if (signal.aborted) {
				return;
			}
			this.#governor.addEventListener('change', () => this.#arrange(), { signal });
			const measured = { at: performance.now() };
			const timer = setInterval(() => {
				const now = performance.now();
				const rate = this.#hashes / (now - measured.at) * 1000;
				this.#hashes = 0;
				measured.at = now;
				if (this.#state === 'running') {
					indicator.rate = rate;
					this.dispatchEvent(new CustomEvent('hashrate', { detail: { rate } }));
				}
			}, 2000);
			signal.addEventListener('abort', () => clearInterval(timer));
			try {
				const source = this.#source = this.#options.connect();
				source.addEventListener('job', ({ detail }) => this.#take(detail), { signal });
				source.addEventListener('pause', ({ detail }) => {
					this.#idle = detail.reason;
					this.#arrange();
				}, { signal });
				source.addEventListener('result', ({ detail }) => this.dispatchEvent(new CustomEvent('result', { detail })), { signal });
				source.addEventListener('close', ({ detail }) => this.#fail('connection', detail?.reason), { signal });
				source.open();
			} catch {
				this.#fail('connection');
				return;
			}
			this.#arrange();
		});
	}

	#take(job) {
		// A pool that only changes the target sends the same work again. Begun from the start, its shares would be repeats.
		if (!this.#job || ['algo', 'blob', 'seed', 'nonceStart', 'nonceEnd'].some((name) => job[name] !== this.#job[name])) {
			this.#next = job.nonceStart;
		}
		this.#job = job;
		this.#idle = undefined;
		this.#workers.forEach((worker) => worker.postMessage({ type: 'job', job }));
		this.#arrange();
	}

	/** Brings the workers and the state in line with the limits and the reasons to pause. */
	#arrange() {
		if (!this.#abort) {
			return;
		}
		const reason = this.#governor.reasons[0] ?? this.#idle;
		const { threads, load } = this.#governor.limits;
		if (!reason && this.#job) {
			while (this.#workers.size < threads && this.#abort) {
				this.#hire();
			}
		}
		for (const worker of [...this.#workers].slice(threads)) {
			worker.terminate();
			this.#workers.delete(worker);
		}
		this.#workers.forEach((worker) => worker.postMessage({ type: 'pace', load, paused: Boolean(reason) }));
		if (!this.#abort) {
			return;
		}
		if (reason) {
			this.#become('paused', reason);
		} else if (this.#state === 'paused') {
			this.#become(this.#workers.size ? 'running' : 'starting');
		}
	}

	#hire() {
		let worker;
		try {
			worker = new Worker(new URL('worker.js', import.meta.url), { type: 'module', name: 'monero-miner' });
		} catch {
			this.#fail('worker');
			return;
		}
		this.#workers.add(worker);
		worker.onerror = (event) => {
			event.preventDefault();
			this.#fail('worker');
		};
		worker.onmessage = ({ data }) => this.#hear(worker, data);
		worker.postMessage({ type: 'job', job: this.#job });
	}

	#hear(worker, data) {
		if (!this.#workers.has(worker)) {
			return;
		}
		switch (data.type) {
			case 'want':
				if (data.job === this.#job.id) {
					const start = this.#next;
					const count = Math.min(PORTION, this.#job.nonceEnd - start);
					if (count > 0) {
						this.#next += count;
						worker.postMessage({ type: 'portion', job: data.job, start, count });
					}
				}
				break;
			case 'hashes':
				this.#hashes += data.count;
				if (this.#state === 'starting') {
					this.#become('running');
				}
				break;
			case 'share':
				this.#source.submit(data.share);
				this.dispatchEvent(new CustomEvent('share', { detail: data.share }));
				break;
			case 'failed':
				this.#fail(data.reason);
				break;
		}
	}

	/** Ends for good and says why. Nothing is tried again. */
	#fail(reason, cause) {
		if (this.#abort) {
			this.#end();
			this.#indicator.update('failed', reason);
			this.#become('failed', reason, cause);
		}
	}

	#end() {
		const source = this.#source;
		this.#abort.abort();
		this.#abort = this.#source = this.#job = this.#idle = undefined;
		this.#workers.forEach((worker) => worker.terminate());
		this.#workers.clear();
		this.#hashes = 0;
		this.#governor.unwatch();
		source?.close();
	}

	#become(state, reason, cause) {
		if (state === this.#state && reason === this.#reason) {
			return;
		}
		this.#state = state;
		this.#reason = reason;
		if (this.#abort) {
			this.#indicator.update(state, reason);
		}
		this.dispatchEvent(new CustomEvent('state', { detail: { state, reason, cause } }));
	}
}
