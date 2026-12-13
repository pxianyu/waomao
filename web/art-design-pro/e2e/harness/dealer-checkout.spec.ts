import { execFileSync } from 'node:child_process'
import { resolve } from 'node:path'
import AxeBuilder from '@axe-core/playwright'
import { expect, test } from '@playwright/test'

const root = resolve('../..')
const runId = process.env.HARNESS_RUN_ID!
const endpoint = process.env.HARNESS_DOCKER_ENDPOINT ?? ''
if (!/^(unix:\/\/\/|npipe:\/\/\/\/\.\/pipe\/)/.test(endpoint)) {
  throw new Error('The test must use the isolated local Docker engine.')
}

function database(action: string, ...ids: number[]) {
  const output = execFileSync('docker', [
    '--host', endpoint, 'compose', '-p', 'waimao-harness-' + runId,
    '-f', 'harness/env/compose.yaml',
    'exec', '-T', 'webman', 'php', 'tests/Harness/checkout-browser.php', action, ...ids.map(String)
  ], { cwd: root, encoding: 'utf8', timeout: 15_000 })
  return JSON.parse(output.trim().split(/\r?\n/).at(-1)!)
}

test('dealer confirms the updated price and creates one order from the saved address', async ({ page }, info) => {
  const fixture = database('seed')
  const errors: string[] = []
  page.on('pageerror', error => errors.push(error.message))
  await page.goto('/#/pages/login/index')
  await page.getByLabel('登录名').fill(fixture.owner)
  await page.getByLabel('密码').fill(fixture.password)
  const login = page.waitForResponse(response => response.url().endsWith('/api/dealer/auth/login'))
  await page.getByText('登录', { exact: true }).click()
  expect((await (await login).json()).code).toBe(0)
  await expect(page).toHaveURL(/#\/$/)

  const cartResponse = page.waitForResponse(response => {
    const url = new URL(response.url())
    return url.pathname.endsWith('/api/dealer/cart') && url.searchParams.get('details') === '1'
      && response.request().method() === 'GET'
  }, { timeout: 20_000 })
  await page.goto('/#/pages/dealer/cart?store_id=0')
  expect((await (await cartResponse).json()).code).toBe(0)
  const goToCheckout = page.getByText('去结算', { exact: true })
  await expect(goToCheckout).not.toHaveAttribute('disabled', 'true')
  const [initialPreview] = await Promise.all([
    page.waitForResponse(response => response.url().endsWith('/api/dealer/orders/preview')),
    goToCheckout.click()
  ])
  expect((await initialPreview.json()).code).toBe(0)
  await expect(page.getByRole('heading', { name: '确认订货' })).toBeVisible()
  await expect(page.locator('.checkout-grand')).toHaveText('¥21.75')
  const submit = page.getByText('提交订货', { exact: true })
  await expect(submit).toHaveAttribute('disabled', 'true')
  await page.getByLabel('常用收货地址').selectOption(String(fixture.address))
  await expect(page.locator('.checkout-address-summary')).toContainText('浙江省杭州市西湖区测试路 1 号')
  await expect(submit).not.toHaveAttribute('disabled', 'true')
  await expect(page.locator('.checkout-items')).toContainText('验收订货样品')
  await page.getByLabel('期望交货日期').fill('2099-12-20')
  await page.getByLabel('订单备注').fill('验收备注')
  expect(await page.evaluate(() => document.documentElement.scrollWidth <= document.documentElement.clientWidth + 1)).toBe(true)
  const accessibility = await new AxeBuilder({ page }).include('.dealer-screen')
    .withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa']).analyze()
  await info.attach('checkout-accessibility', { body: JSON.stringify(accessibility.violations), contentType: 'application/json' })
  await page.evaluate(() => document.fonts.ready)
  await page.screenshot({ path: info.outputPath('checkout-review.png'), animations: 'disabled', fullPage: true })
  // A visual mismatch still fails this test. Collect the order and pricing evidence in the same run.
  await expect.soft(page).toHaveScreenshot('checkout.png', {
    animations: 'disabled', fullPage: true, scale: 'device', caret: 'hide', maxDiffPixels: 0
  })

  const posts: number[] = []
  page.on('response', response => {
    if (response.url().endsWith('/api/dealer/orders/submit')) posts.push(response.status())
  })
  const response = () => page.waitForResponse(event => event.url().endsWith('/api/dealer/orders/submit'))
  database('reprice', fixture.tenant, fixture.product)
  const stale = response()
  await submit.click()
  expect((await (await stale).json()).code).toBe(409)
  await expect(page.getByRole('alert')).toContainText('重新预览')
  expect(database('orders', fixture.tenant, fixture.customer)).toEqual([])

  await page.getByText('重新试算', { exact: true }).click()
  await expect(page.getByRole('heading', { name: '价格已更新' })).toBeFocused()
  await expect(page.locator('.checkout-grand')).toHaveText('¥25.50')
  const accepted = response()
  await submit.click()
  const result = await (await accepted).json()
  expect(result.code).toBe(0)
  await expect(page.getByText('已提交审核')).toBeVisible()
  await expect(page.getByText(result.data.sales_no)).toBeVisible()
  await page.getByText('查看本笔订单', { exact: true }).click()
  await expect(page.getByRole('heading', { name: '订货单详情' })).toBeVisible()
  await expect(page.getByText(result.data.sales_no, { exact: true })).toBeVisible()

  const orders = database('orders', fixture.tenant, fixture.customer)
  expect(orders).toHaveLength(1)
  expect(Number(orders[0].id)).toBe(Number(result.data.id))
  expect(orders[0].final_amount).toBe('25.5000')
  const snapshot = JSON.parse(orders[0].dealer_order_snapshot)
  expect(snapshot.address).toContain('西湖区测试路')
  expect(snapshot.requested_date).toBe('2099-12-20')
  expect(orders[0].remark).toBe('验收备注')
  expect(posts).toEqual([200, 200])
  expect(errors).toEqual([])
  expect(accessibility.violations.filter(item => ['critical', 'serious'].includes(item.impact ?? '')).map(item => item.id)).toEqual([])
})
