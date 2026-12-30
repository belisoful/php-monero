import { expect, test } from '@playwright/test';

const CASES = [['randomx-bonanza', 'rx/0', 6], ['randomx-bonanza', 'rx/2', 5], ['randomx.js', 'rx/0', 6]];

test.beforeEach(async ({ page }) => {
	await page.goto('/test/browser/page.html');
	await page.waitForFunction(() => typeof run === 'function');
});

const run = (page, name, options) => page.evaluate(([n, o]) => globalThis.run(n, o), [name, options]);

// WebKit 27.2 computes the fast path of RandomX-bonanza wrong on x86, not on ARM. The miner notices and takes the other
// engine. These tests are expected to fail there, and say so once they pass.
const isWrongHere = ({ browserName }) => browserName === 'webkit' && process.arch === 'x64';

test('the engine the miner chooses computes right', async ({ page, browserName }) => {
	const { id, wrong } = await run(page, 'chosen', { algorithm: 'rx/0' });
	expect(wrong).toEqual([]);
	expect(id).toBe(isWrongHere({ browserName }) ? 'randomx.js' : 'randomx-bonanza');
});

for (const [id, algorithm, count] of CASES) {
	test(`${id} computes the reference hashes of ${algorithm}`, async ({ page, browserName }) => {
		test.fail(id === 'randomx-bonanza' && algorithm === 'rx/0' && isWrongHere({ browserName }));
		const { checked, wrong, compiled } = await run(page, 'vectors', { id, algorithm });
		expect(wrong).toEqual([]);
		expect(checked).toBe(count);
		if (id === 'randomx-bonanza') {
			expect(compiled > 0).toBe(algorithm === 'rx/0');
		}
	});

	test(`${id} finds a share of ${algorithm}`, async ({ page }) => {
		expect(await run(page, 'search', { id, algorithm })).toEqual([]);
	});
}

test('both engines agree', async ({ page, browserName }) => {
	test.fail(isWrongHere({ browserName }));
	expect(await run(page, 'agreement', { count: 40 })).toEqual([]);
});
