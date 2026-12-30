// The Emscripten glue of RandomX-bonanza expects CommonJS names when it runs in Node.
import { createRequire } from 'node:module';
import { fileURLToPath } from 'node:url';

globalThis.require ??= createRequire(import.meta.url);
globalThis.__dirname ??= fileURLToPath(new URL('.', import.meta.url));
