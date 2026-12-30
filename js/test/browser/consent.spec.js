// One group for each rule of "Consent is part of the design" in PLAN.md.
import { devices, expect, test as base } from '@playwright/test';
import { serve } from './server.js';

const test = base.extend({
	server: async ({}, use) => {
		const server = await serve();
		await use(server);
		server.closeAllConnections();
		server.close();
	},
	site: async ({ server, page }, use) => {
		await use(await open(server, page));
	},
});

async function open(server, page) {
	await page.goto(`http://127.0.0.1:${server.address().port}/test/browser/miner.html`);
	await page.locator('html[data-ready]').waitFor({ state: 'attached' });
	return {
		page,
		offer: page.getByRole('button', { name: 'Support this site' }),
		dialog: page.getByRole('dialog'),
		agree: page.getByRole('button', { name: 'Start mining' }),
		refuse: page.getByRole('button', { name: 'No, thanks' }),
		notice: page.locator('[data-monero-miner=indicator]'),
		stop: page.getByRole('button', { name: 'Stop' }),
		state: () => page.evaluate(() => page.miner.state),
		async start() {
			await this.offer.click();
			await this.agree.click();
			await this.is('running');
		},
		is: (state, timeout = 30_000) => expect.poll(() => page.evaluate(() => page.miner.state), { timeout }).toBe(state),
	};
}

/** What the miner loads besides the page and its dialog. */
const engineFiles = (server) => server.paths.filter((path) => /worker\.js|vendor|engines|EngineRegistry/.test(path));

test.describe('1. nothing starts by itself', () => {
	test('no worker, engine or connection before agreement', async ({ site, server }) => {
		await site.offer.click();
		await expect(site.dialog).toBeVisible();
		await site.page.waitForTimeout(1500);
		expect(engineFiles(server)).toEqual([]);
		expect(await site.page.evaluate(() => page.opened)).toBe(0);

		await site.agree.click();
		await site.is('running');
		expect(engineFiles(server).length).toBeGreaterThan(0);
		expect(await site.page.evaluate(() => page.opened)).toBe(1);
	});

	test('a script cannot agree for the visitor', async ({ site, server }) => {
		await site.offer.click();
		await expect(site.agree).toBeEnabled();
		await site.page.evaluate(() => {
			const buttons = document.querySelector('[data-monero-miner=dialog]').shadowRoot.querySelectorAll('.actions button');
			buttons[1].click();
			buttons[1].dispatchEvent(new MouseEvent('click', { bubbles: true }));
		});
		await expect(site.dialog).toBeVisible();
		expect(await site.state()).toBe('asking');
		expect(engineFiles(server)).toEqual([]);
	});

	test('the miner has no way to start without asking', async ({ site }) => {
		const names = await site.page.evaluate(() => Object.getOwnPropertyNames(page.Miner.prototype).sort());
		expect(names).toEqual(['constructor', 'isRefused', 'lowerMaximum', 'reason', 'requestConsent', 'state', 'stop']);
	});

	test('a click meant for the page does not answer', async ({ site }) => {
		await site.offer.click();
		await expect(site.agree).toBeDisabled();
		await expect(site.refuse).toBeDisabled();
		await expect(site.agree).toBeEnabled();
		await expect(site.refuse).toBeEnabled();
	});
});

test.describe('2. the dialog says everything', () => {
	test('what, who, how much, the cost, and that it is voluntary', async ({ site }) => {
		await site.page.evaluate(() => page.make({ recorded: true, policyUrl: '/privacy' }));
		await site.offer.click();
		const text = await site.dialog.innerText();
		for (const fact of [/Monero/, /Example Site \(20%\) and its miners \(80%\)/, /You are not paid/, /\d+ of your \d+ processor cores at 50% load/,
			/\d+ MB of memory/, /electricity/, /works the same without it/, /recorded in your account/]) {
			expect(text).toMatch(fact);
		}
		await expect(site.page.getByRole('link', { name: 'Privacy policy' })).toHaveAttribute('href', '/privacy');
	});

	test('only what the browser can do about the battery', async ({ site }) => {
		await site.offer.click();
		const known = await site.page.evaluate(() => typeof navigator.getBattery === 'function');
		await expect(site.dialog).toContainText(known ? 'also pauses while your device runs on battery' : 'does not tell when your device runs on battery');
	});

	test('the facts follow the sliders', async ({ site }) => {
		await site.offer.click();
		await site.page.getByLabel('Load of each core').fill('30');
		await expect(site.dialog).toContainText('at 30% load');
		await site.page.getByLabel('Processor cores').fill('1');
		await expect(site.dialog).toContainText(/ 1 of your \d+ processor cores at 30% load and about 308 MB/);
	});

	test('a site cannot leave a fact out', async ({ site }) => {
		const refused = (options) => site.page.evaluate((o) => {
			try {
				page.make(o);
				return false;
			} catch {
				return true;
			}
		}, options);
		expect(await refused({ texts: { cost: ' ' } })).toBe(true);
		expect(await refused({ texts: { recipients: 'The money goes to a good cause.' } })).toBe(true);
		expect(await refused({ texts: { resources: 'It uses {threads} of {cores} cores.' } })).toBe(true);
		expect(await refused({ texts: { unknown: 'x' } })).toBe(true);
		expect(await refused({ recipients: [] })).toBe(true);
		expect(await refused({ recipients: [{ name: 'Example Site', percent: 20 }] })).toBe(true);
		expect(await refused({ site: '' })).toBe(true);
		expect(await refused({ policyUrl: 'javascript:alert(1)' })).toBe(true);
		expect(await refused({ texts: { agree: 'Start {site}' } })).toBe(false);
	});

	test('names are shown as text', async ({ site }) => {
		await site.page.evaluate(() => page.make({ site: '<img src=x id=markup>' }));
		await site.offer.click();
		await expect(site.dialog).toContainText('<img src=x id=markup>');
		await expect(site.page.locator('#markup')).toHaveCount(0);
	});

	test('both answers look the same', async ({ site }) => {
		await site.offer.click();
		await expect(site.agree).toBeEnabled();
		const look = (button) => button.evaluate((node) => {
			const { color, backgroundColor, borderColor, fontSize, fontWeight, height, width } = getComputedStyle(node);
			return { color, backgroundColor, borderColor, fontSize, fontWeight, height, width };
		});
		expect(await look(site.agree)).toEqual(await look(site.refuse));
	});

	for (const [how, refuse] of [['the button', (site) => site.refuse.click()], ['Escape', (site) => site.page.keyboard.press('Escape')]]) {
		test(`a refusal with ${how} is remembered`, async ({ site, server }) => {
			await site.offer.click();
			await expect(site.refuse).toBeEnabled();
			await refuse(site);
			await expect(site.dialog).toHaveCount(0);
			await site.is('idle');
			expect(engineFiles(server)).toEqual([]);

			await site.page.reload();
			await site.page.locator('html[data-ready]').waitFor({ state: 'attached' });
			// The site may not ask again by itself, but the visitor may still change their mind.
			expect(await site.page.evaluate(() => page.miner.requestConsent())).toBe(false);
			expect(await site.page.evaluate(() => page.miner.requestConsent(new MouseEvent('click')))).toBe(false);
			await expect(site.dialog).toHaveCount(0);
			await site.offer.click();
			await expect(site.dialog).toBeVisible();
		});
	}
});

test.describe('3. a visible indicator', () => {
	test('it shows the work and stops it', async ({ site }) => {
		await site.start();
		await expect(site.notice).toContainText('Mining Monero for Example Site');
		await expect(site.notice).toContainText(/[\d.]+ hashes a second/, { timeout: 15_000 });
		await site.stop.click();
		await expect(site.notice).toHaveCount(0);
		expect(await site.state()).toBe('idle');
		expect(await site.page.evaluate(() => page.closed)).toBe(1);
		await expect.poll(() => site.page.workers().length).toBe(0);
	});

	test('removing it stops the work', async ({ site }) => {
		await site.start();
		await site.page.evaluate(() => document.querySelector('[data-monero-miner=indicator]').remove());
		await site.is('idle', 2000);
	});

	const HIDING = {
		'an important style sheet cannot hide it': [null, () => {
			const sheet = new CSSStyleSheet();
			sheet.replaceSync('[data-monero-miner] { display: none !important; opacity: 0 !important; left: -999px !important }');
			document.adoptedStyleSheets = [sheet];
		}],
		'covering it': ['idle', () => {
			const cover = document.createElement('div');
			cover.style.cssText = 'position:fixed;inset:0;z-index:2147483647;background:#fff';
			document.body.append(cover);
		}],
		'making the page transparent': ['idle', () => {
			document.body.style.opacity = '0.01';
		}],
		'hiding it by script': ['idle', () => {
			document.querySelector('[data-monero-miner=indicator]').style.setProperty('display', 'none', 'important');
		}],
		'moving it away': ['idle', () => {
			document.querySelector('[data-monero-miner=indicator]').style.setProperty('right', '-9999px', 'important');
		}],
		'emptying it': ['idle', () => {
			document.querySelector('[data-monero-miner=indicator]').shadowRoot.replaceChildren();
		}],
	};
	for (const [how, [result, hide]] of Object.entries(HIDING)) {
		test(result ? `${how} pauses the work, then stops it` : how, async ({ site }) => {
			await site.start();
			await site.page.evaluate(hide);
			if (result) {
				await site.is('paused', 4000);
				await site.is('idle', 9000);
			} else {
				await site.page.waitForTimeout(2500);
				expect(await site.state()).toBe('running');
				await expect(site.stop).toBeVisible();
			}
		});
	}

	test('it goes on when it can be seen again soon', async ({ site }) => {
		await site.start();
		await site.page.evaluate(() => {
			document.body.style.opacity = '0.01';
		});
		await site.is('paused', 4000);
		await site.page.evaluate(() => {
			document.body.style.opacity = '';
		});
		await site.is('running', 4000);
	});
});

test.describe('4. modest by default', () => {
	test('a quarter of the cores at half load', async ({ site }) => {
		await site.page.evaluate(() => page.make({ maximum: {} }));
		await site.offer.click();
		const cores = await site.page.evaluate(() => navigator.hardwareConcurrency);
		await expect(site.page.getByLabel('Processor cores')).toHaveValue(String(Math.max(1, Math.floor(cores / 4))));
		await expect(site.page.getByLabel('Load of each core')).toHaveValue('50');
	});

	test('a site can lower the maximum and not raise it', async ({ site }) => {
		await site.page.evaluate(() => {
			page.make({ maximum: { threads: 1, load: 20 } });
			page.miner.lowerMaximum({ threads: 8, load: 90 });
		});
		await site.offer.click();
		await expect(site.page.getByLabel('Load of each core')).toHaveAttribute('max', '20');
		await expect(site.page.getByLabel('Processor cores')).toHaveAttribute('max', '1');
		await expect(site.dialog).toContainText('at 20% load');
	});

	test('the visitor changes it while it runs', async ({ site, page }) => {
		test.skip(await page.evaluate(() => navigator.hardwareConcurrency < 3), 'needs three cores');
		await site.offer.click();
		await site.page.getByLabel('Processor cores').fill('2');
		await site.agree.click();
		await site.is('running');
		await expect.poll(() => site.page.workers().length).toBe(2);
		await site.page.getByText('Settings').click();
		await site.page.getByLabel('Processor cores').fill('1');
		await expect.poll(() => site.page.workers().length).toBe(1);
		expect(await site.state()).toBe('running');
	});

	// Measures time and not hashes: on a busy machine a worker that rests gets more done in its time than one that never does.
	test('the load is kept @timed', async ({ site }) => {
		await site.page.evaluate(() => {
			page.pieces = [];
			window.Worker = class extends Worker {
				constructor(...args) {
					super(...args);
					this.addEventListener('message', ({ data }) => data.type === 'hashes' && page.pieces.push([performance.now(), data.spent]));
				}
			};
		});
		// The part of the time the worker worked, over at least eight pieces and three seconds.
		const share = async (load) => {
			await site.page.getByLabel('Load of each core').fill(String(load));
			await site.page.waitForTimeout(1500);
			await site.page.evaluate(() => { page.pieces = []; });
			await site.page.waitForFunction(() => page.pieces.length > 8 && page.pieces.at(-1)[0] - page.pieces[0][0] > 3000, null, { timeout: 60000 });
			return site.page.evaluate(() => page.pieces.slice(1).reduce((sum, [, spent]) => sum + spent, 0) / (page.pieces.at(-1)[0] - page.pieces[0][0]));
		};
		await site.offer.click();
		await site.page.getByLabel('Processor cores').fill('1');
		await site.agree.click();
		await site.is('running');
		await site.page.getByText('Settings').click();
		const full = await share(100);
		const quarter = await share(25);
		expect(quarter).toBeGreaterThan(0.08);
		expect(quarter).toBeLessThan(0.33);
		expect(full).toBeGreaterThan(quarter * 1.8);
	});

});

test.describe('5. it pauses', () => {
	const silent = async (site) => {
		await site.page.waitForTimeout(700);
		const count = () => site.page.evaluate(() => page.shares.length);
		const before = await count();
		await site.page.waitForTimeout(2000);
		expect(await count()).toBe(before);
	};

	test('in a hidden tab', async ({ site }) => {
		await site.start();
		const show = (state) => site.page.evaluate((value) => {
			Object.defineProperty(document, 'visibilityState', { configurable: true, value });
			document.dispatchEvent(new Event('visibilitychange'));
		}, state);
		await show('hidden');
		expect(await site.state()).toBe('paused');
		await expect(site.notice).toContainText('paused: the tab is hidden');
		await silent(site);
		await show('visible');
		await site.is('running', 2000);
	});

	test('on battery', async ({ page, server }) => {
		await page.addInitScript(() => {
			globalThis.battery = Object.assign(new EventTarget(), { charging: false });
			navigator.getBattery = async () => globalThis.battery;
		});
		const site = await open(server, page);
		await site.offer.click();
		await site.agree.click();
		await site.is('paused');
		await expect(site.notice).toContainText('paused: the device runs on battery');
		await site.page.waitForTimeout(500);
		expect(engineFiles(server)).toEqual([]);
		await page.evaluate(() => {
			battery.charging = true;
			battery.dispatchEvent(new Event('chargingchange'));
		});
		await site.is('running');
	});

	test('in data-saver mode', async ({ page, server }) => {
		await page.addInitScript(() => Object.defineProperty(navigator, 'connection', { value: Object.assign(new EventTarget(), { saveData: true }) }));
		const site = await open(server, page);
		await site.offer.click();
		await site.agree.click();
		await site.is('paused');
		await site.page.waitForTimeout(500);
		expect(engineFiles(server)).toEqual([]);
	});

	test('and is not offered on phones', async ({ browser, server }) => {
		const { userAgent, viewport } = devices['iPhone 13'];
		const context = await browser.newContext({ userAgent, viewport });
		const site = await open(server, await context.newPage());
		expect(await site.page.evaluate(() => page.Miner.unavailable)).toBe('phone');
		await site.offer.click();
		await expect(site.dialog).toHaveCount(0);
		await context.close();
	});
});

test.describe('6. agreement ends with the page', () => {
	test('another page asks again', async ({ site, server }) => {
		await site.start();
		server.paths.length = 0;
		await site.page.reload();
		await site.page.locator('html[data-ready]').waitFor({ state: 'attached' });
		await site.page.waitForTimeout(1000);
		expect(await site.state()).toBe('idle');
		expect(engineFiles(server)).toEqual([]);
		await site.offer.click();
		await expect(site.dialog).toBeVisible();
	});
});

test.describe('7. where it is stopped, it stays stopped', () => {
	test('a blocked worker is said and not tried again', async ({ site, server }) => {
		server.block = /worker\.js/;
		await site.offer.click();
		await site.agree.click();
		await site.is('failed');
		await expect(site.notice).toContainText('has stopped: the browser or a blocker did not let it run');
		const tries = server.paths.filter((path) => path.includes('worker.js')).length;
		await site.page.waitForTimeout(3000);
		expect(server.paths.filter((path) => path.includes('worker.js')).length).toBe(tries);
		expect(await site.page.evaluate(() => page.closed)).toBe(1);
		await site.page.getByRole('button', { name: 'Close' }).click();
		await expect(site.notice).toHaveCount(0);
	});

	test('so is a blocked engine', async ({ site, server }) => {
		server.block = /\.wasm/;
		await site.offer.click();
		await site.agree.click();
		await site.is('failed');
		expect(await site.page.evaluate(() => page.miner.reason)).toBe('worker');
	});

	test('a closed connection and an unknown algorithm are said', async ({ site }) => {
		await site.start();
		await site.page.evaluate(() => page.source.dispatchEvent(new Event('close')));
		await site.is('failed');
		await expect(site.notice).toContainText('the connection was closed');

		await site.page.evaluate(() => {
			page.job = { ...page.job, algo: 'kawpow' };
		});
		await site.offer.click();
		await site.agree.click();
		await site.is('failed');
		await expect(site.notice).toContainText('cannot compute what the pool asks for');
	});
});

test.describe('the work itself', () => {
	test('the same work under a new id is not begun again', async ({ site }) => {
		await site.offer.click();
		await site.page.getByLabel('Load of each core').fill('100');
		await site.agree.click();
		await expect.poll(() => site.page.evaluate(() => page.shares.length), { timeout: 40_000 }).toBeGreaterThan(2);
		await site.page.evaluate(() => page.source.job({ ...page.job, id: 'b' }));
		await expect.poll(() => site.page.evaluate(() => page.shares.filter((share) => share.job === 'b').length), { timeout: 40_000 }).toBeGreaterThan(2);
		const nonces = await site.page.evaluate(() => page.shares.map((share) => share.nonce));
		await site.stop.click();
		expect(new Set(nonces).size).toBe(nonces.length);
	});

	test('shares are right, in range and never twice, also with a new job', async ({ site }) => {
		await site.offer.click();
		await site.page.getByLabel('Load of each core').fill('100');
		await site.agree.click();
		await expect.poll(() => site.page.evaluate(() => page.shares.length), { timeout: 40_000 }).toBeGreaterThan(5);
		await site.page.evaluate(() => {
			page.job = { ...page.job, id: 'b', nonceStart: 0x09000000, nonceEnd: 0x09000028 };
			page.source.job(page.job);
		});
		await expect.poll(() => site.page.evaluate(() => page.shares.filter((share) => share.job === 'b').length), { timeout: 40_000 }).toBeGreaterThan(2);
		const { shares, blob, seed } = await site.page.evaluate(() => ({ shares: page.shares, blob: page.job.blob, seed: page.job.seed }));
		await site.stop.click();
		expect(new Set(shares.map((share) => `${share.job} ${share.nonce}`)).size).toBe(shares.length);
		for (const share of shares) {
			const [start, end] = share.job === 'a' ? [0x07000000, 0x07010000] : [0x09000000, 0x09000028];
			expect(share.nonce >= start && share.nonce < end).toBe(true);
			expect(share.result).toBe(share.hash);
		}
		// Hashed again by the other engine.
		const again = await site.page.evaluate(async ([list, blobHex, seedHex]) => {
			const { fromHex, RandomXJsEngine, toHex } = await import('/src/index.js');
			const engine = new RandomXJsEngine('rx/0');
			await engine.start();
			engine.setKey(fromHex(seedHex));
			return list.map(({ nonce }) => {
				const input = fromHex(blobHex);
				new DataView(input.buffer).setUint32(39, nonce, true);
				return toHex(engine.hash(input));
			});
		}, [shares, blob, seed]);
		expect(again).toEqual(shares.map((share) => share.hash));
	});
});
