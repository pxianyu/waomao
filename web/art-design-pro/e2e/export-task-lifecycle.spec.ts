import { execFileSync } from 'node:child_process'
import { fileURLToPath } from 'node:url'
import { expect, type Page, test } from '@playwright/test'

const backendUrl = process.env.E2E_BACKEND_URL || 'http://127.0.0.1:8787'
const fixtureScript = fileURLToPath(
  new URL('../../../backend/tests/bin/e2e-export-task-fixture.php', import.meta.url)
)

function requiredEnvironment(name: string): string {
  const value = process.env[name]?.trim()
  if (!value) throw new Error(`Missing required environment variable: ${name}`)
  return value
}

function cleanupTask(taskId: number): void {
  execFileSync(process.env.PHP_BINARY || 'php', [fixtureScript, String(taskId)], {
    encoding: 'utf8',
    env: process.env
  })
}

async function currentAccessToken(page: Page): Promise<string> {
  return page.evaluate(() => {
    const findToken = (value: unknown): string => {
      if (!value || typeof value !== 'object' || Array.isArray(value)) return ''
      const record = value as Record<string, unknown>
      if (typeof record.accessToken === 'string' && record.accessToken) return record.accessToken
      for (const nested of Object.values(record)) {
        const token = findToken(nested)
        if (token) return token
      }
      return ''
    }
    for (const stored of Object.values(localStorage)) {
      try {
        const token = findToken(JSON.parse(stored))
        if (token) return token
      } catch {
        continue
      }
    }
    return ''
  })
}

async function loginAndEnterMerchant(page: Page, tenantKeyword: string): Promise<string> {
  await page.goto('/#/auth/login')
  await page.evaluate(() => {
    localStorage.clear()
    sessionStorage.clear()
  })
  await page.reload()
  await page
    .getByPlaceholder(/账号|用户名|username/i)
    .fill(requiredEnvironment('E2E_PLATFORM_USERNAME'))
  await page.locator('input[type="password"]').fill(requiredEnvironment('E2E_PLATFORM_PASSWORD'))
  await page.getByRole('button', { name: /登录|login/i, exact: true }).click()
  await expect(page).toHaveURL(/#\/platform\/selector/, { timeout: 60_000 })

  await page.getByPlaceholder('搜索商户名称/编码/联系人').fill(tenantKeyword)
  await page.getByRole('button', { name: '搜索', exact: true }).click()
  const menusResponse = page.waitForResponse(
    (response) =>
      new URL(response.url()).pathname === '/api/system/menus' && response.status() === 200,
    { timeout: 60_000 }
  )
  await page
    .getByRole('row')
    .filter({ hasText: tenantKeyword })
    .getByRole('button', { name: '进入商户', exact: true })
    .click()
  await expect(page).toHaveURL(/#\/waimao\/workbench\/dashboard/, { timeout: 60_000 })
  await menusResponse
  await expect(page.locator('#app-content')).toBeVisible()
  await page.waitForFunction(
    () =>
      [...document.querySelectorAll<HTMLElement>('.el-loading-mask')].every((element) => {
        const style = getComputedStyle(element)
        const bounds = element.getBoundingClientRect()
        return (
          style.display === 'none' ||
          style.visibility === 'hidden' ||
          Number(style.opacity) === 0 ||
          bounds.width === 0 ||
          bounds.height === 0
        )
      }),
    undefined,
    { timeout: 30_000 }
  )
  const token = await currentAccessToken(page)
  expect(token).not.toBe('')
  return token
}

test('报表导出任务可从任务中心完成并下载真实 CSV', async ({ page }) => {
  const tenantKeyword = requiredEnvironment('E2E_TENANT_KEYWORD')
  let taskId = 0
  const runtimeErrors: string[] = []
  page.on('console', (message) => {
    if (message.type() === 'error') runtimeErrors.push(message.text())
  })
  page.on('pageerror', (error) => runtimeErrors.push(error.message))
  page.on('response', (response) => {
    if (response.status() >= 500) runtimeErrors.push(`${response.status()} ${response.url()}`)
  })

  try {
    const token = await loginAndEnterMerchant(page, tenantKeyword)
    const createResponse = await page.request.post(
      `${backendUrl}/api/reports/employee-performance/export-all`,
      { headers: { Authorization: `Bearer ${token}` }, data: {} }
    )
    expect(createResponse.status()).toBe(200)
    const created = (await createResponse.json()) as { code?: number; data?: { id?: number } }
    expect(created.code).toBe(0)
    taskId = Number(created.data?.id || 0)
    expect(taskId).toBeGreaterThan(0)

    const sidebar = page.locator('.layout-sidebar')
    const systemMenuTitle = sidebar.locator('.el-sub-menu__title').filter({ hasText: '系统管理' })
    await systemMenuTitle.click()
    await systemMenuTitle.locator('..').getByText('导出任务', { exact: true }).click()
    await expect(page).toHaveURL(/#\/waimao\/(?:system|permission-source\/\d+)\/export-tasks/)
    await expect(page.getByRole('heading', { name: '导出任务', exact: true })).toBeVisible()
    const taskRow = page
      .getByRole('row')
      .filter({ has: page.getByRole('cell', { name: String(taskId), exact: true }) })
    await expect(taskRow).toBeVisible()

    await expect
      .poll(
        async () => {
          const response = await page.request.get(`${backendUrl}/api/export-tasks?limit=100`, {
            headers: { Authorization: `Bearer ${token}` }
          })
          const payload = (await response.json()) as {
            data?: { records?: Array<{ id?: number; status?: string }> }
          }
          return payload.data?.records?.find((row) => Number(row.id) === taskId)?.status || ''
        },
        { timeout: 60_000, intervals: [200, 500, 1000] }
      )
      .toBe('SUCCESS')

    const refreshResponse = page.waitForResponse(
      (response) =>
        new URL(response.url()).pathname === '/api/export-tasks' &&
        response.request().method() === 'GET'
    )
    await page.getByRole('button', { name: '刷新', exact: true }).click()
    await refreshResponse
    await expect(taskRow).toContainText('已完成')

    const downloadPromise = page.waitForEvent('download')
    await taskRow.getByRole('button', { name: '下载', exact: true }).click()
    const download = await downloadPromise
    expect(download.suggestedFilename()).toMatch(/\.csv$/i)
    const stream = await download.createReadStream()
    const chunks: Buffer[] = []
    for await (const chunk of stream) chunks.push(Buffer.from(chunk))
    const body = Buffer.concat(chunks)
    expect(body.subarray(0, 3).toString('hex').toUpperCase()).toBe('EFBBBF')
    expect(body.length).toBeGreaterThan(3)
    expect(runtimeErrors).toEqual([])
  } finally {
    if (taskId > 0) cleanupTask(taskId)
  }
})
