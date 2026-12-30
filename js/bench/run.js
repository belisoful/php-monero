// Measures every engine in the browsers named, with 1 worker and with more. Usage:
//   node bench/run.js [--browsers chromium,webkit] [--threads 1,4,10] [--seconds 10]
// The numbers are this machine's; the machine should be doing nothing else.
import { cpus } from 'node:os';
import { parseArgs } from 'node:util';
import * as playwright from '@playwright/test';
import { serve } from '../test/browser/server.js';

const { values } = parseArgs({
	options: {
		browsers: { type: 'string', default: 'chromium,firefox,webkit' },
		threads: { type: 'string', default: `1,4,${cpus().length}` },
		seconds: { type: 'string', default: '10' },
	},
});
const CASES = [['randomx-bonanza', 'rx/0'], ['randomx.js', 'rx/0'], ['randomx-bonanza', 'rx/2']];

const server = await serve();
console.log(`${cpus()[0].model}, ${cpus().length} cores\n`);
console.log('| Browser | Engine | Algorithm | Workers | H/s | Key, ms | WebAssembly memory, MiB |');
console.log('|---|---|---|--:|--:|--:|--:|');
for (const name of values.browsers.split(',')) {
	const browser = await playwright[name].launch({ timeout: 60_000 });
	for (const [id, algorithm] of CASES) {
		for (const threads of values.threads.split(',').map(Number)) {
			const page = await browser.newPage();
			await page.goto(`http://127.0.0.1:${server.address().port}/test/browser/page.html`);
			await page.waitForFunction(() => typeof globalThis.run === 'function');
			const all = await page.evaluate(
				([count, options]) => Promise.all(Array.from({ length: count }, () => globalThis.run('speed', options))),
				[threads, { id, algorithm, seconds: Number(values.seconds) }],
			);
			await page.close();
			const sum = (key) => all.reduce((total, one) => total + one[key], 0);
			console.log(`| ${name} ${browser.version()} | ${id} | ${algorithm} | ${threads} | ${sum('rate').toFixed(1)} | ${Math.max(...all.map((one) => one.keyMs)).toFixed(0)} | ${(sum('memory') / 2 ** 20).toFixed(0)} |`);
		}
	}
	await browser.close();
}
server.close();
