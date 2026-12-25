import { expect, test, type Page } from '@playwright/test'
import { database } from './database'

async function login(page: Page, username: string, password: string, staff: boolean) {
  await page.goto('/#/pages/login/index' + (staff ? '?staff=1' : ''))
  await page.getByLabel('登录名').fill(username)
  await page.getByLabel('密码').fill(password)
  await page.getByText('登录', { exact: true }).click()
  await expect(page).toHaveURL(staff ? /#\/pages\/staff\/index/ : /#\/$/)
}

async function openPage(page: Page, route: string, api: string) {
  await test.step(route, async () => {
    const loaded = page.waitForResponse(
      (response) => new URL(response.url()).pathname.endsWith('/api/' + api),
      { timeout: 12_000 }
    )
    await page.goto('/#/pages/' + route)
    const response = await loaded
    expect(response.status()).toBe(200)
    expect((await response.json()).code).toBe(0)
    await expect(page.locator('.dealer-screen:visible').last()).toBeVisible()
    await expect
      .poll(() => page.evaluate(() => document.documentElement.scrollWidth - innerWidth))
      .toBeLessThanOrEqual(1)
  })
}

test('dealer account and trading pages load authorized data', async ({ page }, info) => {
  test.setTimeout(180_000)
  const fixture = database('seed')
  const errors: string[] = []
  page.on('pageerror', (error) => errors.push(error.message))
  await login(page, fixture.owner, fixture.password, false)
  const pages = {
    ordering: 'catalog',
    product: 'catalog',
    addresses: 'addresses',
    members: 'members',
    contact: 'contact',
    quotes: 'quotes',
    rfqs: 'rfqs',
    statistics: 'purchase-statistics',
    billing: 'reports',
    orders: 'orders',
    'after-sales': 'orders/returns',
    'digital-catalogs': 'digital-catalogs',
    'trade-documents': 'trade-documents',
    notices: 'profile',
    'quick-order': 'profile',
    'purchase-lists': 'purchase-lists'
  }
  for (const [name, api] of Object.entries(pages)) {
    const query = name === 'product' ? '&product_id=' + fixture.product : ''
    await openPage(page, 'dealer/' + name + '?store_id=0' + query, 'dealer/' + api)
    await page.screenshot({ path: info.outputPath(name + '.png') })
  }
  expect(errors).toEqual([])
})

test('merchant staff opens business dashboard', async ({ page }, info) => {
  test.setTimeout(120_000)
  const report = page.waitForResponse((response) =>
    new URL(response.url()).pathname.endsWith('/api/dealer-orders/report')
  )
  await login(page, process.env.E2E_MERCHANT_USERNAME!, process.env.E2E_MERCHANT_PASSWORD!, true)
  expect((await (await report).json()).code).toBe(0)
  await expect(page.getByText('业务工作台', { exact: true }).first()).toBeVisible()
  await page.screenshot({ path: info.outputPath('staff.png') })
  const pages = {
    access: 'user/access',
    assisted: 'dealer-orders/options',
    prospects: 'customers/meta',
    finance: 'dealer-finance/vouchers',
    supply: 'stores',
    tasks: 'workbench/tasks',
    'after-sale': 'dealer-orders/returns'
  }
  for (const [name, api] of Object.entries(pages)) {
    await openPage(page, 'staff/' + name, api)
    await page.screenshot({ path: info.outputPath(name + '.png') })
  }
})

async function submit(page: Page, label: string, path: string) {
  const [response] = await Promise.all([
    page.waitForResponse(
      (r) => r.request().method() === 'POST' && new URL(r.url()).pathname.endsWith('/api/' + path),
      { timeout: 15_000 }
    ),
    page.getByText(label, { exact: true }).last().click({ timeout: 12_000 })
  ])
  const payload = await response.json()
  expect(payload.code, path + ' ' + payload.msg).toBe(0)
  return payload.data
}

test('dealer and merchant reconcile a partial delivery', async ({ page, browser }, info) => {
  test.setTimeout(150_000)
  const fixture = database('trade')
  const staff = await browser.newPage({
    viewport: page.viewportSize(),
    baseURL: info.project.use.baseURL
  })
  page.setDefaultTimeout(12_000)
  staff.setDefaultTimeout(12_000)
  try {
    await login(page, fixture.owner, fixture.password, false)
    await openPage(page, 'dealer/cart?store_id=0', 'dealer/cart')
    await page.getByText('去结算', { exact: true }).click()
    await page.getByLabel('常用收货地址').selectOption(String(fixture.address))
    await page.getByText('管理常用地址', { exact: true }).click()
    await page.getByText('编辑', { exact: true }).click()
    await page.locator('input[aria-label="完整地址"]').fill('浙江省杭州市西湖区测试路 2 号')
    await submit(page, '保存地址', 'dealer/addresses/save')
    await page.getByText('编辑', { exact: true }).waitFor()
    await page.getByText('返回', { exact: true }).last().click()
    await expect(page.locator('.checkout-address-summary')).toContainText('测试路 2 号')
    const order = await submit(page, '提交订货', 'dealer/orders/submit')
    await login(staff, process.env.E2E_MERCHANT_USERNAME!, process.env.E2E_MERCHANT_PASSWORD!, true)
    await openPage(staff, 'staff/index?order=' + order.sales_no, 'dealer-orders')
    await staff.getByText('审核订单', { exact: true }).click()
    await staff.locator('.staff-order select').selectOption(String(fixture.warehouse))
    await submit(staff, '确认并预占库存', 'dealer-orders/confirm')
    await staff.getByText('登记发货', { exact: true }).click()
    await staff
      .getByLabel(/本次发货数量/)
      .locator('input')
      .fill('2')
    await submit(staff, '登记本次发货', 'dealer-orders/ship')
    await openPage(page, 'dealer/orders?store_id=0&id=' + order.id, 'dealer/orders/shipments')
    await page.getByText('确认收货', { exact: true }).click()
    await submit(page, '确定', 'dealer/orders/receive')
    await expect(page.getByText('已签收', { exact: true })).toBeVisible()
    await openPage(page, 'dealer/billing?store_id=0', 'dealer/reports')
    await page.getByText('付款记录', { exact: true }).click()
    await page.getByLabel('付款金额', { exact: true }).fill('14.05')
    await page.getByLabel('银行流水号').fill(fixture.owner)
    await submit(page, '提交付款登记', 'dealer/finance/vouchers/register')
    await openPage(staff, 'staff/finance', 'dealer-finance/vouchers')
    const voucher = staff.locator('article').filter({ hasText: fixture.owner }).first()
    await voucher.getByText('退回', { exact: true }).click()
    await staff.getByLabel('核实说明', { exact: true }).locator('textarea').fill('请核对付款金额')
    await submit(staff, '保存核实结果', 'dealer-finance/vouchers/review')
    await page.getByText('刷新记录', { exact: true }).click()
    await expect(page.getByText('退回原因：请核对付款金额')).toBeVisible()
    await page.getByText('更正凭证', { exact: true }).click()
    await expect(page.getByLabel('银行流水号')).toBeDisabled()
    await expect(page.getByLabel('银行流水号')).toHaveValue(fixture.owner)
    await page.getByLabel('付款金额', { exact: true }).fill('14.50')
    await page.screenshot({ path: info.outputPath('voucher-correction.png') })
    await submit(page, '更正并重新提交', 'dealer/finance/vouchers/register')
    await expect(page.getByText('更正凭证', { exact: true })).toHaveCount(0)
    await staff.getByText('待核实', { exact: true }).first().click()
    await voucher.getByText('确认到账').click()
    await submit(staff, '保存核实结果', 'dealer-finance/vouchers/review')
    await staff.getByText('立即核销', { exact: true }).click()
    const bill = staff.locator('.finance-bill-choice')
    await expect(bill).toHaveCount(1)
    await staff.locator('.finance-tools input').fill('unmatched')
    await staff.getByText('查询', { exact: true }).click()
    await expect(staff.getByText(/暂无匹配的未结应收/)).toBeVisible()
    await staff.getByText('清空', { exact: true }).click()
    await expect(bill).toContainText('14.50')
    await bill.click()
    await submit(staff, '确认核销', 'dealer-finance/vouchers/allocate')
    await staff
      .getByRole('group', { name: '收款状态' })
      .getByText('已确认', { exact: true })
      .click()
    await expect(voucher).toContainText('已核销 ¥14.50')
    await staff.screenshot({ path: info.outputPath('allocation.png') })
    await voucher.getByText('核销记录').click()
    await staff.getByText('冲正', { exact: true }).click()
    await expect(staff.getByText(/核销记录 #.*14.50/)).toContainText(fixture.owner)
    await staff.getByText('取消', { exact: true }).click()
    await staff.getByText('冲正', { exact: true }).click()
    await submit(staff, '确认冲正', 'dealer-finance/vouchers/allocate')
    await expect(voucher).toContainText('可核销 ¥14.50')
    await voucher.getByText('分配核销').click()
    await expect(staff.getByText(/已冲正 #/)).toBeVisible()
    await expect(staff.getByText('冲正', { exact: true })).toHaveCount(0)
    await bill.click()
    await submit(staff, '确认核销', 'dealer-finance/vouchers/allocate')
    await expect(voucher).toContainText('已核销 ¥14.50')
  } catch (error) {
    await staff.screenshot({ path: info.outputPath('staff-failure.png') })
    throw error
  } finally {
    await staff.close()
  }
})

test('staff schedules next customer review', async ({ page }, info) => {
  await login(page, process.env.E2E_MERCHANT_USERNAME!, process.env.E2E_MERCHANT_PASSWORD!, true)
  await openPage(page, 'staff/prospects', 'customers/meta')

  const care = '/api/customers/care'
  const report = page.waitForResponse((response) => new URL(response.url()).pathname.endsWith(care))
  await page.getByText('客户经营', { exact: true }).click()
  expect((await (await report).json()).code).toBe(0)
  await page.getByText('维护客户', { exact: true }).first().click()
  await page.getByText('切换快速跟进', { exact: true }).click()
  await expect(page.getByLabel('经营现状', { exact: true })).toBeHidden()
  await page.getByText('切换详细跟进', { exact: true }).click()
  const risk = page.getByLabel('风险及原因（选填）', { exact: true }).locator('input')
  await risk.fill('原交期延后')
  const status = page.getByLabel('风险处理状态')
  await status.selectOption('已恢复')
  await risk.fill('新订单缺货')
  await expect(status).toHaveValue('待核实')
  await risk.fill('')
  await page.getByLabel('跟进结果', { exact: true }).locator('input').fill('待补充库存')
  await page.getByText('存草稿', { exact: true }).click()
  await page.getByText('取消', { exact: true }).last().click()
  await expect(page.getByText('存草稿', { exact: true })).toBeHidden()
  await page.getByText('维护客户', { exact: true }).first().click()
  await expect(page.getByLabel('跟进结果', { exact: true }).locator('input')).toHaveValue(
    '待补充库存'
  )
  for (const label of ['经营现状', '需求或问题', '提供的方案', '跟进结果', '下次事项']) {
    await page.getByLabel(label, { exact: true }).locator('input').fill('确认库存与下一次采购计划')
  }
  const next = new Date(Date.now() + 7 * 86400000).toISOString().slice(0, 10)
  await page.getByLabel('下次维护日期').fill(next)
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
