// GatewayClient with a scripted site and gateway, and a clock that is moved by hand.
import assert from 'node:assert/strict';
import { beforeEach, test } from 'node:test';
import { GatewayClient } from '../../src/GatewayClient.js';

const JOB = { type: 'job', id: 'a', algo: 'rx/0', blob: '01'.repeat(76), target: 'ffff0000', seed: 'ab'.repeat(32), nonceStart: 0, nonceEnd: 64 };
const SHARE = { nonce: 5, result: '00', hash: '00' };

let sockets;
let requests;
let answer;
let now;

class FakeSocket extends EventTarget {
	static OPEN = 1;
	readyState = 0;
	sent = [];

	constructor(url) {
		super();
		this.url = url;
		sockets.push(this);
	}

	open() {
		this.readyState = 1;
		this.dispatchEvent(new Event('open'));
	}

	send(text) {
		this.sent.push(JSON.parse(text));
	}

	hear(data) {
		this.dispatchEvent(new MessageEvent('message', { data: typeof data === 'string' ? data : JSON.stringify(data) }));
	}

	/** By the page. The event comes later, as in a browser. */
	close() {
		if (this.readyState !== 3) {
			this.readyState = 2;
			queueMicrotask(() => this.lose());
		}
	}

	/** By the other side or the network. */
	lose() {
		if (this.readyState !== 3) {
			this.readyState = 3;
			this.dispatchEvent(new Event('close'));
		}
	}
}

globalThis.document = { baseURI: 'https://example.com/page' };
globalThis.location = { origin: 'https://example.com' };
globalThis.WebSocket = FakeSocket;
globalThis.fetch = async (url, options) => {
	requests.push([url, options]);
	return answer();
};
performance.now = () => now;

beforeEach(() => {
	sockets = [];
	requests = [];
	answer = () => new Response('a.b\n');
	now = 1;
});

const settle = () => new Promise((resolve) => setImmediate(resolve));

function start(t) {
	t.mock.timers.enable({ apis: ['setTimeout'] });
	t.mock.method(Math, 'random', () => 0.5);
	const client = new GatewayClient({ gatewayUrl: 'wss://gateway.example.com/', ticketUrl: '/ticket' });
	const events = [];
	for (const type of ['job', 'pause', 'result', 'close']) {
		client.addEventListener(type, ({ detail }) => events.push([type, detail.reason ?? detail.outcome ?? detail.id]));
	}
	client.open();
	return { client, events };
}

/** Lets the last connection come to its first job. */
async function work() {
	await settle();
	sockets.at(-1).open();
	sockets.at(-1).hear(JOB);
}

async function pass(t, seconds) {
	now += seconds * 1000;
	t.mock.timers.tick(seconds * 1000);
	await settle();
}

test('ticket, job, share, result', async (t) => {
	const { client, events } = start(t);
	client.open();
	await work();
	assert.equal(requests.length, 1);
	assert.equal(requests[0][1].method, 'POST');
	assert.equal(requests[0][1].mode, 'same-origin');
	assert.equal(sockets[0].url, 'wss://gateway.example.com/');
	client.submit({ job: '1', ...SHARE });
	assert.deepEqual(sockets[0].sent, [{ type: 'hello', version: 1, ticket: 'a.b' }, { type: 'share', job: 'a', ...SHARE }]);
	sockets[0].hear({ type: 'result', job: 'a', nonce: 5, outcome: 'accepted' });
	assert.deepEqual(events, [['job', '1'], ['result', 'accepted']]);
});

test('only shares for the last two jobs of this connection are handed in', async (t) => {
	const { client } = start(t);
	await work();
	sockets[0].hear({ ...JOB, blob: '02'.repeat(76) });
	sockets[0].hear({ ...JOB, id: 'c' });
	['1', '2', '3', 'a'].forEach((job) => client.submit({ job, ...SHARE }));
	assert.deepEqual(sockets[0].sent.slice(1).map((one) => one.job), ['a', 'c']);
	sockets[0].lose();
	client.submit({ job: '3', ...SHARE });
	await pass(t, 2);
	await work();
	client.submit({ job: '3', ...SHARE });
	assert.equal(sockets[1].sent.length, 1);
	client.submit({ job: '4', ...SHARE });
	assert.equal(sockets[1].sent.length, 2);
});

test('it waits longer each time and gives up in the end', async (t) => {
	const { events } = start(t);
	await work();
	answer = () => new Response('', { status: 503 });
	sockets[0].lose();
	for (const [index, seconds] of [2, 4, 8, 16, 32, 60, 60, 60].entries()) {
		await pass(t, seconds - 0.1);
		assert.equal(requests.length, 1 + index);
		await pass(t, 0.2);
		assert.equal(requests.length, 2 + index);
	}
	assert.deepEqual(events, [['job', '1'], ...Array(8).fill(['pause', 'reconnecting']), ['close', 'ticket']]);
	await pass(t, 1000);
	assert.equal(requests.length, 9);
});

test('a connection that drops soon does not start the delays anew, a steady one does', async (t) => {
	start(t);
	await work();
	sockets[0].lose();
	await pass(t, 2);
	await work();
	sockets[1].hear({ type: 'error', reason: 'ended' });
	await pass(t, 2);
	assert.equal(requests.length, 2);
	await pass(t, 2);
	await work();
	await pass(t, 60);
	sockets[2].lose();
	await pass(t, 2);
	assert.equal(requests.length, 4);
});

test('the first connection is tried once', async (t) => {
	const failures = {
		ticket: [() => new Response('', { status: 503 }), () => new Response('', { status: 403 }), () => new Response(''), () => new Response('<html>'), () => {
			throw new TypeError('blocked');
		}],
		connection: [() => new Response('a')],
	};
	for (const [reason, answers] of Object.entries(failures)) {
		for (answer of answers) {
			const { events } = start(t);
			await settle();
			sockets.at(-1)?.lose();
			await pass(t, 1000);
			assert.deepEqual(events, [['close', reason]]);
			t.mock.reset();
			t.mock.timers.reset();
		}
	}
	assert.equal(requests.length, 6);
});

test('a refusal ends it also later', async (t) => {
	const { events } = start(t);
	await work();
	answer = () => new Response('', { status: 403 });
	sockets[0].lose();
	await pass(t, 2);
	assert.deepEqual(events.at(-1), ['close', 'ticket']);
});

test('no answer within twenty seconds is a failure', async (t) => {
	const { events } = start(t);
	await settle();
	sockets[0].open();
	await pass(t, 19);
	assert.deepEqual(events, []);
	await pass(t, 1);
	assert.deepEqual(events, [['close', 'connection']]);
	assert.equal(sockets[0].readyState, 3);
});

test('closed by the page, it is silent and stays closed', async (t) => {
	const { client, events } = start(t);
	client.close();
	await settle();
	assert.equal(sockets.length, 0);
	client.open();
	await work();
	sockets[0].lose();
	client.close();
	await pass(t, 1000);
	assert.deepEqual(events, [['job', '1'], ['pause', 'reconnecting']]);
	assert.equal(requests.length, 2);
});

test('malformed messages end it', async (t) => {
	const without = ({ seed, ...rest }) => rest;
	const malformed = ['', 'null', '1', '[]', '{}', '{"type":"toString"}', '{"type":"hello"}', JSON.stringify(JOB) + ' '.repeat(5000), without(JOB),
		{ ...JOB, id: 1 }, { ...JOB, algo: '' }, { ...JOB, blob: '01'.repeat(42) }, { ...JOB, blob: '01'.repeat(513) }, { ...JOB, blob: 'zz'.repeat(76) },
		{ ...JOB, target: '00000000' }, { ...JOB, target: 'ffffff' }, { ...JOB, target: 'ffffffffffff' }, { ...JOB, seed: 'AB'.repeat(32) }, { ...JOB, nonceStart: -1 },
		{ ...JOB, nonceStart: 64 }, { ...JOB, nonceStart: '0' }, { ...JOB, nonceEnd: 2 ** 32 + 1 }, { type: 'pause', reason: '<b>' }, { type: 'result', job: 'a', nonce: 1.5, outcome: 'accepted' },
		{ type: 'error' }];
	for (const message of malformed) {
		const { events } = start(t);
		await settle();
		sockets.at(-1).open();
		sockets.at(-1).hear(message);
		assert.deepEqual(events, [['close', 'protocol']], JSON.stringify(message));
		t.mock.reset();
		t.mock.timers.reset();
	}
});

test('addresses are checked before anyone is asked', () => {
	const make = (gatewayUrl, ticketUrl = '/ticket') => () => new GatewayClient({ gatewayUrl, ticketUrl });
	for (const url of [undefined, '/gateway', 'ws://gateway.example.com/', 'https://gateway.example.com/', 'wss://a:b@gateway.example.com/', 'ws://localhost.example.com/']) {
		assert.throws(make(url), TypeError, url);
	}
	for (const url of ['wss://gateway.example.com/', 'ws://localhost:1/', 'ws://127.0.0.1:1/', 'ws://[::1]:1/', 'ws://a.localhost/']) {
		assert.doesNotThrow(make(url), url);
	}
	for (const url of ['https://example.org/ticket', '//example.org/ticket', undefined]) {
		assert.throws(make('wss://gateway.example.com/', url ?? null), TypeError, url);
	}
});
