// A site that uses the miner, with a scripted source of jobs in the place of a gateway.
import { Miner } from '../../src/Miner.js';

class ScriptedSource extends EventTarget {
	open() {
		page.opened++;
		setTimeout(() => this.job(page.job), 50);
	}

	job(job) {
		this.dispatchEvent(new CustomEvent('job', { detail: job }));
	}

	submit(share) {
		page.shares.push(share);
	}

	close() {
		page.closed++;
	}
}

const page = globalThis.page = {
	Miner,
	opened: 0,
	closed: 0,
	shares: [],
	states: [],
	// Nearly every hash is a share.
	job: {
		id: 'a', algo: 'rx/0', target: 'ffffffff', nonceStart: 0x07000000, nonceEnd: 0x07010000,
		seed: '74657374206b657920303031',
		blob: '0b0b98bea7e805e0010a2126d287a2a0cc833d312cb786385a7c2f9de69d25537f584a9bc9977b00000000666fd8753bf61a8631f12984e3fd44f4014eca629276817b56f32e9b68bd82f416',
	},
	make(options = {}) {
		page.miner?.stop();
		page.miner = new Miner({
			site: 'Example Site',
			recipients: [{ name: 'Example Site', percent: 20 }, { name: 'its miners', percent: 80 }],
			connect: () => page.source = new ScriptedSource(),
			maximum: { threads: 2 },
			...options,
		});
		page.miner.addEventListener('state', ({ detail }) => page.states.push(detail.reason ? `${detail.state} ${detail.reason}` : detail.state));
	},
};
page.make();
document.querySelector('#offer').addEventListener('click', (event) => page.miner.requestConsent(event));
document.documentElement.dataset.ready = '';
