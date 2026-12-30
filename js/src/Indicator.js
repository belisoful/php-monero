import { controls, element, host } from './ui.js';
import { fill } from './texts.js';

const CHECK = 1000;
const PATIENCE = 5000;
const REASONS = {
	hidden: 'reasonHidden', battery: 'reasonBattery', dataSaver: 'reasonDataSaver', indicator: 'reasonIndicator',
	reconnecting: 'reasonReconnecting', 'no-pool': 'reasonNoPool', full: 'reasonFull',
	worker: 'reasonWorker', connection: 'reasonConnection', algorithm: 'reasonAlgorithm', wrong: 'reasonWrong',
};

/**
 * The notice that stays on screen while the miner runs.
 *
 * Events: `stop` when the visitor stops it or closes it; `covered` and `seen` when it cannot be seen and can be
 * again; `lost` when it was removed, or could not be seen for five seconds.
 */
export class Indicator extends EventTarget {
	#options;
	#governor;
	#node;
	#text;
	#rate;
	#button;
	#details;
	#timer;
	#observer;
	#coveredSince = 0;

	/**
	 * @param {ReturnType<typeof import('./options.js').checkOptions>} options
	 * @param {import('./Governor.js').Governor} governor
	 */
	constructor(options, governor) {
		super();
		this.#options = options;
		this.#governor = governor;
	}

	show() {
		const { texts, lang, position } = this.#options;
		const node = this.#node = host('indicator', lang);
		// Set on the element itself and as important, so that no style sheet of the page moves or hides it.
		const [vertical, horizontal] = position.split('-');
		const style = {
			all: 'initial', display: 'block', position: 'fixed', 'z-index': '2147483647', width: 'min(24rem, calc(100vw - 2rem))',
			[vertical]: '1rem', [horizontal]: '1rem', opacity: '1', visibility: 'visible', 'pointer-events': 'auto',
		};
		for (const [name, value] of Object.entries(style)) {
			node.style.setProperty(name, value, 'important');
		}
		this.#text = element('p', { role: 'status' });
		this.#rate = element('p', { className: 'rate' });
		this.#button = element('button', { type: 'button', textContent: texts.stop });
		this.#button.addEventListener('click', () => this.#tell('stop'));
		this.#details = element('details', {}, element('summary', { textContent: texts.settings }),
			controls(this.#governor, texts, new Intl.NumberFormat(lang, { style: 'percent' })));
		node.shadowRoot.append(element('div', { className: 'box notice' },
			element('div', { className: 'row' }, element('div', {}, this.#text, this.#rate), this.#button), this.#details));
		document.body.append(node);

		this.#coveredSince = 0;
		this.#observer = new MutationObserver(() => {
			if (!node.isConnected) {
				this.#tell('lost');
			}
		});
		this.#observer.observe(document, { childList: true, subtree: true });
		this.#timer = setInterval(() => this.#check(), CHECK);
	}

	/** @param {'starting'|'running'|'paused'|'failed'} state @param {string} [reason] */
	update(state, reason) {
		if (!this.#node) {
			return;
		}
		const { texts, site } = this.#options;
		this.#text.textContent = fill(texts[state], { site, reason: texts[REASONS[reason]] ?? '' });
		if (state !== 'running') {
			this.#rate.textContent = '';
		}
		if (state === 'failed') {
			// Nothing runs any more; the notice only says so until it is closed.
			this.#unwatch();
			this.#button.textContent = texts.close;
			this.#details.remove();
		}
	}

	set rate(value) {
		if (this.#node) {
			const rate = new Intl.NumberFormat(this.#options.lang, { maximumFractionDigits: value < 10 ? 1 : 0 }).format(value);
			this.#rate.textContent = fill(this.#options.texts.rate, { rate });
		}
	}

	hide() {
		this.#unwatch();
		this.#node?.remove();
		this.#node = undefined;
	}

	/** Whether the visitor can see the notice and press its button. */
	get isSeen() {
		const node = this.#node;
		if (!node?.isConnected) {
			return false;
		}
		for (let at = node; at instanceof Element; at = at.parentElement) {
			const { opacity, filter, visibility, display } = getComputedStyle(at);
			if (Number(opacity) < 0.9 || /opacity|blur|brightness|contrast/.test(filter) || display === 'none' || (at === node && visibility !== 'visible')) {
				return false;
			}
		}
		const seenAt = (target) => {
			const { left, top, width, height } = target.getBoundingClientRect();
			return width >= 20 && height >= 14 && document.elementFromPoint(left + width / 2, top + height / 2) === node;
		};
		return seenAt(this.#button) && seenAt(this.#text);
	}

	#check() {
		if (document.visibilityState !== 'visible') {
			return;
		}
		if (this.isSeen) {
			if (this.#coveredSince) {
				this.#coveredSince = 0;
				this.#tell('seen');
			}
		} else if (!this.#coveredSince) {
			this.#coveredSince = performance.now();
			this.#tell('covered');
		} else if (performance.now() - this.#coveredSince >= PATIENCE) {
			this.#tell('lost');
		}
	}

	#unwatch() {
		clearInterval(this.#timer);
		this.#observer?.disconnect();
	}

	#tell(event) {
		this.dispatchEvent(new Event(event));
	}
}
