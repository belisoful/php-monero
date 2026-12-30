import { Miner } from './miner/src/Miner.js';

const miner = new Miner(JSON.parse(document.querySelector('#miner').textContent));
const button = document.querySelector('#support');
// Not offered on phones, nor where the browser cannot do it.
button.hidden = Miner.unavailable !== null;
button.addEventListener('click', (event) => miner.requestConsent(event));
miner.addEventListener('state', ({ detail }) => console.info('miner:', detail.state, detail.reason ?? '', detail.cause ?? ''));
miner.addEventListener('result', ({ detail }) => console.info('miner: share', detail.outcome));
