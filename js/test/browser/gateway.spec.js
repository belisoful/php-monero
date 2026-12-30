// The whole chain: a page, the site and the gateway in PHP, and a scripted pool. Needs `php` and `composer install`.
import { spawn } from 'node:child_process';
import { randomBytes } from 'node:crypto';
import { once } from 'node:events';
import { createServer } from 'node:net';
import { createInterface } from 'node:readline';
import { fileURLToPath } from 'node:url';
import { expect, test as base } from '@playwright/test';

const file = (name) => fileURLToPath(new URL(`../../../tests/gateway/${name}`, import.meta.url));

async function freePort() {
	const server = createServer().listen(0, '127.0.0.1');
	await once(server, 'listening');
	const { port } = server.address();
	server.close();
	await once(server, 'close');
	return port;
}

class Gateway {
	#env = { ...process.env, MONERO_TEST_SECRET: randomBytes(32).toString('hex') };
	#site;
	#process;
	#lines;

	async start(port = 0) {
		this.#process = spawn('php', [file('gateway.php'), String(port)], { env: this.#env, stdio: ['pipe', 'pipe', 'inherit'] });
		this.#lines = createInterface({ input: this.#process.stdout })[Symbol.asyncIterator]();
		this.port = JSON.parse((await this.#lines.next()).value).port;
	}

	/** Gives a command, and answers with what the gateway has seen. */
	async tell(command = 'look') {
		this.#process.stdin.write(`${command}\n`);
		return JSON.parse((await this.#lines.next()).value);
	}

	async kill() {
		if (!this.#process || this.#process.exitCode !== null || this.#process.signalCode) {
			return;
		}
		const exited = once(this.#process, 'exit');
		this.#process.kill('SIGKILL');
		await exited;
	}

	async startSite() {
		this.url = `http://127.0.0.1:${await freePort()}/`;
		const env = { ...this.#env, MONERO_TEST_GATEWAY: `ws://127.0.0.1:${this.port}/` };
		this.#site = spawn('php', ['-S', new URL(this.url).host, file('site.php')], { env, stdio: 'ignore' });
		await expect.poll(() => fetch(this.url).then((response) => response.status, () => 0), { timeout: 30_000 }).toBe(200);
	}

	async end() {
		this.#site?.kill();
		await this.kill();
	}
}

const test = base.extend({
	gateway: async ({}, use) => {
		const gateway = new Gateway();
		try {
			await gateway.start();
			await gateway.startSite();
			await use(gateway);
		} finally {
			await gateway.end();
		}
	},
});

async function visit(page, gateway) {
	await page.goto(gateway.url);
	await page.locator('html[data-ready]').waitFor({ state: 'attached' });
	return {
		notice: page.locator('[data-monero-miner=indicator]'),
		async agree() {
			await page.getByRole('button', { name: 'Support this site' }).click();
			await page.getByLabel('Load of each core').fill('100');
			await page.getByRole('button', { name: 'Start mining' }).click();
		},
		is: (state, timeout = 40_000) => expect.poll(() => page.evaluate(() => page.states.at(-1)), { timeout }).toBe(state),
		accepted: () => page.evaluate(() => page.results.filter((one) => one === 'accepted').length),
	};
}

test('a page mines shares for the pool', async ({ page, gateway }) => {
	const requests = [];
	page.on('request', (request) => requests.push(new URL(request.url()).pathname));
	const site = await visit(page, gateway);
	expect((await gateway.tell()).open).toBe(0);
	expect(requests).not.toContain('/ticket');

	await site.agree();
	await expect.poll(site.accepted, { timeout: 60_000 }).toBeGreaterThan(1);
	await gateway.tell('job');
	const before = await site.accepted();
	await expect.poll(site.accepted, { timeout: 60_000 }).toBeGreaterThan(before + 1);
	await page.getByRole('button', { name: 'Stop' }).click();
	await expect.poll(async () => (await gateway.tell()).open).toBe(0);

	const { shares, log } = await gateway.tell();
	expect(log).toEqual(['admitted', 'closed ended']);
	expect(new Set(shares.map((one) => one.share.job))).toEqual(new Set(['job1', 'job2']));
	expect(new Set(shares.map((one) => one.outcome))).toEqual(new Set(['accepted']));
	// Hashed again by the other engine.
	const again = await page.evaluate(async (all) => {
		const { fromHex, RandomXJsEngine, toHex } = await import('/js/src/index.js');
		const engine = new RandomXJsEngine('rx/0');
		await engine.start();
		engine.setKey(fromHex(all[0].seed));
		return all.map(({ blob, share }) => {
			const input = fromHex(blob);
			new DataView(input.buffer).setUint32(39, share.nonce, true);
			return toHex(engine.hash(input));
		});
	}, shares);
	expect(again).toEqual(shares.map((one) => one.share.hash));
});

test('a lost connection is found again, with a new ticket and no repeated work', async ({ page, gateway }) => {
	const site = await visit(page, gateway);
	await site.agree();
	await expect.poll(site.accepted, { timeout: 60_000 }).toBeGreaterThan(1);
	await gateway.tell('cut');
	await site.is('paused reconnecting');
	await expect(site.notice).toContainText('the connection was lost and is tried again');
	await site.is('running');
	const before = await site.accepted();
	await expect.poll(site.accepted, { timeout: 60_000 }).toBeGreaterThan(before + 1);
	const { shares, log } = await gateway.tell();
	expect(log.filter((one) => one === 'admitted').length).toBe(2);
	expect(new Set(shares.map((one) => one.share.nonce)).size).toBe(shares.length);

	// The process itself is gone for a while.
	await gateway.kill();
	await site.is('paused reconnecting');
	await gateway.start(gateway.port);
	await site.is('running');
});

test('without work, or a place, it waits', async ({ page, gateway, context }) => {
	await gateway.tell('places 1');
	const site = await visit(page, gateway);
	await site.agree();
	await site.is('running');
	await gateway.tell('nowork');
	await site.is('paused no-pool');
	await expect(site.notice).toContainText('there is no work at the moment');
	await gateway.tell('job');
	await site.is('running');

	const other = await context.newPage();
	const second = await visit(other, gateway);
	await second.agree();
	await second.is('paused full');
	await expect(second.notice).toContainText('every place is taken');
	await page.close();
	await second.is('running');
});

test('what the gateway ends on purpose stays ended', async ({ page, gateway }) => {
	const site = await visit(page, gateway);
	await site.agree();
	await site.is('running');
	await gateway.tell('reject');
	// The fourth false share is one too many.
	await site.is('failed connection shares', 60_000);
	await expect(site.notice).toContainText('the connection was closed');
	await page.waitForTimeout(4000);
	const { log } = await gateway.tell();
	expect(log).toEqual(['admitted', 'closed shares']);
});

test('a gateway that cannot be reached is not tried again', async ({ page, gateway }) => {
	const site = await visit(page, gateway);
	await gateway.kill();
	let tickets = 0;
	page.on('request', (request) => {
		tickets += request.url().endsWith('/ticket') ? 1 : 0;
	});
	await site.agree();
	await site.is('failed connection connection');
	await page.waitForTimeout(4000);
	expect(tickets).toBe(1);
});

test('no ticket, a refused ticket, and a malformed message', async ({ page, gateway }) => {
	const site = await visit(page, gateway);
	await page.route('**/ticket', (route) => route.fulfill({ status: 403 }));
	await site.agree();
	await site.is('failed connection ticket');
	expect((await gateway.tell()).log).toEqual([]);

	await page.unroute('**/ticket');
	await page.route('**/ticket', (route) => route.fulfill({ status: 200, body: 'invented.ticket' }));
	await site.agree();
	await site.is('failed connection ticket');
	expect((await gateway.tell()).log.length).toBe(1);

	await page.unroute('**/ticket');
	await site.agree();
	await site.is('running');
	await gateway.tell('say {"type":"job","id":"x"}');
	await site.is('failed connection protocol');
});
