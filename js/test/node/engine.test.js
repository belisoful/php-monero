import './setup.js';
import assert from 'node:assert/strict';
import { test } from 'node:test';
import { BonanzaEngine, EngineRegistry, RandomXJsEngine } from '../../src/index.js';
import { agreement, search, vectors } from '../suite.js';

const CASES = [[BonanzaEngine.id, 'rx/0', 6], [BonanzaEngine.id, 'rx/2', 5], [RandomXJsEngine.id, 'rx/0', 6]];

for (const [id, algorithm, count] of CASES) {
	test(`${id} computes the reference hashes of ${algorithm}`, async () => {
		const { checked, wrong, compiled } = await vectors({ id, algorithm });
		assert.deepEqual(wrong, []);
		assert.equal(checked, count);
		if (id === BonanzaEngine.id) {
			assert.equal(compiled > 0, algorithm === 'rx/0');
		}
	});

	test(`${id} finds a share of ${algorithm}`, async () => {
		assert.deepEqual(await search({ id, algorithm }), []);
	});
}

test('both engines agree', async () => {
	assert.deepEqual(await agreement({ count: 60 }), []);
});

test('an engine that computes wrong is passed over, one that does not load is not', async () => {
	const closed = [];
	class Wrong extends RandomXJsEngine {
		static id = 'wrong';
		hash(input) {
			const hash = super.hash(input);
			hash[31] ^= 1;
			return hash;
		}
		close() {
			closed.push(this);
			super.close();
		}
	}
	class Blocked extends RandomXJsEngine {
		static id = 'blocked';
		async start() {
			throw new Error('blocked');
		}
	}
	const engine = await new EngineRegistry(Wrong, BonanzaEngine).open('rx/0');
	assert.ok(engine instanceof BonanzaEngine);
	assert.equal(closed.length, 1);
	engine.close();
	await assert.rejects(new EngineRegistry(Wrong).open('rx/0'), { reason: 'wrong' });
	await assert.rejects(new EngineRegistry(Blocked, BonanzaEngine).open('rx/0'), /blocked/);
	await assert.rejects(new EngineRegistry(BonanzaEngine).open('kawpow'), { reason: 'algorithm' });
	const second = await new EngineRegistry(BonanzaEngine).open('rx/2');
	second.close();
});

test('an engine refuses to work before it is ready, and what it does not compute', async () => {
	assert.throws(() => new RandomXJsEngine('rx/2'), RangeError);
	for (const type of [BonanzaEngine, RandomXJsEngine]) {
		const engine = new type('rx/0');
		assert.equal(engine.memoryBytes, 0);
		assert.throws(() => engine.setKey(new Uint8Array(32)), /not started/);
		await engine.start();
		assert.throws(() => engine.hash(new Uint8Array(76)), /no key/);
		engine.close();
	}
});
