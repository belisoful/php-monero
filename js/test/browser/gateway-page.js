// The page of a site that uses the package as the README says: the options come from PHP.
import { Miner } from '../../src/Miner.js';

const miner = new Miner(JSON.parse(document.querySelector('#miner').textContent));
const page = globalThis.page = { miner, states: [], shares: [], results: [] };
miner.addEventListener('state', ({ detail }) => page.states.push([detail.state, detail.reason, detail.cause].filter(Boolean).join(' ')));
miner.addEventListener('share', ({ detail }) => page.shares.push(detail));
miner.addEventListener('result', ({ detail }) => page.results.push(detail.outcome));
document.querySelector('#offer').addEventListener('click', (event) => miner.requestConsent(event));
document.documentElement.dataset.ready = '';
