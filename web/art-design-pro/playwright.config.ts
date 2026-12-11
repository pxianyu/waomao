import { defineConfig } from '@playwright/test'

const repositoryRoot = '../..'

export default defineConfig({
  testDir: './e2e',
  testIgnore: '**/harness/**',
  fullyParallel: false,
  forbidOnly: Boolean(process.env.CI),
  retries: process.env.CI ? 1 : 0,
  workers: 1,
  timeout: 15 * 60 * 1000,
  expect: {
    timeout: 15 * 1000
  },
  reporter: [
    ['line'],
    ['json', { outputFile: `${repositoryRoot}/test-results/e2e-results.json` }],
    ['html', { outputFolder: `${repositoryRoot}/test-results/e2e-report`, open: 'never' }]
  ],
  outputDir: `${repositoryRoot}/test-results/e2e-artifacts`,
  use: {
    baseURL: process.env.E2E_BASE_URL || 'http://127.0.0.1:3006',
    headless: process.env.E2E_HEADLESS !== 'false',
    viewport: { width: 1440, height: 900 },
    actionTimeout: 15 * 1000,
    navigationTimeout: 30 * 1000,
    trace: 'retain-on-failure',
    screenshot: 'only-on-failure',
    video: 'retain-on-failure'
  },
  projects: [
    {
      name: 'chromium',
      use: { browserName: 'chromium', channel: 'chrome' }
    }
  ]
})
