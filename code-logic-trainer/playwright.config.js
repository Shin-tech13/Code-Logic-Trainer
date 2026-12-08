// @ts-check
import { defineConfig, devices } from '@playwright/test';
import fs from 'node:fs';
import path from 'node:path';

const projectRoot = process.cwd();
const e2eEnvPath = path.join(projectRoot, '.env.e2e');

if (!fs.existsSync(e2eEnvPath)) {
  throw new Error('Create the gitignored .env.e2e file before running Playwright tests.');
}

for (const line of fs.readFileSync(e2eEnvPath, 'utf8').split(/\r?\n/)) {
  const match = line.match(/^\s*([A-Z_][A-Z0-9_]*)\s*=\s*(.*?)\s*$/);
  if (!match) continue;

  const value = match[2].replace(/^(['"])(.*)\1$/, '$2');
  process.env[match[1]] = value;
}

const databasePath = path.resolve(projectRoot, process.env.DB_DATABASE ?? '');
const localDatabaseDirectory = `${path.resolve(projectRoot, 'database')}${path.sep}`;

if (process.env.APP_ENV !== 'local'
  || process.env.DB_CONNECTION !== 'sqlite'
  || !databasePath.startsWith(localDatabaseDirectory)
  || path.basename(databasePath) !== 'e2e.sqlite') {
  throw new Error('E2E configuration must use APP_ENV=local and database/e2e.sqlite.');
}

export default defineConfig({
  testDir: './e2e',
  outputDir: './test-results',
  fullyParallel: false,
  forbidOnly: !!process.env.CI,
  retries: process.env.CI ? 2 : 0,
  workers: 1,
  reporter: [['list'], ['html', { outputFolder: './playwright-report', open: 'never' }]],
  use: {
    baseURL: 'http://127.0.0.1:8000',
    trace: 'on-first-retry',
  },
  projects: [
    {
      name: 'chromium',
      use: { ...devices['Desktop Chrome'] },
    },
  ],
  webServer: {
    command: 'php artisan migrate --force && php artisan db:seed --class=E2EStudentSeeder --force && php artisan db:seed --class=E2EInstructorSeeder --force && php artisan db:seed --class=E2EGovernanceSeeder --force && php artisan serve --host=127.0.0.1 --port=8000',
    url: 'http://127.0.0.1:8000',
    reuseExistingServer: false,
    timeout: 120_000,
    env: {
      ...process.env,
      APP_ENV: 'local',
      DB_CONNECTION: 'sqlite',
      DB_DATABASE: databasePath,
      APP_CONFIG_CACHE: path.join(projectRoot, 'database', 'e2e-config.php'),
      CACHE_STORE: 'array',
      SESSION_DRIVER: 'file',
      QUEUE_CONNECTION: 'sync',
    },
  },
});
