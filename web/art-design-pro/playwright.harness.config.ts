import { resolve } from 'node:path'
import { defineConfig, devices } from '@playwright/test'

const runId = process.env.HARNESS_RUN_ID ?? ''
if (!/^[a-z0-9][a-z0-9-]{5,31}$/.test(runId) || !process.env.HARNESS_DOCKER_ENDPOINT) {
  throw new Error('Start an isolated browser run through harness/env/run.ps1.')
}

const navigation = process.env.HARNESS_BROWSER_SUITE === 'navigation'
const suite = navigation ? 'navigation' : 'browser'
const baseURL = 'http://127.0.0.1:19733'
const evidence = resolve('../../.harness-artifacts', runId)

export default defineConfig({
  testDir: './e2e/harness',
  testMatch: navigation ? 'navigation.spec.ts' : 'dealer-checkout.spec.ts',
  forbidOnly: true,
  updateSnapshots: 'none',
  snapshotPathTemplate: '{testDir}/snapshots/{platform}/{projectName}/{arg}{ext}',
  retries: 0,
  workers: 1,
  outputDir: resolve(evidence, suite),
  reporter: [['list'], ['junit', { outputFile: resolve(evidence, suite + '.xml') }]],
  webServer: [
    {
      command: 'node harness/env/browser-proxy.mjs',
      cwd: resolve('../..'),
      url: 'http://127.0.0.1:19787/health',
      reuseExistingServer: false
    },
    {
      command: 'pnpm exec uni --host 127.0.0.1 --port 19733 --strictPort',
      cwd: resolve('../h5'),
      url: baseURL,
      reuseExistingServer: false,
      timeout: 120_000,
      env: {
        VITE_SERVER_BASEURL: 'http://127.0.0.1:19787',
        VITE_APP_PROXY_ENABLE: 'true',
        SKIP_OPEN_DEVTOOLS: 'true'
      }
    }
  ],
  timeout: 75_000,
  use: { baseURL, locale: 'zh-CN', timezoneId: 'Asia/Shanghai', trace: navigation ? 'off' : 'on' },
  projects: [
    {
      name: 'desktop',
      use: { ...devices['Desktop Chrome'], viewport: { width: 1440, height: 900 } }
    },
    { name: 'mobile', use: { ...devices['Pixel 7'], browserName: 'chromium' } }
  ]
})
