import { expect, type Page, test } from '@playwright/test'

const backendUrl = process.env.E2E_BACKEND_URL || 'http://127.0.0.1:8787'

function requiredEnvironment(name: string): string {
  const value = process.env[name]?.trim()
  if (!value) throw new Error(`Missing required environment variable: ${name}`)
  return value
}

function isRecord(value: unknown): value is Record<string, unknown> {
  return typeof value === 'object' && value !== null && !Array.isArray(value)
}

function findPositiveNumber(value: unknown, key: string): number {
  if (!isRecord(value)) return 0
  const direct = Number(value[key] || 0)
  if (direct > 0) return direct
  for (const nested of Object.values(value)) {
    const found = findPositiveNumber(nested, key)
    if (found > 0) return found
  }
  return 0
}

async function clearSession(page: Page): Promise<void> {
  await page.goto('/#/auth/login')
  await page.evaluate(() => {
    localStorage.clear()
    sessionStorage.clear()
  })
  await page.reload()
}

async function submitLogin(page: Page, username: string, password: string): Promise<void> {
  await page.getByPlaceholder(/账号|用户名|username/i).fill(username)
  await page.locator('input[type="password"]').fill(password)
  await page.getByRole('button', { name: /登录|login/i, exact: true }).click()
}

async function loginPlatform(page: Page): Promise<void> {
  await clearSession(page)
  await submitLogin(
    page,
    requiredEnvironment('E2E_PLATFORM_USERNAME'),
    requiredEnvironment('E2E_PLATFORM_PASSWORD')
  )
  await expect(page).toHaveURL(/#\/platform\/selector/, { timeout: 60_000 })
}

async function waitForReady(page: Page): Promise<void> {
  await expect(page.locator('#app-content')).toBeVisible({ timeout: 30_000 })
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

async function currentAccessToken(page: Page): Promise<string> {
  return page.evaluate(() => {
    const isObject = (value: unknown): value is Record<string, unknown> =>
      typeof value === 'object' && value !== null && !Array.isArray(value)
    const findToken = (value: unknown): string => {
      if (!isObject(value)) return ''
      if (typeof value.accessToken === 'string' && value.accessToken) return value.accessToken
      for (const nested of Object.values(value)) {
        const token = findToken(nested)
        if (token) return token
      }
      return ''
    }

    for (const stored of Object.values(localStorage)) {
      let parsed: unknown = null
      try {
        parsed = JSON.parse(stored)
      } catch {
        parsed = null
      }
      const token = findToken(parsed)
      if (token) return token
    }
    return ''
  })
}

async function enterMerchant(page: Page): Promise<string> {
  const tenantKeyword = requiredEnvironment('E2E_TENANT_KEYWORD')
  await page.getByPlaceholder('搜索商户名称/编码/联系人').fill(tenantKeyword)
  await page.getByRole('button', { name: '搜索', exact: true }).click()
  await page
    .getByRole('row')
    .filter({ hasText: tenantKeyword })
    .getByRole('button', { name: '进入商户', exact: true })
    .click()
  await expect(page).toHaveURL(/#\/waimao\/workbench\/dashboard/, { timeout: 60_000 })
  await waitForReady(page)
  const token = await currentAccessToken(page)
  expect(token).not.toBe('')
  return token
}

async function postApi(page: Page, token: string, path: string, data: object): Promise<unknown> {
  const response = await page.request.post(`${backendUrl}${path}`, {
    headers: { Authorization: `Bearer ${token}` },
    data
  })
  expect(response.status()).toBe(200)
  const payload: unknown = await response.json()
  if (isRecord(payload) && typeof payload.code === 'number') {
    expect([0, 200]).toContain(payload.code)
  }
  return payload
}

test.describe.configure({ mode: 'serial' })

test('错误账号不能建立前端会话', async ({ page }) => {
  await clearSession(page)
  const responsePromise = page.waitForResponse(
    (response) => new URL(response.url()).pathname === '/api/auth/login'
  )
  await submitLogin(page, `missing_${Date.now()}`, 'incorrect-password')
  await responsePromise

  await expect(page).toHaveURL(/#\/auth\/login/)
  await expect(page.locator('.el-message').filter({ hasText: '账号或密码错误' })).toBeVisible()
  expect(await currentAccessToken(page)).toBe('')
})

test('客户必填校验阻止空数据提交', async ({ page }) => {
  await loginPlatform(page)
  await enterMerchant(page)
  await page.goto('/#/waimao/customer/list')
  await waitForReady(page)

  let saveRequests = 0
  page.on('request', (request) => {
    if (new URL(request.url()).pathname === '/api/customers/save') saveRequests++
  })
  await page.locator('.head-actions').getByRole('button', { name: '新增', exact: true }).click()
  const dialog = page.locator('.el-dialog:visible').filter({ hasText: '新增客户' }).last()
  await expect(dialog).toBeVisible()
  await dialog.getByRole('button', { name: '保存', exact: true }).click()

  await expect(page.locator('.el-message').filter({ hasText: '客户名称不能为空' })).toBeVisible()
  await expect(dialog).toBeVisible()
  expect(saveRequests).toBe(0)
})

test('已吊销 token 在刷新受保护页面后回到登录页', async ({ page }) => {
  await loginPlatform(page)
  const token = await enterMerchant(page)
  const response = await page.request.post(`${backendUrl}/api/auth/logout`, {
    headers: { Authorization: `Bearer ${token}` }
  })
  expect(response.status()).toBe(200)

  await page.reload()
  await expect(page).toHaveURL(/#\/auth\/login(?:\?|$)/, { timeout: 60_000 })
  expect(await currentAccessToken(page)).toBe('')
})

test('只读客户角色看不到新增按钮且不能进入产品页', async ({ page }) => {
  await loginPlatform(page)
  const adminToken = await enterMerchant(page)
  const suffix = Date.now()
  const username = `e2e_read_customer_${suffix}`
  const password = `E2e!${suffix}`
  let roleId = 0
  let userId = 0

  try {
    const role = await postApi(page, adminToken, '/api/system/roles/save', {
      roleId: 0,
      roleName: `E2E客户只读${suffix}`,
      roleCode: `E2E_CUSTOMER_READ_${suffix}`,
      description: '浏览器权限边界测试',
      dataScope: 'SELF',
      enabled: true
    })
    roleId = findPositiveNumber(role, 'roleId')
    expect(roleId).toBeGreaterThan(0)
    await postApi(page, adminToken, '/api/system/roles/permissions/save', {
      roleId,
      permissions: ['waimao.page.custom_list', 'waimao.page.custom_list.view']
    })
    const user = await postApi(page, adminToken, '/api/system/users/save', {
      id: 0,
      username,
      password,
      name: 'E2E客户只读',
      bumen_id: 0,
      juese_id: roleId,
      enabled: true
    })
    userId = findPositiveNumber(user, 'id')
    expect(userId).toBeGreaterThan(0)

    await clearSession(page)
    await submitLogin(page, username, password)
    await expect(page).toHaveURL(/#\/waimao\/customer\/list/, { timeout: 60_000 })
    await waitForReady(page)
    await expect(page.locator('.head-actions').getByRole('button', { name: '新增' })).toHaveCount(0)

    const restrictedToken = await currentAccessToken(page)
    const customers = await page.request.get(`${backendUrl}/api/customers`, {
      headers: { Authorization: `Bearer ${restrictedToken}` }
    })
    const products = await page.request.get(`${backendUrl}/api/products`, {
      headers: { Authorization: `Bearer ${restrictedToken}` }
    })
    expect(customers.status()).toBe(200)
    expect(products.status()).toBe(403)

    let productListRequests = 0
    page.on('request', (request) => {
      if (new URL(request.url()).pathname === '/api/products') productListRequests++
    })
    await page.goto('/#/waimao/product/list')
    await expect(page.getByText('抱歉，您访问的页面不存在')).toBeVisible()
    expect(productListRequests).toBe(0)
  } finally {
    if (userId > 0) {
      await postApi(page, adminToken, '/api/system/users/delete', { ids: String(userId) })
    }
    if (roleId > 0) {
      await postApi(page, adminToken, '/api/system/roles/delete', { ids: String(roleId) })
    }
  }
})
