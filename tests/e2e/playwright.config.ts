import { defineConfig } from '@playwright/test';

// PRD §7: Playwright E2E for the main flows. P1: retail checkout (AC-1.4, AC-1.11).
// Local: `bash bin/local.sh start`, then `npm test` here.
// Staging: BASE_URL=https://staging.example npm test (never production: it places orders).
export default defineConfig({
	testDir: '.',
	timeout: 90_000,
	retries: 0,
	reporter: [['list']],
	use: {
		baseURL: process.env.BASE_URL ?? 'http://127.0.0.1:8080',
		locale: 'fa-IR',
		trace: 'retain-on-failure',
	},
});
