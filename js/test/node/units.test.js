import assert from 'node:assert/strict';
import { test } from 'node:test';
import { BonanzaEngine, commitment, Engine, EngineRegistry, fromHex, RandomXJsEngine, Target, toHex } from '../../src/index.js';
import { blake2b256 } from '../../src/commitment.js';
import { COMMITMENT, VECTORS } from '../vectors.js';

test('the commitment is that of the reference', () => {
	assert.equal(toHex(commitment(fromHex(VECTORS[0].input), fromHex(VECTORS[0].v2))), COMMITMENT);
});

test('BLAKE2b holds at the edges of its block', () => {
	// Python: hashlib.blake2b(bytes(n), digest_size=32).hexdigest()
	const known = {
		0: '0e5751c026e543b2e8ab2eb06099daa1d1e5df47778f7787faab45cdf12fe3a8',
		1: '03170a2e7597b7b7e3d84c05391d139a62b157e78786d8c082f29dcf4c111314',
		127: '0f2dfeb03485c703d0c8584a40d135192ecb150247e9377595ed718d84b08a85',
		128: '378d0caaaa3855f1b38693c1d6ef004fd118691c95c959d4efa950d6d6fcf7c1',
		129: 'baadfb64c3bd2cd187b54accc5e61a0720ed86bf48c28017873536cf9015d1b8',
		256: '2b69702a889248a4d6620475a105dccd5e0d4230aca8a492aaf6510e55d55b02',
		300: '3b7fa24c99516cfee0cc68a8670eae28e9f4636460b4a8c09feeef5409504bff',
	};
	for (const [length, hash] of Object.entries(known)) {
		assert.equal(toHex(blake2b256(new Uint8Array(Number(length)))), hash, length);
	}
});

test('a target is read as pools write it', () => {
	assert.equal(new Target('b88d0600').value, 0xffffffffffffffffn / (0xffffffffn / 0x00068db8n));
	assert.equal(new Target('0100000000000000').value, 1n);
	const hash = new Uint8Array(32);
	assert.equal(new Target('0100000000000000').isMetBy(hash), true);
	hash[24] = 1;
	assert.equal(new Target('0100000000000000').isMetBy(hash), false);
	hash.fill(0xff, 0, 24);
	hash[24] = 0;
	assert.equal(new Target('0100000000000000').isMetBy(hash), true);
	for (const bad of ['', '00', '00000000', '0000000000000000', 'zzzzzzzz', 'b88d06', null]) {
		assert.throws(() => new Target(bad));
	}
});

test('hex is checked', () => {
	assert.deepEqual(fromHex('00fF'), new Uint8Array([0, 255]));
	for (const bad of ['0', '0g', ' 0', undefined, 12]) {
		assert.throws(() => fromHex(bad), TypeError);
	}
});

test('the registry picks by algorithm, in order', () => {
	const registry = new EngineRegistry(BonanzaEngine, RandomXJsEngine);
	assert.deepEqual(registry.algorithms, ['rx/0', 'rx/2']);
	assert.ok(registry.create('rx/0') instanceof BonanzaEngine);
	assert.ok(new EngineRegistry(RandomXJsEngine, BonanzaEngine).create('rx/0') instanceof RandomXJsEngine);
	assert.deepEqual(registry.find('rx/wow'), []);
	assert.throws(() => registry.create('rx/wow'), RangeError);
	assert.throws(() => registry.add(BonanzaEngine), RangeError);
	assert.throws(() => registry.add(Engine), TypeError);
});

test('a search covers its nonces and no others', () => {
	const tried = [];
	class Fake extends Engine {
		static id = 'fake';
		static algorithms = ['fake'];
		hash(input) {
			const nonce = new DataView(input.buffer).getUint32(1, true);
			tried.push(nonce);
			return new Uint8Array(32).fill(nonce === 0xffffffff ? 0 : 0xff);
		}
	}
	const engine = new Fake('fake');
	const job = { blob: new Uint8Array(6), nonceOffset: 1, target: new Target('01000000') };
	assert.equal(engine.search(job, 5, 3), null);
	assert.deepEqual(tried, [5, 6, 7]);
	assert.equal(engine.search(job, 0xfffffffe, 2).nonce, 0xffffffff);
	assert.throws(() => engine.search(job, 0xffffffff, 2), RangeError);
	assert.throws(() => engine.search({ ...job, nonceOffset: 3 }, 0, 1), RangeError);
});
