// Serves this package on loopback, with the strictest policy the engines work under.
import { createReadStream, statSync } from 'node:fs';
import { createServer } from 'node:http';
import { extname, normalize, sep } from 'node:path';
import { fileURLToPath } from 'node:url';

const ROOT = fileURLToPath(new URL('../../', import.meta.url));
const TYPES = { '.js': 'text/javascript', '.wasm': 'application/wasm', '.html': 'text/html' };

/** `server.paths` lists what was asked for; what matches `server.block` is refused. */
export function serve(port = 0) {
	const server = createServer((request, response) => {
		server.paths.push(request.url);
		const file = normalize(ROOT + decodeURIComponent(new URL(request.url, 'http://localhost').pathname));
		const type = TYPES[extname(file)];
		if (server.block?.test(request.url) || !type || !file.startsWith(ROOT) || file.includes(`${sep}node_modules${sep}`) || !statSync(file, { throwIfNoEntry: false })?.isFile()) {
			response.writeHead(404).end();
			return;
		}
		response.writeHead(200, {
			'Content-Type': type,
			'Content-Security-Policy': "default-src 'none'; script-src 'self' 'wasm-unsafe-eval'; worker-src 'self'; connect-src 'self'",
			'X-Content-Type-Options': 'nosniff',
		});
		createReadStream(file).pipe(response);
	});
	server.paths = [];
	return new Promise((resolve) => server.listen(port, '127.0.0.1', () => resolve(server)));
}

if (process.argv[1] === fileURLToPath(import.meta.url)) {
	await serve(Number(process.argv[2]));
}
