// Programs the tests start and give commands to.
import { spawn } from 'node:child_process';
import { once } from 'node:events';
import { createServer } from 'node:net';
import { createInterface } from 'node:readline';

export async function freePort() {
	const server = createServer().listen(0, '127.0.0.1');
	await once(server, 'listening');
	const { port } = server.address();
	server.close();
	await once(server, 'close');
	return port;
}

/** A program that answers each line on its standard input with a line of JSON. It ends with the tests. */
export class Controlled {
	#process;
	#lines;

	constructor(command, args, options) {
		this.#process = spawn(command, args, { ...options, stdio: ['pipe', 'pipe', 'inherit'] });
		this.#lines = createInterface({ input: this.#process.stdout })[Symbol.asyncIterator]();
	}

	async read() {
		return JSON.parse((await this.#lines.next()).value);
	}

	tell(command = 'look') {
		this.#process.stdin.write(`${command}\n`);
		return this.read();
	}

	async kill() {
		if (this.#process.exitCode === null && !this.#process.signalCode) {
			const exited = once(this.#process, 'exit');
			this.#process.kill('SIGKILL');
			await exited;
		}
	}
}

/** Computes shares again with the other engine, in the page. */
export function hashAgain(page, module, work) {
	return page.evaluate(async ([from, all]) => {
		const { fromHex, RandomXJsEngine, toHex } = await import(from);
		const engine = new RandomXJsEngine('rx/0');
		await engine.start();
		engine.setKey(fromHex(all[0].seed));
		return all.map(({ blob, nonce }) => {
			const input = fromHex(blob);
			new DataView(input.buffer).setUint32(39, nonce, true);
			return toHex(engine.hash(input));
		});
	}, [module, work]);
}
