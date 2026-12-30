import { defineConfig, devices } from '@playwright/test';

export default defineConfig({
	testDir: 'test/browser',
	timeout: 180_000,
	fullyParallel: true,
	workers: process.env.CI ? 2 : 4,
	forbidOnly: !!process.env.CI,
	reporter: process.env.CI ? 'github' : 'list',
	use: { baseURL: 'http://127.0.0.1:8791' },
	webServer: { command: 'node test/browser/server.js 8791', url: 'http://127.0.0.1:8791/test/browser/page.html' },
	projects: [
		{ name: 'chromium', use: devices['Desktop Chrome'] },
		{ name: 'firefox', use: devices['Desktop Firefox'] },
		{ name: 'webkit', use: devices['Desktop Safari'] },
	],
});
