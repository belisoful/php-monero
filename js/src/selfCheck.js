import { fromHex, toHex } from './hex.js';

// From src/tests/tests.cpp of tevador/RandomX (BSD-3-Clause), all with the key "test key 000".
const KEY = '74657374206b657920303030';
const INPUTS = [
	'5468697320697320612074657374',
	'4c6f72656d20697073756d20646f6c6f722073697420616d6574',
	'73656420646f20656975736d6f642074656d706f7220696e6369646964756e74207574206c61626f726520657420646f6c6f7265206d61676e6120616c69717561',
];
const HASHES = {
	'rx/0': [
		'639183aae1bf4c9a35884cb46b09cad9175f04efd7684e7262a0ac1c2f0b4e3f',
		'300a0adb47603dedb42228ccb2b211104f4da45af709cd7547cd049e9489c969',
		'c36d4ed4191e617309867ed66a443be4075014e2b061bcdaf9ce7b721d2b77a8',
	],
	'rx/2': [
		'22ec6b861b3eb23686b2efbad69513c967ecfce80983df66c9c5b4fbfb4cdb6f',
		'9e2c772c12fd48f93c14c97fdc89d556264d9100597023f44d9163e279012ecf',
		'4d6b063a1a603751d525f18a171336a4002f2f06df6c17e4b25fe17e17796e42',
	],
};

/**
 * Whether a started engine computes known hashes in this browser. An engine makes code for the browser it runs in,
 * and what is right in one can be wrong in the next. Takes about a second, and leaves the engine with another key.
 *
 * @param {import('./Engine.js').Engine} engine
 * @returns {boolean} true as well for an algorithm there are no known hashes for
 */
export function computesRight(engine) {
	const hashes = HASHES[engine.algorithm];
	if (!hashes) {
		return true;
	}
	engine.setKey(fromHex(KEY));
	return INPUTS.every((input, i) => toHex(engine.hash(fromHex(input))) === hashes[i]);
}
