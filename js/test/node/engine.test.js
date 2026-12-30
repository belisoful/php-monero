import './setup.js';
import assert from 'node:assert/strict';
import { test } from 'node:test';
import { BonanzaEngine, RandomXJsEngine } from '../../src/index.js';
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
