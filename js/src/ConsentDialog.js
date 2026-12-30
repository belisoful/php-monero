import { MEMORY_PER_THREAD } from './Governor.js';
import { controls, element, host } from './ui.js';
import { fill } from './texts.js';

/** Both buttons rest for a moment, so that a click meant for the page does not answer the question. */
const REST = 500;

/** Asks the visitor. Only a real click, tap or key press on its button agrees; a script's click does not. */
export class ConsentDialog {
	#options;
	#governor;

	/**
	 * @param {ReturnType<typeof import('./options.js').checkOptions>} options
	 * @param {import('./Governor.js').Governor} governor
	 */
	constructor(options, governor) {
		this.#options = options;
		this.#governor = governor;
	}

	/** @returns {Promise<boolean>} whether the visitor agreed. Closing it in any way is a no. */
	ask() {
		const { texts, site, recipients, recorded, policyUrl, lang } = this.#options;
		const governor = this.#governor;
		const percent = new Intl.NumberFormat(lang, { style: 'percent' });
		const names = new Intl.ListFormat(lang).format(recipients.map((one) => `${one.name} (${percent.format(one.percent / 100)})`));
		const say = (name, values = {}) => element('p', { textContent: fill(texts[name], { site, ...values }) });

		const resources = say('resources');
		const update = () => {
			const { threads, load } = governor.limits;
			resources.textContent = fill(texts.resources, {
				threads: String(threads),
				cores: String(governor.cores),
				load: percent.format(load / 100),
				memory: new Intl.NumberFormat(lang, { style: 'unit', unit: 'megabyte' }).format(threads * MEMORY_PER_THREAD),
			});
		};
		update();

		const title = element('h2', { id: 'title', tabIndex: -1, textContent: fill(texts.title, { site }) });
		const refuse = element('button', { type: 'button', textContent: texts.refuse, disabled: true });
		const agree = element('button', { type: 'button', textContent: texts.agree, disabled: true });
		const dialog = element('dialog', { className: 'box' },
			title, say('what'), say('recipients', { recipients: names }), resources, controls(governor, texts, percent),
			say('cost'), say('voluntary'), say('ending'),
			say(typeof navigator.getBattery === 'function' ? 'battery' : 'noBattery'));
		if (recorded) {
			dialog.append(say('recorded'));
		}
		if (policyUrl) {
			dialog.append(element('p', {}, element('a', { href: policyUrl, target: '_blank', rel: 'noopener', textContent: texts.policy })));
		}
		dialog.append(element('div', { className: 'actions' }, refuse, agree));
		dialog.setAttribute('aria-labelledby', 'title');

		const node = host('dialog', lang);
		node.shadowRoot.append(dialog);
		return new Promise((resolve) => {
			let agreed = false;
			governor.addEventListener('change', update);
			const rest = setTimeout(() => {
				refuse.disabled = agree.disabled = false;
			}, REST);
			refuse.addEventListener('click', () => dialog.close());
			agree.addEventListener('click', (event) => {
				if (event.isTrusted) {
					agreed = true;
					dialog.close();
				}
			});
			dialog.addEventListener('close', () => {
				clearTimeout(rest);
				governor.removeEventListener('change', update);
				node.remove();
				resolve(agreed);
			});
			document.body.append(node);
			dialog.showModal();
			title.focus();
		});
	}
}
