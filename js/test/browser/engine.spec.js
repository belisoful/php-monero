import { expect, test } from '@playwright/test';

const CASES = [['randomx-bonanza', 'rx/0', 6], ['randomx-bonanza', 'rx/2', 5], ['randomx.js', 'rx/0', 6]];

test.beforeEach(async ({ page }) => {
	await page.goto('/test/browser/page.html');
	await page.waitForFunction(() => typeof run === 'function');
});

const run = (page, name, options) => page.evaluate(([n, o]) => globalThis.run(n, o), [name, options]);

for (const [id, algorithm, count] of CASES) {
	test(`${id} computes the reference hashes of ${algorithm}`, async ({ page }) => {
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

test('both engines agree', async ({ page }) => {
	expect(await run(page, 'agreement', { count: 40 })).toEqual([]);
});
