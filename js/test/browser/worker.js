import * as suite from '../suite.js';

self.onmessage = async ({ data: { name, options } }) => {
	try {
		self.postMessage({ value: await suite[name](options) });
	} catch (error) {
		self.postMessage({ error: String(error?.stack || error) });
	}
};
