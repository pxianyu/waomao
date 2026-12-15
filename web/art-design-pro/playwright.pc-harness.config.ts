import { resolve } from 'node:path'
import { defineConfig } from '@playwright/test'
import harness from './playwright.harness.config'

const evidence = resolve('../../.harness-artifacts', process.env.HARNESS_RUN_ID!)
const baseURL = 'http://127.0.0.1:19734'

export default defineConfig({
  ...harness,
  testDir: './e2e',
  testMatch: 'full-system.spec.ts',
  timeout: 240_000,
  outputDir: resolve(evidence, 'pc-browser'),
  reporter: [['list'], ['junit', { outputFile: resolve(evidence, 'pc-browser.xml') }]],
  projects: [{ name: 'pc', use: { viewport: { width: 1440, height: 900 } } }],
  use: { ...harness.use, baseURL, trace: 'off' },
  webServer: [
    ...(Array.isArray(harness.webServer) ? harness.webServer.slice(0, 1) : []),
    {
      command: 'pnpm exec vite preview --host 127.0.0.1 --port 19734 --strictPort',
      url: baseURL,
      reuseExistingServer: false,
      timeout: 120_000,
      env: { VITE_API_URL: '/', VITE_API_PROXY_URL: 'http://127.0.0.1:19787' }
    }
  ]
})
