/** Runs one function of the suite in a worker of its own. */
globalThis.run = (name, options) => new Promise((resolve, reject) => {
	const worker = new Worker(new URL('worker.js', import.meta.url), { type: 'module' });
	const done = (settle, value) => {
		worker.terminate();
		settle(value);
	};
	worker.onmessage = ({ data }) => (data.error ? done(reject, new Error(data.error)) : done(resolve, data.value));
	worker.onerror = (event) => done(reject, new Error(event.message || 'The worker did not load'));
	worker.postMessage({ name, options });
});
