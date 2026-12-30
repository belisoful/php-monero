/** The version of the messages, as in src/Browser/Message/Hello.php. */
const VERSION = 1;
/** Seconds before each new attempt, give or take half, so that not every browser comes back at once. */
const DELAYS = [2, 4, 8, 16, 32, 60, 60, 60];
/** A connection that lasted this long starts the delays anew. In milliseconds. */
const STEADY = 60_000;
/** The time a ticket, the connection and the first answer may take together. */
const PATIENCE = 20_000;
/** Longer than any message of the gateway. */
const MAX_LENGTH = 4096;

const isHex = (value, least, most) => typeof value === 'string' && value.length % 2 === 0 && value.length >= least * 2 && value.length <= most * 2
	&& /^[0-9a-f]+$/.test(value);
const isNonce = (value, most = 0xffffffff) => Number.isInteger(value) && value >= 0 && value <= most;
const isId = (value) => typeof value === 'string' && value !== '';
const FORMS = {
	job: (data) => isId(data.id) && isId(data.algo) && isHex(data.blob, 43, 512) && (isHex(data.target, 4, 4) || isHex(data.target, 8, 8))
		&& !/^0+$/.test(data.target) && isHex(data.seed, 32, 32) && isNonce(data.nonceStart) && isNonce(data.nonceEnd, 2 ** 32) && data.nonceStart < data.nonceEnd,
	pause: (data) => ['no-pool', 'full'].includes(data.reason),
	result: (data) => isId(data.job) && isNonce(data.nonce) && isId(data.outcome),
	error: (data) => isId(data.reason),
};

/** @returns {object|null} the message, or null when it is none of the gateway's */
function read(text) {
	try {
		const data = typeof text === 'string' && text.length <= MAX_LENGTH ? JSON.parse(text) : null;
		return data && Object.hasOwn(FORMS, data.type) && FORMS[data.type](data) ? data : null;
	} catch {
		return null;
	}
}

/**
 * The miner's connection to the site's gateway: it gets a ticket from the site, shows it to the gateway, takes jobs and
 * hands in shares.
 *
 * A first connection that fails is not tried again: a blocker may have stopped it, and nothing here gets around one. One
 * that worked and was lost is tried again, more and more slowly, for about four minutes. When the gateway ends it on
 * purpose, it stays ended.
 *
 * Events, with `detail`: `job`, as `Miner` takes it; `pause` `{ reason }` until the next job, `no-pool`, `full` or
 * `reconnecting`; `result` `{ nonce, outcome }`; `close` `{ reason }` when it ends for good by itself, with
 * `connection`, `ticket`, `protocol` or a reason of the gateway (src/Browser/CloseReason.php).
 */
export class GatewayClient extends EventTarget {
	#gatewayUrl;
	#ticketUrl;
	#abort;
	#socket;
	#timer;
	#tries = 0;
	#hasWorked = false;
	#answeredAt;
	/** The last two jobs of this connection, under the names the miner knows them by. */
	#jobs = new Map();
	#lastName = 0;

	/**
	 * @param {object} options as `MinerConfig` in PHP gives them
	 * @param {string} options.gatewayUrl `wss://…`; without TLS only on this machine
	 * @param {string} options.ticketUrl answers a POST request with a ticket, on the site itself
	 */
	constructor({ gatewayUrl, ticketUrl }) {
		super();
		const { protocol, hostname, username, password } = new URL(gatewayUrl);
		if (username || password || (protocol !== 'wss:' && !(protocol === 'ws:' && /^(?:(?:.+\.)?localhost|127\.0\.0\.1|\[::1\])$/.test(hostname)))) {
			throw new TypeError('The address of the gateway begins with wss:// and holds no login');
		}
		if (typeof ticketUrl !== 'string' || new URL(ticketUrl, document.baseURI).origin !== location.origin) {
			throw new TypeError('Tickets come from the site itself');
		}
		this.#gatewayUrl = gatewayUrl;
		this.#ticketUrl = ticketUrl;
	}

	open() {
		if (!this.#abort && !this.#timer) {
			this.#connect();
		}
	}

	/** Ends it, without an event. */
	close() {
		this.#drop();
		clearTimeout(this.#timer);
		this.#timer = undefined;
		this.#hasWorked = false;
		this.#tries = 0;
	}

	/** Hands in a share. One that comes too late for its connection is left out: the gateway would take it for a false one. */
	submit({ job, nonce, result, hash }) {
		const id = this.#jobs.get(job);
		if (id !== undefined && this.#socket?.readyState === WebSocket.OPEN) {
			this.#socket.send(JSON.stringify({ type: 'share', job: id, nonce, result, hash }));
		}
	}

	async #connect() {
		const { signal } = this.#abort = new AbortController();
		const patience = setTimeout(() => this.#lose('connection'), PATIENCE);
		signal.addEventListener('abort', () => clearTimeout(patience));
		let ticket;
		try {
			const response = await fetch(this.#ticketUrl, {
				method: 'POST', mode: 'same-origin', credentials: 'same-origin', cache: 'no-store', redirect: 'error', signal,
			});
			ticket = response.ok ? (await response.text()).trim() : null;
			if (signal.aborted) {
				return;
			}
			if (response.status === 429 || response.status >= 500) {
				this.#lose('ticket');
				return;
			}
		} catch {
			if (!signal.aborted) {
				this.#lose('ticket');
			}
			return;
		}
		if (!ticket || !/^[\w.-]{1,1024}$/.test(ticket)) {
			this.#end('ticket');
			return;
		}
		let socket;
		try {
			socket = this.#socket = new WebSocket(this.#gatewayUrl);
		} catch {
			this.#lose('connection');
			return;
		}
		signal.addEventListener('abort', () => socket.close());
		socket.addEventListener('open', () => socket.send(JSON.stringify({ type: 'hello', version: VERSION, ticket })), { signal });
		socket.addEventListener('close', () => this.#lose('connection'), { signal });
		socket.addEventListener('message', ({ data }) => {
			// The first answer has come.
			clearTimeout(patience);
			this.#hear(read(data));
		}, { signal });
	}

	#hear(message) {
		if (message?.type === 'job' || message?.type === 'pause') {
			this.#hasWorked = true;
			this.#answeredAt ??= performance.now();
		}
		switch (message?.type) {
			case 'job': {
				const { id, algo, blob, target, seed, nonceStart, nonceEnd } = message;
				// Named anew: a pool or another connection may use an id again for other work.
				const name = String(++this.#lastName);
				this.#jobs.set(name, id);
				if (this.#jobs.size > 2) {
					this.#jobs.delete(this.#jobs.keys().next().value);
				}
				this.#tell('job', { id: name, algo, blob, target, seed, nonceStart, nonceEnd });
				break;
			}
			case 'pause':
				this.#tell('pause', { reason: message.reason });
				break;
			case 'result':
				this.#tell('result', { nonce: message.nonce, outcome: message.outcome });
				break;
			case 'error':
				if (message.reason === 'ended') {
					this.#lose('ended');
				} else {
					this.#end(message.reason);
				}
				break;
			default:
				this.#end('protocol');
		}
	}

	/** The connection is gone, by nobody's decision. */
	#lose(cause) {
		if (this.#answeredAt !== undefined && performance.now() - this.#answeredAt >= STEADY) {
			this.#tries = 0;
		}
		if (!this.#hasWorked || this.#tries >= DELAYS.length) {
			this.#end(cause);
			return;
		}
		this.#drop();
		this.#timer = setTimeout(() => {
			this.#timer = undefined;
			this.#connect();
		}, DELAYS[this.#tries++] * 1000 * (0.5 + Math.random()));
		this.#tell('pause', { reason: 'reconnecting' });
	}

	#end(reason) {
		this.close();
		this.#tell('close', { reason });
	}

	#drop() {
		this.#abort?.abort();
		this.#abort = this.#socket = this.#answeredAt = undefined;
		this.#jobs.clear();
	}

	#tell(type, detail) {
		this.dispatchEvent(new CustomEvent(type, { detail }));
	}
}
