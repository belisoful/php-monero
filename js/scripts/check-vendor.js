// Compares the engine files in vendor/ with the hashes in vendor/manifest.json; --write states them anew.
import { createHash } from 'node:crypto';
import { readdirSync, readFileSync, writeFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';

const vendor = fileURLToPath(new URL('../vendor/', import.meta.url));
const found = {};
for (const engine of ['randomx-bonanza', 'randomx.js']) {
	for (const name of readdirSync(vendor + engine).sort()) {
		found[`${engine}/${name}`] = createHash('sha256').update(readFileSync(`${vendor}${engine}/${name}`)).digest('hex');
	}
}
if (process.argv.includes('--write')) {
	writeFileSync(`${vendor}manifest.json`, `${JSON.stringify(found, null, '\t')}\n`);
} else {
	const stated = JSON.parse(readFileSync(`${vendor}manifest.json`, 'utf8'));
	const wrong = [...new Set([...Object.keys(stated), ...Object.keys(found)])].filter((name) => stated[name] !== found[name]);
	if (wrong.length) {
		console.error(`Not as vendor/manifest.json states: ${wrong.join(', ')}`);
		process.exit(1);
	}
}
