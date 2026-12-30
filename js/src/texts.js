/**
 * What the dialog and the indicator say. A site may translate each text or word it differently. A text of the
 * dialog may not be empty and must keep its placeholders, so that no fact is left out.
 */
export const TEXTS = Object.freeze({
	title: 'Support {site} by mining Monero?',
	what: 'Your browser would do calculations for the cryptocurrency Monero. They earn a very small amount of money.',
	recipients: 'The money goes to: {recipients}. You are not paid.',
	resources: 'It uses {threads} of your {cores} processor cores at {load} load and about {memory} of memory.',
	cost: 'It uses more electricity, which you pay for, and can make your device warm, loud or slow.',
	voluntary: 'This is voluntary. {site} works the same without it.',
	ending: 'It pauses while this tab is hidden. It ends when you press Stop or leave this page.',
	battery: 'It also pauses while your device runs on battery.',
	noBattery: 'This browser does not tell when your device runs on battery, so it would go on then.',
	recorded: 'The work is recorded in your account on {site}.',
	policy: 'Privacy policy',
	threads: 'Processor cores',
	load: 'Load of each core',
	refuse: 'No, thanks',
	agree: 'Start mining',
	starting: 'Mining for {site} is starting',
	running: 'Mining Monero for {site}',
	paused: 'Mining for {site} is paused: {reason}',
	failed: 'Mining for {site} has stopped: {reason}',
	rate: '{rate} hashes a second',
	stop: 'Stop',
	close: 'Close',
	settings: 'Settings',
	reasonHidden: 'the tab is hidden',
	reasonBattery: 'the device runs on battery',
	reasonDataSaver: 'data saver is on',
	reasonIndicator: 'this notice was covered',
	reasonReconnecting: 'the connection was lost and is tried again',
	reasonNoPool: 'there is no work at the moment',
	reasonFull: 'every place is taken',
	reasonWorker: 'the browser or a blocker did not let it run',
	reasonConnection: 'the connection was closed',
	reasonWrong: 'this browser computes wrong results',
	reasonAlgorithm: 'this browser cannot compute what the pool asks for',
});

const placeholders = (text) => (text.match(/\{\w+\}/g) || []).sort();

/** @param {Partial<typeof TEXTS>} [own] @returns {typeof TEXTS} */
export function checkTexts(own = {}) {
	for (const [name, text] of Object.entries(own)) {
		if (!Object.hasOwn(TEXTS, name)) {
			throw new RangeError(`There is no text ${name}`);
		}
		if (typeof text !== 'string' || text.trim() === '') {
			throw new TypeError(`The text ${name} is empty`);
		}
		const given = new Set(placeholders(text));
		const missing = placeholders(TEXTS[name]).filter((one) => !given.has(one));
		if (missing.length) {
			throw new TypeError(`The text ${name} leaves out ${missing.join(' and ')}`);
		}
	}
	return { ...TEXTS, ...own };
}

/** @param {string} text @param {Record<string, string>} values */
export function fill(text, values) {
	return text.replace(/\{(\w+)\}/g, (all, name) => values[name] ?? all);
}
