import { expect, test } from '@playwright/test'

function requiredEnvironment(name: string): string {
  const value = process.env[name]?.trim()
  if (!value) throw new Error(`Missing required environment variable: ${name}`)
  return value
}

test('@maintenance platform database and menu maintenance run through the UI', async ({ page }) => {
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

  await page.goto('/#/platform/maintenance')
  const statusResponsePromise = page.waitForResponse(
    (response) =>
      new URL(response.url()).pathname === '/api/platform/maintenance/database-status' &&
      response.request().method() === 'GET',
    { timeout: 60_000 }
  )
  await page.getByRole('button', { name: '检查数据库', exact: true }).click()
  const statusResponse = await statusResponsePromise
  expect(statusResponse.status()).toBe(200)
  await expect(page.getByText('数据库状态检查完成', { exact: true })).toBeVisible()

  const statusResult = JSON.parse(await page.locator('textarea').inputValue()) as Record<
    string,
    unknown
  >
  expect(Number(statusResult.providerCount)).toBeGreaterThanOrEqual(2)

  const databaseResponsePromise = page.waitForResponse(
    (response) =>
      new URL(response.url()).pathname === '/api/platform/maintenance/database' &&
      response.request().method() === 'POST',
    { timeout: 120_000 }
  )
  await page.getByRole('button', { name: '更新数据库', exact: true }).click()
  await expect(
    page.getByText('将执行已注册的数据库迁移和基础数据同步，是否继续？', { exact: true })
  ).toBeVisible()
  await page.getByRole('button', { name: '确定', exact: true }).click()
  const databaseResponse = await databaseResponsePromise
  expect(databaseResponse.status()).toBe(200)
  await expect(page.getByText('数据库更新完成', { exact: true })).toBeVisible()

  const databaseResult = JSON.parse(await page.locator('textarea').inputValue()) as Record<
    string,
    unknown
  >
  expect(Number(databaseResult.providerCount)).toBeGreaterThanOrEqual(2)

  const responsePromise = page.waitForResponse(
    (response) =>
      new URL(response.url()).pathname === '/api/platform/maintenance/menu' &&
      response.request().method() === 'POST',
    { timeout: 60_000 }
  )
  await page.getByRole('button', { name: '更新菜单', exact: true }).click()
  const response = await responsePromise
  expect(response.status()).toBe(200)
  await expect(page.getByText('菜单更新完成', { exact: true })).toBeVisible()

  const result = JSON.parse(await page.locator('textarea').inputValue()) as Record<string, unknown>
  expect(Number(result.merchantPageCount)).toBeGreaterThanOrEqual(82)
  expect(Number(result.merchantActionCount)).toBeGreaterThanOrEqual(361)
})
