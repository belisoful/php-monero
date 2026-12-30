// examples/plain-php from an empty directory, by the steps of its README. Needs `php`, `composer` and `git`. One browser is
// enough: gateway.spec.js runs the same gateway in all.
import { execFileSync, spawn } from 'node:child_process';
import { existsSync, mkdirSync, mkdtempSync, readFileSync, rmSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import { fileURLToPath } from 'node:url';
import { expect, test } from '@playwright/test';
import { Controlled, freePort, hashAgain } from './processes.js';

const ROOT = fileURLToPath(new URL('../../../', import.meta.url));
const STRATUM = process.env.PHP_STRATUM ?? join(ROOT, '../php-stratum');

test.skip(({ browserName }) => browserName !== 'chromium');
test.describe.configure({ mode: 'serial' });

let directory;
let project;
let programs = [];

const path = (url) => JSON.stringify({ type: 'path', url, options: { symlink: false, versions: { 'belisoful/php-monero': 'dev-main' } } });
const run = (command, cwd, env = {}) => execFileSync('sh', ['-e', '-c', command], { cwd, env: { ...process.env, ...env }, stdio: ['ignore', 'pipe', 'pipe'] }).toString().trim();

test.beforeAll(() => {
	directory = mkdtempSync(join(tmpdir(), 'php-monero-example-'));
	project = join(directory, 'my-site');
	const packed = join(directory, 'package');
	mkdirSync(project);
	mkdirSync(packed);
	// The package as Composer gets it: the present files, committed or not, without what .gitattributes leaves out.
	const env = { GIT_INDEX_FILE: join(directory, 'index') };
	run('git add -A', ROOT, env);
	const tree = run('git write-tree', ROOT, env);
	run(`git archive --worktree-attributes ${tree} | tar -x -C "$PACKED"`, ROOT, { ...env, PACKED: packed });
	expect(existsSync(join(packed, 'tests'))).toBe(false);

	const [, steps] = readFileSync(join(packed, 'examples/plain-php/README.md'), 'utf8').match(/In an empty directory:\n\n```sh\n([^`]+)```/);
	const here = steps.replace('vcs https://github.com/belisoful/php-monero', `'${path(packed)}'`);
	expect(here).not.toBe(steps);
	run(here, project);
});

test.afterEach(async () => {
	await Promise.all(programs.map((one) => one.kill()));
	programs = [];
});

test.afterAll(() => {
	if (directory) {
		rmSync(directory, { recursive: true });
	}
});

/** Starts both programs of the README, on free ports, and opens the page. */
async function open(page, env = {}) {
	const [sitePort, gatewayPort] = [await freePort(), await freePort()];
	const site = `http://127.0.0.1:${sitePort}`;
	const all = {
		...process.env, MINER_SITE: site, MINER_GATEWAY_URL: `ws://127.0.0.1:${gatewayPort}/`, MINER_LISTEN: `127.0.0.1:${gatewayPort}`, ...env,
	};
	const seen = { console: [], gateway: '' };
	const gateway = spawn('php', ['gateway.php'], { cwd: project, env: all, stdio: ['ignore', 'pipe', 'pipe'] });
	gateway.stdout.on('data', (data) => seen.gateway += data);
	gateway.stderr.on('data', (data) => seen.gateway += data);
	programs.push(gateway, spawn('php', ['-S', `127.0.0.1:${sitePort}`, '-t', 'public'], { cwd: project, env: all, stdio: 'ignore' }));
	await expect.poll(() => fetch(site).then((response) => response.status, () => 0), { timeout: 30_000 }).toBe(200);
	await expect.poll(() => seen.gateway, { timeout: 30_000 }).toContain('Listening');
	page.on('console', (message) => seen.console.push(message.text()));
	page.on('pageerror', (error) => seen.console.push(`error: ${error.message}`));
	await page.goto(site);
	return seen;
}

async function agree(page) {
	await page.getByRole('button', { name: 'Support this site by mining' }).click();
	await page.getByLabel('Load of each core').fill('100');
	await page.getByRole('button', { name: 'Start mining' }).click();
}

const accepted = (seen) => seen.console.filter((text) => text === 'miner: share accepted').length;

test('it works from an empty project', async ({ page }) => {
	const seen = await open(page);
	await agree(page);
	await expect.poll(() => accepted(seen), { timeout: 90_000 }).toBeGreaterThan(1);
	await page.getByRole('button', { name: 'Stop' }).click();
	await expect.poll(() => seen.gateway).toContain('A browser has left: ended');
	expect(seen.console.filter((text) => !text.startsWith('miner:'))).toEqual([]);
	expect(seen.gateway).toContain('earns nothing');
	expect(seen.gateway).not.toMatch(/Warning|Deprecated|Fatal|Notice/);
});

test('a ticket is given only to the site itself, and nothing private is served', async ({ page, request }) => {
	await open(page);
	const ticket = new URL('/ticket.php', page.url()).href;
	expect((await request.get(ticket)).status()).toBe(403);
	expect((await request.post(ticket, { headers: { Origin: 'https://example.org' } })).status()).toBe(403);
	expect((await request.post(ticket, { headers: { Origin: new URL(ticket).origin } })).status()).toBe(200);
	const secret = readFileSync(join(project, 'secret.txt'), 'utf8');
	for (const name of ['', 'secret.txt', '../secret.txt', '%2e%2e/secret.txt', 'config.php']) {
		expect(await (await request.get(new URL(`/${name}`, page.url()).href)).text()).not.toContain(secret);
	}
});

test('it works for a pool, over Stratum', async ({ page }) => {
	test.skip(!existsSync(join(STRATUM, 'composer.json')), 'php-stratum is not published yet');
	run(`composer config repositories.php-stratum '${path(STRATUM)}' && composer require belisoful/php-stratum:@dev`, project);
	const pool = new Controlled('php', [join(ROOT, 'tests/example/pool.php'), STRATUM]);
	programs.push(pool);
	const { port } = await pool.read();
	const seen = await open(page, { MINER_POOL: `tcp://127.0.0.1:${port}`, MINER_LOGIN: 'test-login' });
	await agree(page);
	await expect.poll(() => accepted(seen), { timeout: 90_000 }).toBeGreaterThan(1);
	await pool.tell('job');
	let before = accepted(seen);
	await expect.poll(() => accepted(seen), { timeout: 90_000 }).toBeGreaterThan(before + 1);

	// The pool goes and comes back. The browser waits, and is not asked again.
	await pool.tell('cut');
	await expect(page.locator('[data-monero-miner=indicator]')).toContainText('there is no work at the moment');
	before = accepted(seen);
	await expect.poll(() => accepted(seen), { timeout: 90_000 }).toBeGreaterThan(before + 1);
	const { logins, shares } = await pool.tell();
	expect(logins).toEqual(['test-login', 'test-login']);
	expect(shares.every((share) => share.right)).toBe(true);
	expect(new Set(shares.map((share) => share.job))).toEqual(new Set(['pool 1', 'pool 2']));
	expect(new Set(shares.map((share) => share.job + share.nonce)).size).toBe(shares.length);
	expect(seen.gateway).not.toMatch(/Warning|Deprecated|Fatal|Notice|rejected/);
	expect(await page.content()).not.toContain('test-login');

	const work = shares.map(({ blob, seed, nonce }) => ({ blob, seed, nonce: Buffer.from(nonce, 'hex').readUInt32LE() }));
	expect(await hashAgain(page, '/miner/src/index.js', work)).toEqual(shares.map((share) => share.result));
});
