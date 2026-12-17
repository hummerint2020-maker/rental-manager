import { defineConfig, devices } from '@playwright/test';

// PLAN T11.6: the journeys in e2e/ run against a real WordPress site that CI prepares and serves
// (bin/e2e-wordpress.php and bin/e2e-router.php); RM_E2E_URL says where.
export default defineConfig({
  testDir: './e2e',
  fullyParallel: false,
  workers: 1,
  forbidOnly: !!process.env.CI,
  retries: 0,
  timeout: 60_000,
  reporter: 'list',
  outputDir: '../tests/artifacts/frontend-e2e',
  use: {
    baseURL: process.env.RM_E2E_URL ?? 'http://127.0.0.1:8889',
    locale: 'ar-EG',
    timezoneId: 'Africa/Cairo',
    trace: 'retain-on-failure',
    ...devices['Desktop Chrome'],
  },
});
