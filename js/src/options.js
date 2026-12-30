import { GatewayClient } from './GatewayClient.js';
import { checkTexts } from './texts.js';

const POSITIONS = ['bottom-right', 'bottom-left', 'top-right', 'top-left'];

/** Checks what a site gives the miner. Everything the visitor must be told is required. */
export function checkOptions({
	site, recipients, gatewayUrl, ticketUrl, connect, recorded = false, policyUrl = null, position = POSITIONS[0], maximum = {}, texts = {},
	lang = document.documentElement.lang || 'en',
}) {
	if (typeof site !== 'string' || site.trim() === '') {
		throw new TypeError('The site needs a name');
	}
	if (!Array.isArray(recipients) || !recipients.length
		|| !recipients.every((one) => typeof one?.name === 'string' && one.name.trim() !== '' && one.percent > 0)
		|| Math.abs(recipients.reduce((sum, one) => sum + one.percent, 0) - 100) > 0.001) {
		throw new TypeError('Name everyone who receives the money, with percentages that add up to 100');
	}
	if (connect === undefined) {
		connect = () => new GatewayClient({ gatewayUrl, ticketUrl });
		// A wrong address is said now, and not after the visitor agreed.
		connect();
	}
	if (typeof connect !== 'function') {
		throw new TypeError('connect must be a function that gives a source of jobs');
	}
	if (!POSITIONS.includes(position)) {
		throw new RangeError(`The position is one of ${POSITIONS.join(', ')}`);
	}
	if (policyUrl !== null && !['http:', 'https:'].includes(new URL(policyUrl, document.baseURI).protocol)) {
		throw new TypeError('The privacy policy needs a web address');
	}
	return {
		site, recipients: recipients.map(({ name, percent }) => ({ name, percent })), connect, recorded: Boolean(recorded), policyUrl,
		position, maximum, texts: checkTexts(texts), lang,
	};
}
