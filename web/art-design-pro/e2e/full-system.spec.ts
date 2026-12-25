import { writeFile } from 'node:fs/promises'
import { expect, type Page, type TestInfo, test } from '@playwright/test'

type MenuNode = {
  path?: string
  component?: string
  children?: MenuNode[]
  meta?: { title?: string }
}

type MenuRoute = {
  path: string
  title: string
}

type RuntimeProblems = {
  consoleErrors: string[]
  pageErrors: string[]
  serverErrors: string[]
}

const backendUrl = process.env.E2E_BACKEND_URL || 'http://127.0.0.1:8787'

function requiredEnvironment(name: string): string {
  const value = process.env[name]?.trim()
  if (!value) {
    throw new Error(`Missing required environment variable: ${name}`)
  }
  return value
}

function monitorRuntime(page: Page): RuntimeProblems {
  const problems: RuntimeProblems = { consoleErrors: [], pageErrors: [], serverErrors: [] }
  page.on('console', (message) => {
    if (message.type() === 'error') problems.consoleErrors.push(message.text())
  })
  page.on('pageerror', (error) => problems.pageErrors.push(error.message))
  page.on('response', (response) => {
    if (response.status() >= 500) {
      problems.serverErrors.push(
        `${response.status()} ${response.request().method()} ${response.url()}`
      )
    }
  })
  return problems
}

async function resetAndLogin(page: Page): Promise<void> {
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
  await expect(page.locator('#app-content').getByText('选择商户', { exact: true })).toBeVisible()
}

async function navigateHash(page: Page, path: string, expectedTitle = ''): Promise<void> {
  const target = path.startsWith('/') ? path : `/${path}`
  await page.evaluate((route) => {
    window.location.hash = `#${route}`
  }, target)
  await expect.poll(() => new URL(page.url()).hash).toBe(`#${target}`)
  if (expectedTitle !== '') {
    await expect.poll(() => page.title(), { timeout: 30_000 }).toContain(expectedTitle)
  }
  await expect(page).not.toHaveURL(/#\/(?:403|500)(?:\?|$)/)
  await waitForSurfaceReady(page)
}

async function waitForSurfaceReady(page: Page): Promise<void> {
  await expect(page.locator('#app-content')).toBeVisible({ timeout: 30_000 })
  await page.waitForTimeout(250)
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
}

function unwrapMenus(payload: unknown): MenuNode[] {
  if (Array.isArray(payload)) return payload as MenuNode[]
  if (!payload || typeof payload !== 'object') return []
  const record = payload as Record<string, unknown>
  for (const key of ['data', 'menus', 'records']) {
    const value = record[key]
    if (Array.isArray(value)) return value as MenuNode[]
    if (value && typeof value === 'object') {
      const nested = unwrapMenus(value)
      if (nested.length > 0) return nested
    }
  }
  return []
}

function fullPath(path: string, parent: string): string {
  if (!path) return ''
  if (path.startsWith('/')) return path
  if (!parent) return `/${path}`
  return `${parent.replace(/\/$/, '')}/${path.replace(/^\//, '')}`
}

function leafRoutes(nodes: MenuNode[], parent = ''): MenuRoute[] {
  const routes: MenuRoute[] = []
  for (const node of nodes) {
    const path = fullPath(node.path || '', parent)
    const children = Array.isArray(node.children) ? node.children : []
    if (children.length > 0) routes.push(...leafRoutes(children, path))
    if (children.length === 0 && path && node.component && !/^https?:/i.test(path))
      routes.push({ path, title: String(node.meta?.title || '') })
  }
  return [...new Map(routes.map((route) => [route.path, route])).values()]
}

async function currentAccessToken(page: Page): Promise<string> {
  return page.evaluate(() => {
    const findToken = (value: unknown): string => {
      if (!value || typeof value !== 'object') return ''
      const record = value as Record<string, unknown>
      if (typeof record.accessToken === 'string' && record.accessToken) return record.accessToken
      for (const nested of Object.values(record)) {
        const token = findToken(nested)
        if (token) return token
      }
      return ''
    }

    for (const value of Object.values(localStorage)) {
      let parsed: unknown = null
      try {
        parsed = JSON.parse(value)
      } catch {
        parsed = null
      }
      const token = findToken(parsed)
      if (token) return token
    }
    return ''
  })
}

async function attachProblems(
  testInfo: TestInfo,
  problems: RuntimeProblems,
  visited: string[]
): Promise<void> {
  const path = testInfo.outputPath('full-system-results.json')
  await writeFile(path, JSON.stringify({ visited, ...problems }, null, 2))
  await testInfo.attach('full-system-results.json', {
    path,
    contentType: 'application/json'
  })
}

test.describe.configure({ mode: 'serial' })

test('@smoke every public static page renders', async ({ page }, testInfo) => {
  const problems = monitorRuntime(page)
  const routes = [
    { path: '/auth/login', marker: /登录|login/i },
    { path: '/auth/register', marker: /注册体验账号/ },
    { path: '/403', marker: /没有权限访问该页面/ },
    { path: '/500', marker: /服务器发生错误/ }
  ]

  for (const route of routes) {
    await page.goto(`/#${route.path}`)
    await expect.poll(() => new URL(page.url()).hash).toBe(`#${route.path}`)
    await expect(page.locator('#app')).toContainText(route.marker)
  }

  await page.goto('/#/__e2e_missing_page__')
  await expect
    .poll(() => new URL(page.url()).hash)
    .toBe('#/auth/login?redirect=/__e2e_missing_page__')

  await resetAndLogin(page)
  await page.evaluate(() => {
    window.location.hash = '#/__e2e_missing_page__'
  })
  await expect(page.locator('#app')).toContainText(/访问的页面不存在/)

  await testInfo.attach('public-static-results.json', {
    body: Buffer.from(
      JSON.stringify(
        {
          visited: [
            ...routes.map((route) => route.path),
            'unauthenticated:/__e2e_missing_page__',
            'authenticated:/__e2e_missing_page__'
          ],
          ...problems
        },
        null,
        2
      )
    ),
    contentType: 'application/json'
  })
  expect(problems.consoleErrors).toEqual([])
  expect(problems.pageErrors).toEqual([])
  expect(problems.serverErrors).toEqual([])
})

test('@smoke platform login and readonly navigation', async ({ page }) => {
  const problems = monitorRuntime(page)
  await resetAndLogin(page)

  for (const route of [
    { path: '/platform/dashboard', title: '平台首页' },
    { path: '/platform/tenants', title: '租户管理' },
    { path: '/platform/packages', title: '套餐管理' },
    { path: '/platform/settings', title: '系统设置' },
    { path: '/platform/maintenance', title: '运维工具' },
    { path: '/platform/operation-log', title: '操作日志' }
  ]) {
    await test.step(route.path, () => navigateHash(page, route.path, route.title))
  }

  expect(problems.pageErrors).toEqual([])
  expect(problems.serverErrors).toEqual([])
})

test('@full platform, merchant full menu and mobile acceptance', async ({ page }, testInfo) => {
  const problems = monitorRuntime(page)
  const visited: string[] = []
  await resetAndLogin(page)

  const platformToken = await currentAccessToken(page)
  expect(platformToken).not.toBe('')
  const platformOnMerchantApi = await page.request.get(`${backendUrl}/api/user/info`, {
    headers: { Authorization: `Bearer ${platformToken}` }
  })
  expect(platformOnMerchantApi.status()).toBe(403)

  const tenantKeyword = requiredEnvironment('E2E_TENANT_KEYWORD')
  const tenantSearchResponse = page.waitForResponse(
    (response) =>
      new URL(response.url()).pathname === '/api/platform/tenants' && response.status() === 200
  )
  await page.getByPlaceholder('搜索商户名称/编码/联系人').fill(tenantKeyword)
  await page.getByRole('button', { name: '搜索', exact: true }).click()
  await tenantSearchResponse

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
  await expect(page).toHaveURL(/#\/waimao\/dms-overview\/workbench/, { timeout: 60_000 })
  await expect(page.locator('.el-popover').filter({ hasText: '点击这里查看' })).toHaveCount(0)
  const menus = unwrapMenus(await (await menusResponse).json())
  const routes = leafRoutes(menus)
  expect(routes.length).toBeGreaterThanOrEqual(Number(process.env.E2E_MIN_MENU_PAGES || 50))

  const merchantToken = await currentAccessToken(page)
  expect(merchantToken).not.toBe('')
  expect(merchantToken).not.toBe(platformToken)
  const merchantOnPlatformApi = await page.request.get(`${backendUrl}/api/platform/user/info`, {
    headers: { Authorization: `Bearer ${merchantToken}` }
  })
  expect(merchantOnPlatformApi.status()).toBe(403)

  for (const route of routes) {
    await test.step(route.path, () => navigateHash(page, route.path, route.title))
    visited.push(route.path)
    if (route.path === '/waimao/report/sales-details') {
      const filterLabels = page.locator('#app-content .el-form-item__label')
      await expect(filterLabels.filter({ hasText: '订单备注' })).toBeVisible()
      await expect(filterLabels.filter({ hasText: '报价单备注' })).toHaveCount(0)
    }
  }

  await page.setViewportSize({ width: 390, height: 844 })
  await navigateHash(page, '/waimao/dms-overview/workbench', '经营工作台')
  const horizontalOverflow = await page.evaluate(
    () => document.documentElement.scrollWidth - window.innerWidth
  )
  expect(horizontalOverflow).toBeLessThanOrEqual(1)
  await testInfo.attach('merchant-mobile.png', {
    body: await page.screenshot({ fullPage: true, path: testInfo.outputPath('mobile.png') }),
    contentType: 'image/png'
  })

  await page.setViewportSize({ width: 1440, height: 900 })
  await page.locator('img[alt="avatar"]').first().click()
  await page.getByRole('button', { name: '平台管理', exact: true }).click()
  await expect(page).toHaveURL(/#\/platform\/selector/)
  await waitForSurfaceReady(page)
  await expect(page.locator('#app-content').getByText('选择商户', { exact: true })).toBeVisible()
  await testInfo.attach('platform-return.png', {
    body: await page.screenshot({ fullPage: true, path: testInfo.outputPath('return.png') }),
    contentType: 'image/png'
  })

  for (const path of [
    '/admin/health',
    '/admin/system/db_ops/page',
    '/app/admin/',
    '/app/admin/database/status'
  ]) {
    const response = await page.request.get(`${backendUrl}${path}`)
    expect(response.status(), path).toBe(404)
  }

  await attachProblems(testInfo, problems, visited)
  expect(problems.consoleErrors).toEqual([])
  expect(problems.pageErrors).toEqual([])
  expect(problems.serverErrors).toEqual([])
})

async function loginMerchant(page: Page) {
  await page.goto('/#/auth/login')
  await page
    .getByPlaceholder(/账号|用户名|username/i)
    .fill(requiredEnvironment('E2E_MERCHANT_USERNAME'))
  await page.locator('input[type="password"]').fill(requiredEnvironment('E2E_MERCHANT_PASSWORD'))
  await page.getByRole('button', { name: '登录', exact: true }).click()
  await expect(page).toHaveURL(/#\/waimao\/dms-overview\/workbench/, { timeout: 30_000 })
}

test('merchant confirms and ships a split warehouse order', async ({ page, request }, info) => {
  const { database } = await import('./harness/database')
  const fixture = database('split')
  const login = await request.post(backendUrl + '/api/dealer/auth/login', {
    data: { username: fixture.owner, password: fixture.password }
  })
  const account = await login.json()
  expect(account.code).toBe(0)
  const headers = { Authorization: 'Bearer ' + account.data.token }
  const items = [
    { product_id: fixture.product, quantity: 1 },
    { product_id: fixture.second, quantity: 2 }
  ]
  const preview = await request.post(backendUrl + '/api/dealer/orders/preview', {
    headers,
    data: { store_id: 0, items }
  })
  const quote = await preview.json()
  expect(quote.code).toBe(0)
  const submitted = await request.post(backendUrl + '/api/dealer/orders/submit', {
    headers,
    data: {
      store_id: 0,
      items,
      preview_key: quote.data.preview_key,
      request_id: crypto.randomUUID(),
      delivery: 'PICKUP',
      recipient: '分仓验收',
      phone: '13800000000'
    }
  })
  const order = await submitted.json()
  expect(order.code).toBe(0)
  await loginMerchant(page)
  const dialog = page.locator('.el-dialog:visible')
  async function openOrderAction(route: string, name: string) {
    await page.goto('/#/waimao/' + route + '?id=' + order.data.id)
    await dialog.locator('.el-dialog__headerbtn').click()
    await expect(dialog).toBeHidden()
    await page.getByRole('button', { name, exact: true }).click()
  }
  async function selectWarehouse(index: number, name: string) {
    const select = dialog.locator('.el-select').nth(index)
    await select.click()
    const list = await select.getByRole('combobox').getAttribute('aria-controls')
    await page
      .locator('#' + list)
      .getByRole('option', { name })
      .click()
  }
  async function submit(action: string) {
    const response = page.waitForResponse((r) => r.url().endsWith('/api/dealer-orders/' + action))
    await dialog.locator('.el-button--primary').click()
    const result = await (await response).json()
    expect(result.code, result.msg).toBe(0)
    await expect(dialog).toBeHidden()
  }
  await openOrderAction('dms-trade/orders', '确认')
  await selectWarehouse(0, fixture.warehouses.product)
  await selectWarehouse(1, fixture.warehouses.second)
  await submit('confirm')
  await openOrderAction('dms-supply/shipments', '发货')
  await selectWarehouse(0, fixture.warehouses.second)
  await expect(dialog.locator('.el-table__row')).toHaveCount(1)
  await expect(dialog.locator('.el-table__row')).toContainText('split-' + fixture.product)
  await dialog.getByRole('spinbutton').fill('2')
  await dialog.getByRole('spinbutton').blur()
  await dialog.screenshot({ path: info.outputPath('split-shipment.png') })
  await submit('ship')
  await expect(page.getByText('部分发货', { exact: true }).first()).toBeVisible()
  await page.getByRole('button', { name: '发货', exact: true }).click()
  await expect(dialog.locator('.el-table__row')).toHaveCount(1)
  await expect(dialog.locator('.el-select')).toContainText(fixture.warehouses.product)
})

test('merchant schedules next customer review', async ({ page }, info) => {
  await loginMerchant(page)
  await page.getByText('开店与首单指引', { exact: true }).click()
  await expect(page.getByText(/商品与价格/).last()).toBeVisible()
  await expect(page.getByText(/按启用门店/)).toBeVisible({ timeout: 15000 })
  await page.getByText('待维护客户', { exact: true }).click()
  await expect(page.getByText('维护覆盖率', { exact: true })).toBeVisible()
  await page.keyboard.press('Escape')
  await expect(page.getByText('维护覆盖率', { exact: true })).toBeHidden()
  const care = '/api/customers/care'
  const report = page.waitForResponse((response) => new URL(response.url()).pathname.endsWith(care))
  await page.getByText('客户经营', { exact: true }).click()
  expect((await (await report).json()).code).toBe(0)
  await page.getByText('维护客户', { exact: true }).first().click()
  const risk = page.locator('textarea[aria-label="风险及原因"]').last()
  await risk.fill('原交期延后')
  const status = page.locator('.el-form-item').filter({ hasText: '风险处理状态' }).last()
  await status.locator('.el-select').click()
  await page.getByRole('option', { name: '已恢复' }).click()
  await risk.fill('新订单缺货')
  await expect(status).toContainText('待核实')
  await risk.fill('')
  await page.locator('.el-form-item').filter({ hasText: '客户分级' }).locator('.el-select').click()
  await page.getByRole('option', { name: '核心客户' }).click()
  await expect(page.getByText('保存跟进并安排提醒', { exact: true })).toBeVisible()
  await page.getByLabel('跟进结果', { exact: true }).last().fill('待补充库存')
  await page.getByText('存草稿', { exact: true }).click()
  await page.getByText('关闭', { exact: true }).last().click()
  await expect(page.getByText('存草稿', { exact: true })).toBeHidden()
  await page.getByText('维护客户', { exact: true }).first().click()
  await expect(page.getByLabel('跟进结果', { exact: true }).last()).toHaveValue('待补充库存')
  for (const label of ['经营现状', '需求或问题', '提供的方案', '跟进结果', '下次事项']) {
    await page.getByLabel(label, { exact: true }).last().fill('确认库存与下一次采购计划')
  }
  const saved = page.waitForResponse(
    (response) =>
      new URL(response.url()).pathname.endsWith(care) && response.request().method() === 'POST'
  )
  await page.getByText('保存跟进并安排提醒', { exact: true }).click()
  expect((await (await saved).json()).code).toBe(0)
  await expect(page.getByText('保存跟进并安排提醒', { exact: true })).toBeHidden()
  expect(
    await page.evaluate(() => document.documentElement.scrollWidth - innerWidth)
  ).toBeLessThanOrEqual(1)
  await page.screenshot({ path: info.outputPath('customer-care.png') })
})
