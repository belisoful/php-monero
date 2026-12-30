/** Makes an element. Text is always set as text, never as markup. */
export function element(name, properties = {}, ...children) {
	const node = Object.assign(document.createElement(name), properties);
	node.append(...children);
	return node;
}

const CSS = `
	:host { color-scheme: light dark; --ink: #1a1a1a; --paper: #fff; --line: #767676; --quiet: #4d4d4d; }
	@media (prefers-color-scheme: dark) { :host { --ink: #f2f2f2; --paper: #202124; --line: #9a9a9a; --quiet: #c4c4c4; } }
	* { box-sizing: border-box; }
	.box { font: 16px/1.5 system-ui, -apple-system, "Segoe UI", sans-serif; color: var(--ink); background: var(--paper);
		border: 1px solid var(--line); border-radius: 8px; text-align: start; }
	dialog.box { width: min(36rem, calc(100vw - 2rem)); max-height: calc(100vh - 2rem); overflow: auto; padding: 1.5rem; }
	dialog::backdrop { background: rgb(0 0 0 / .5); }
	h2 { margin: 0 0 .75rem; font-size: 1.25rem; line-height: 1.3; outline: none; }
	p { margin: 0 0 .75rem; }
	a { color: inherit; }
	.controls { margin: 0 0 .75rem; }
	.controls label { display: grid; grid-template-columns: 9.5rem 1fr 3.5rem; gap: .75rem; align-items: center; min-height: 2rem; }
	.controls input { width: 100%; margin: 0; accent-color: var(--ink); }
	.controls output { text-align: end; font-variant-numeric: tabular-nums; }
	@media (max-width: 30rem) { dialog.box { padding: 1rem; }
		dialog .controls label { grid-template-columns: 1fr auto; margin-bottom: .5rem; } dialog .controls input { grid-row: 2; grid-column: 1 / -1; } }
	.actions { display: flex; flex-wrap: wrap; gap: .75rem; margin-top: 1.25rem; }
	button { font: inherit; font-weight: 600; color: var(--ink); background: var(--paper); border: 2px solid var(--ink);
		border-radius: 6px; padding: .5rem 1rem; min-height: 44px; cursor: pointer; }
	.actions button { flex: 1 1 10rem; }
	button:disabled { opacity: .6; cursor: default; }
	button:hover:enabled { text-decoration: underline; }
	:focus-visible { outline: 3px solid Highlight; outline-offset: 2px; }
	.notice { padding: .75rem 1rem; box-shadow: 0 2px 12px rgb(0 0 0 / .25); font-size: 14px; }
	.notice .row { display: flex; gap: 1rem; align-items: center; justify-content: space-between; }
	.notice p { margin: 0; overflow-wrap: anywhere; }
	.notice .rate { color: var(--quiet); font-variant-numeric: tabular-nums; }
	.notice button { flex: none; }
	details { margin-top: .5rem; }
	summary { cursor: pointer; min-height: 24px; }
	details .controls { margin: .5rem 0 0; }
	.notice .controls label { grid-template-columns: 7.5rem 1fr 3rem; }
`;

let sheet;

/** An element of the page with a shadow root in the package's style, so that the site's style does not reach in. */
export function host(name, lang) {
	if (!sheet) {
		// A constructed sheet works under a content security policy that forbids inline styles. Made only here, since
		// the package is also loaded in workers and in Node, which have none.
		sheet = new CSSStyleSheet();
		sheet.replaceSync(CSS);
	}
	const node = element('div', { lang });
	node.dataset.moneroMiner = name;
	node.attachShadow({ mode: 'open' }).adoptedStyleSheets = [sheet];
	return node;
}

/**
 * The two sliders.
 *
 * @param {import('./Governor.js').Governor} governor
 * @param {Record<string, string>} texts
 * @param {Intl.NumberFormat} percent
 */
export function controls(governor, texts, percent) {
	const slider = (name, max, step, show) => {
		const output = element('output');
		const input = element('input', { type: 'range', min: String(step), max: String(max), step: String(step), name });
		const update = () => {
			input.value = String(governor.limits[name]);
			output.value = show(governor.limits[name]);
		};
		input.addEventListener('input', () => {
			governor.choose({ [name]: Number(input.value) });
			update();
		});
		update();
		return element('label', {}, element('span', { textContent: texts[name] }), input, output);
	};
	const { threads, load } = governor.maximum;
	return element('div', { className: 'controls' },
		slider('threads', threads, 1, String),
		slider('load', load, load < 10 ? 1 : 5, (value) => percent.format(value / 100)));
}
