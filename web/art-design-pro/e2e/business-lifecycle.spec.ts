import fs from 'node:fs'
import path from 'node:path'
import { expect, type Locator, type Page, type TestInfo, test } from '@playwright/test'

const evidenceDirectory = path.resolve(process.cwd(), '../../.agentdocs/evidence')
const evidenceFile = path.join(evidenceDirectory, '260824-business-lifecycle.json')
const runId = process.env.E2E_BUSINESS_RUN_ID?.trim() || ''
const receiptExchangeRate = 7.2
const purchaseCostAmount = 50
const recoveryMarkers = (process.env.E2E_BUSINESS_RECOVERY_MARKERS || '')
  .split(',')
  .map((value) => value.trim())
  .filter(Boolean)

type PerformanceMetrics = {
  orderAmount: number
  orderCount: number
  quotationCount: number
  receivedAmount: number
}

type RuntimeProblems = {
  browserErrors: string[]
  cleanupErrors: string[]
}

function requiredEnvironment(name: string): string {
  const value = process.env[name]?.trim()
  if (!value) throw new Error(`Missing required environment variable: ${name}`)
  return value
}

function loadingMasksAreHidden(): boolean {
  return [...document.querySelectorAll<HTMLElement>('.el-loading-mask')].every((element) => {
    const style = getComputedStyle(element)
    const bounds = element.getBoundingClientRect()
    return (
      style.display === 'none' ||
      style.visibility === 'hidden' ||
      Number(style.opacity) === 0 ||
      bounds.width === 0 ||
      bounds.height === 0
    )
  })
}

async function waitForReady(page: Page): Promise<void> {
  await expect(page.locator('#app-content')).toBeVisible({ timeout: 30_000 })
  await page.waitForFunction(loadingMasksAreHidden, undefined, { timeout: 30_000 })
  await page.waitForTimeout(150)
}

async function navigateHash(page: Page, route: string): Promise<void> {
  await page.evaluate((target) => {
    window.location.hash = `#${target}`
  }, route)
  await expect.poll(() => new URL(page.url()).hash).toBe(`#${route}`)
  await expect(page).not.toHaveURL(/#\/(?:403|500)(?:\?|$)/)
  await waitForReady(page)
}

async function loginAndEnterMerchant(page: Page): Promise<void> {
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
}

function visibleDialog(page: Page, title: string): Locator {
  return page
    .locator('.el-overlay:visible .el-dialog')
    .filter({ has: page.locator('.el-dialog__title', { hasText: title }) })
    .last()
}

function visibleDrawer(page: Page, text: string): Locator {
  return page.locator('.el-overlay:visible .el-drawer').filter({ hasText: text }).last()
}

async function closeDialog(dialog: Locator): Promise<void> {
  await dialog.locator('.el-dialog__headerbtn').click()
  await expect(dialog).toBeHidden()
}

async function closeDrawer(drawer: Locator): Promise<void> {
  await drawer.locator('.el-drawer__close-btn').click()
  await expect(drawer).toBeHidden()
}

async function confirmMessageBox(page: Page): Promise<void> {
  const messageBox = page.locator('.el-message-box:visible').last()
  await expect(messageBox).toBeVisible()
  await messageBox
    .getByRole('button', { name: /确定|确认/ })
    .last()
    .click()
  await expect(messageBox).toBeHidden()
}

async function selectFirstOption(page: Page, select: Locator, preferredText = ''): Promise<string> {
  await select.click()
  const options = page.locator(
    '.el-select-dropdown:visible .el-select-dropdown__item:not(.is-disabled)'
  )
  await expect(options.first()).toBeVisible()
  const option = preferredText
    ? options.filter({ hasText: preferredText }).first()
    : options.first()
  await expect(option).toBeVisible()
  const text = (await option.innerText()).trim()
  await option.click()
  return text
}

function formItem(container: Locator, label: string): Locator {
  return container.locator('.el-form-item').filter({ hasText: label }).first()
}

function listRow(page: Page, marker: string): Locator {
  return page
    .locator('#app-content .el-table__body-wrapper .el-table__row:visible')
    .filter({ hasText: marker })
    .first()
}

function overlayRow(container: Locator, marker: string): Locator {
  return container
    .locator('.el-table__body-wrapper .el-table__row:visible')
    .filter({ hasText: marker })
    .first()
}

function numberFromText(value: string): number {
  const match = value.replace(/,/g, '').match(/-?\d+(?:\.\d+)?/)
  return Number(match?.[0] || 0)
}

async function tableCellText(table: Locator, row: Locator, label: string): Promise<string> {
  const headers = table.locator('.el-table__header-wrapper').first().locator('th')
  const headerTexts = (await headers.allTextContents()).map((value) => value.trim())
  let index = headerTexts.indexOf(label)
  if (index < 0) index = headerTexts.findIndex((value) => value.includes(label))
  expect(index, `Missing table column: ${label}`).toBeGreaterThanOrEqual(0)
  return (await row.locator('td').nth(index).innerText()).trim()
}

async function performanceMetrics(page: Page): Promise<PerformanceMetrics> {
  await navigateHash(page, '/waimao/report/employee-performance')
  const table = page.locator('#app-content .el-table').first()
  const rows = table.locator('.el-table__body-wrapper .el-table__row:visible')
  await expect(rows.first()).toBeVisible({ timeout: 30_000 })
  const metrics: PerformanceMetrics = {
    orderAmount: 0,
    orderCount: 0,
    quotationCount: 0,
    receivedAmount: 0
  }
  for (let index = 0; index < (await rows.count()); index += 1) {
    const row = rows.nth(index)
    metrics.quotationCount += numberFromText(await tableCellText(table, row, '新增报价数'))
    metrics.orderCount += numberFromText(await tableCellText(table, row, '新增订单数'))
    metrics.orderAmount += numberFromText(await tableCellText(table, row, '订单金额'))
    metrics.receivedAmount += numberFromText(await tableCellText(table, row, '收款金额'))
  }
  return metrics
}

function deepValue(value: unknown, key: string): unknown {
  if (!value || typeof value !== 'object') return undefined
  const record = value as Record<string, unknown>
  if (record[key] !== undefined && record[key] !== null && record[key] !== '') return record[key]
  for (const nested of Object.values(record)) {
    const found = deepValue(nested, key)
    if (found !== undefined) return found
  }
  return undefined
}

async function clickAndWaitForPost(
  page: Page,
  pathname: string,
  click: () => Promise<void>
): Promise<unknown> {
  const responsePromise = page.waitForResponse(
    (response) =>
      new URL(response.url()).pathname === pathname &&
      response.request().method() === 'POST' &&
      response.status() === 200,
    { timeout: 60_000 }
  )
  await click()
  const response = await responsePromise
  return response.json()
}

async function setOrderQuantities(dialog: Locator, quantity: string): Promise<void> {
  const rows = dialog.locator('.el-table__body-wrapper .el-table__row:visible')
  await expect(rows.first()).toBeVisible()
  for (let index = 0; index < (await rows.count()); index += 1) {
    await rows
      .nth(index)
      .locator('.el-input-number input')
      .fill(index === 0 ? quantity : '0')
  }
}

async function createInbound(
  page: Page,
  purchaseNo: string,
  marker: string,
  warehouseName = ''
): Promise<{ inNo: string; warehouseName: string }> {
  await navigateHash(page, '/waimao/inventory/pending-inbound')
  const row = listRow(page, purchaseNo)
  await expect(row).toBeVisible()
  await row.getByRole('button', { name: '生成入库单', exact: true }).click()
  const dialog = visibleDialog(page, '添加采购入库')
  await expect(dialog).toBeVisible()
  const selectedWarehouse = await selectFirstOption(
    page,
    dialog.locator('.warehouse-select'),
    warehouseName
  )
  await setOrderQuantities(dialog, '1')
  await dialog.locator('.order-remark textarea').fill(marker)
  const result = await clickAndWaitForPost(
    page,
    '/api/inventory/pending-inbound/create-order',
    () => dialog.getByRole('button', { name: '确认入库', exact: true }).click()
  )
  await expect(page.getByText(/入库单已创建/).last()).toBeVisible()
  const inNo = String(deepValue(result, 'in_no') || '')
  expect(inNo).not.toBe('')
  return { inNo, warehouseName: selectedWarehouse }
}

async function chooseInboundWarehouse(page: Page, purchaseNo: string): Promise<string> {
  await navigateHash(page, '/waimao/inventory/pending-inbound')
  const row = listRow(page, purchaseNo)
  await expect(row).toBeVisible()
  await row.getByRole('button', { name: '生成入库单', exact: true }).click()
  const dialog = visibleDialog(page, '添加采购入库')
  await expect(dialog).toBeVisible()
  const warehouseName = await selectFirstOption(page, dialog.locator('.warehouse-select'))
  await closeDialog(dialog)
  return warehouseName
}

async function stockQuantity(
  page: Page,
  productNo: string,
  warehouseName: string,
  allowMissing = false
): Promise<number> {
  await navigateHash(page, '/waimao/inventory/stocks')
  const content = page.locator('#app-content')
  await page
    .getByPlaceholder(/产品编号|编号.*货号/)
    .first()
    .fill(productNo)
  await selectFirstOption(page, formItem(content, '仓库').locator('.el-select'), warehouseName)
  await page.getByRole('button', { name: '查询', exact: true }).click()
  await waitForReady(page)

  const table = content.locator('.el-table').first()
  const row = table
    .locator('.el-table__body-wrapper .el-table__row:visible')
    .filter({ hasText: productNo })
    .filter({ hasText: warehouseName })
    .first()
  if (allowMissing && (await row.count()) === 0) return 0
  await expect(row).toBeVisible()
  return numberFromText(await tableCellText(table, row, '库存数量'))
}

async function createOutbound(
  page: Page,
  salesNo: string,
  marker: string,
  warehouseName: string
): Promise<string> {
  await navigateHash(page, '/waimao/inventory/pending-outbound')
  const row = listRow(page, salesNo)
  await expect(row).toBeVisible()
  await row.getByRole('button', { name: '生成出库单', exact: true }).click()
  const dialog = visibleDialog(page, '添加销售出库')
  await expect(dialog).toBeVisible()
  await selectFirstOption(page, dialog.locator('.warehouse-select'), warehouseName)
  await setOrderQuantities(dialog, '1')
  await dialog.locator('.order-remark textarea').fill(marker)
  const result = await clickAndWaitForPost(
    page,
    '/api/inventory/pending-outbound/create-order',
    () => dialog.getByRole('button', { name: '确认出库', exact: true }).click()
  )
  await expect(page.getByText(/出库单已创建/).last()).toBeVisible()
  const outNo = String(deepValue(result, 'out_no') || '')
  expect(outNo).not.toBe('')
  return outNo
}

async function createSalesFinanceRecord(
  page: Page,
  drawer: Locator,
  mode: 'receipt' | 'payment',
  amount: string,
  marker: string
): Promise<void> {
  const buttonName = mode === 'receipt' ? '登记收款' : '登记付款'
  await drawer.getByRole('button', { name: buttonName, exact: true }).click()
  const dialog = visibleDialog(page, mode === 'receipt' ? '登记收款' : '登记付款')
  await expect(dialog).toBeVisible()
  await expect(dialog.locator('.el-loading-mask')).toBeHidden({ timeout: 30_000 })
  await formItem(dialog, mode === 'receipt' ? '收款金额' : '付款金额')
    .locator('input')
    .fill(amount)
  if (mode === 'receipt') {
    await formItem(dialog, '汇率').locator('input').fill(String(receiptExchangeRate))
  } else {
    await formItem(dialog, '收款方').locator('input').fill(marker)
    await selectFirstOption(page, formItem(dialog, '是否已付款').locator('.el-select'), '是')
  }
  await formItem(dialog, '备注').locator('textarea').fill(marker)
  await clickAndWaitForPost(
    page,
    mode === 'receipt' ? '/api/sales-orders/receipt/save' : '/api/sales-orders/payment/save',
    () => dialog.getByRole('button', { name: '保存', exact: true }).click()
  )
  await expect(
    page.getByText(mode === 'receipt' ? '收款记录已保存' : '付款记录已保存', { exact: true }).last()
  ).toBeVisible()
  await expect(overlayRow(drawer, marker)).toBeVisible()
}

async function deleteOverlayRecords(
  page: Page,
  container: Locator,
  markers: string[]
): Promise<void> {
  await expect(container.locator('.el-loading-mask')).toBeHidden({ timeout: 30_000 })
  for (const marker of markers) {
    const row = overlayRow(container, marker)
    await expect(row).toBeVisible({ timeout: 30_000 })
    await row.getByRole('button', { name: '删除', exact: true }).click()
    await confirmMessageBox(page)
    await expect(row).toBeHidden({ timeout: 30_000 })
    await expect(container.locator('.el-loading-mask')).toBeHidden({ timeout: 30_000 })
  }
}

async function deleteListRecord(
  page: Page,
  route: string,
  marker: string,
  successText: string,
  search?: { placeholder: string | RegExp; value: string }
): Promise<void> {
  await navigateHash(page, route)
  if (search) {
    const input = page.getByPlaceholder(search.placeholder).first()
    await expect(input).toBeVisible()
    await input.fill(search.value)
    await page.getByRole('button', { name: '查询', exact: true }).click()
    await waitForReady(page)
  }
  const row = listRow(page, marker)
  await expect(row).toBeVisible()
  await row.getByRole('button', { name: '删除', exact: true }).click()
  await confirmMessageBox(page)
  await expect(page.getByText(successText, { exact: true }).last()).toBeVisible()
}

async function deleteFinanceRowsByMarker(
  page: Page,
  drawer: Locator,
  marker: string
): Promise<void> {
  await expect(drawer.locator('.el-loading-mask')).toBeHidden({ timeout: 30_000 })
  while (true) {
    const rows = drawer
      .locator('.el-table__body-wrapper .el-table__row:visible')
      .filter({ hasText: marker })
    const previousCount = await rows.count()
    if (previousCount === 0) return
    const row = rows.first()
    await expect(row).toBeVisible()
    await row.getByRole('button', { name: '删除', exact: true }).click()
    await confirmMessageBox(page)
    await expect(drawer.locator('.el-loading-mask')).toBeHidden({ timeout: 30_000 })
    await expect.poll(() => rows.count(), { timeout: 30_000 }).toBe(previousCount - 1)
  }
}

async function savePurchaseCost(page: Page, drawer: Locator, amount: number): Promise<void> {
  const editor = drawer.locator('.purchase-cost-editor')
  await editor.locator('input').fill(String(amount))
  await clickAndWaitForPost(page, '/api/sales-orders/payment/purchase-cost', async () => {
    await editor.getByRole('button', { name: '提交保存', exact: true }).click()
    await confirmMessageBox(page)
  })
  await expect(page.getByText('采购成本总金额已保存', { exact: true }).last()).toBeVisible()
}

async function recoverBusinessMarker(page: Page, marker: string): Promise<void> {
  await navigateHash(page, '/waimao/order/sales')
  let row = listRow(page, marker)
  await expect(row).toBeVisible({ timeout: 30_000 })

  await row.getByRole('button', { name: '收款', exact: true }).click()
  let drawer = visibleDrawer(page, '收款信息')
  await expect(drawer).toBeVisible()
  await deleteFinanceRowsByMarker(page, drawer, marker)
  await closeDrawer(drawer)

  row = listRow(page, marker)
  await row.getByRole('button', { name: '付款', exact: true }).click()
  drawer = visibleDrawer(page, '付款信息')
  await expect(drawer).toBeVisible()
  await deleteFinanceRowsByMarker(page, drawer, marker)
  await savePurchaseCost(page, drawer, 0)
  await closeDrawer(drawer)

  await deleteListRecord(page, '/waimao/order/sales', marker, '销售订单已删除')
}

function expectMoney(actual: number, expected: number): void {
  expect(Math.abs(actual - expected)).toBeLessThan(0.001)
}

async function writeEvidence(
  testInfo: TestInfo,
  payload: Record<string, unknown>,
  problems: RuntimeProblems
): Promise<void> {
  const report = JSON.stringify({ ...payload, ...problems, runId }, null, 2)
  fs.mkdirSync(evidenceDirectory, { recursive: true })
  fs.writeFileSync(evidenceFile, report)
  await testInfo.attach('business-lifecycle.json', {
    body: Buffer.from(report),
    contentType: 'application/json'
  })
}

test.describe.configure({ mode: 'serial' })

test('@business quotation to finance, inventory and performance lifecycle', async ({
  page
}, testInfo) => {
  test.setTimeout(15 * 60_000)
  expect(runId, 'E2E_BUSINESS_RUN_ID is required').not.toBe('')

  const marker = `E2E-BIZ-${runId.slice(-20)}-${Date.now()}`
  const problems: RuntimeProblems = { browserErrors: [], cleanupErrors: [] }
  const completedSteps: string[] = []
  const inNos: string[] = []
  const outNos: string[] = []
  const receiptMarkers = [`${marker}-R1`, `${marker}-R2`]
  const paymentMarker = `${marker}-P1`
  const commissionMarker = `${marker}-C1`
  let quotationNo = ''
  let salesNo = ''
  let purchaseNo = ''
  let productNo = ''
  let warehouseName = ''
  let quotationCreated = false
  let salesCreated = false
  let purchaseCreated = false
  let receiptsCreated = false
  let paymentCreated = false
  let commissionCreated = false
  let baseline: PerformanceMetrics | null = null
  let linkedMetrics: PerformanceMetrics | null = null
  const stockTransitions: Record<string, number> = {}
  const financeMetrics: Record<string, number> = {}
  let primaryError: unknown = null

  page.on('pageerror', (error) => problems.browserErrors.push(error.message))
  page.on('console', (message) => {
    if (message.type() === 'error') problems.browserErrors.push(`console:${message.text()}`)
  })
  page.on('response', (response) => {
    if (response.status() < 500) return
    const url = new URL(response.url())
    problems.browserErrors.push(
      `${response.status()} ${response.request().method()} ${url.pathname}`
    )
  })

  const cleanup = async (name: string, action: () => Promise<void>) => {
    try {
      await action()
    } catch (error) {
      problems.cleanupErrors.push(
        `${name}:${error instanceof Error ? error.message : String(error)}`
      )
    }
  }

  try {
    await loginAndEnterMerchant(page)
    for (const recoveryMarker of recoveryMarkers) {
      await recoverBusinessMarker(page, recoveryMarker)
    }
    baseline = await performanceMetrics(page)

    await navigateHash(page, '/waimao/quotation/orders')
    await page.getByRole('button', { name: '新增', exact: true }).click()
    const quotationDialog = visibleDialog(page, '添加报价单')
    await expect(quotationDialog).toBeVisible()
    await selectFirstOption(page, formItem(quotationDialog, '客户').locator('.el-select'))
    await formItem(quotationDialog, '备注').locator('textarea').fill(marker)
    await quotationDialog.getByRole('button', { name: '添加产品', exact: true }).click()
    const productDialog = visibleDialog(page, '选择产品')
    const productTable = productDialog.locator('.el-table').first()
    const productRow = productTable
      .locator('.el-table__body-wrapper .el-table__row:visible')
      .first()
    await expect(productRow).toBeVisible()
    productNo = await tableCellText(productTable, productRow, '产品编号')
    await productRow.getByRole('button', { name: '添加', exact: true }).click()
    await closeDialog(productDialog)

    const quotationItem = quotationDialog
      .locator('.detail-table .el-table__body-wrapper .el-table__row:visible')
      .first()
    await quotationItem.locator('input').nth(0).fill('2')
    await quotationItem.locator('input').nth(1).fill('123.45')
    await quotationItem.locator('input').nth(2).fill(marker)
    await clickAndWaitForPost(page, '/api/quotations/save', () =>
      quotationDialog.getByRole('button', { name: '保存', exact: true }).click()
    )
    await expect(page.getByText('报价单已保存', { exact: true }).last()).toBeVisible()
    quotationCreated = true
    let row = listRow(page, marker)
    await expect(row).toBeVisible()
    const quotationTable = page.locator('#app-content .el-table').first()
    quotationNo = await tableCellText(quotationTable, row, '报价单编号')
    expect(numberFromText(await tableCellText(quotationTable, row, '总金额'))).toBeCloseTo(246.9, 3)
    completedSteps.push('quotation:create-and-total')

    await row.getByRole('button', { name: '转订单', exact: true }).click()
    await expect(page).toHaveURL(/#\/waimao\/order\/sales\?quotationId=/)
    const salesDialog = visibleDialog(page, '添加销售订单')
    await expect(salesDialog).toBeVisible()
    await expect(formItem(salesDialog, '备注').locator('textarea')).toHaveValue(new RegExp(marker))
    const salesItem = salesDialog
      .locator('.detail-table .el-table__body-wrapper .el-table__row:visible')
      .first()
    expectMoney(numberFromText(await salesItem.locator('input').nth(0).inputValue()), 2)
    expectMoney(numberFromText(await salesItem.locator('input').nth(1).inputValue()), 123.45)
    await clickAndWaitForPost(page, '/api/sales-orders/save', () =>
      salesDialog.getByRole('button', { name: '保存', exact: true }).click()
    )
    await expect(page.getByText('销售订单已保存', { exact: true }).last()).toBeVisible()
    salesCreated = true
    row = listRow(page, marker)
    await expect(row).toBeVisible()
    const salesTable = page.locator('#app-content .el-table').first()
    salesNo = await tableCellText(salesTable, row, '销售订单编号')
    expect(numberFromText(await tableCellText(salesTable, row, '总金额'))).toBeCloseTo(246.9, 3)
    completedSteps.push('quotation:convert-to-sales-order')

    await row.getByRole('button', { name: '采购', exact: true }).click()
    const purchaseDrawer = visibleDrawer(page, '采购')
    await expect(purchaseDrawer).toBeVisible()
    await selectFirstOption(page, formItem(purchaseDrawer, '供应商').locator('.el-select'))
    const purchaseResult = await clickAndWaitForPost(
      page,
      '/api/sales-orders/purchase/create',
      () => purchaseDrawer.getByRole('button', { name: '快速创建', exact: true }).click()
    )
    purchaseNo = String(deepValue(purchaseResult, 'purchase_no') || '')
    expect(purchaseNo).not.toBe('')
    await expect(page.getByText(new RegExp(`采购单 ${purchaseNo} 已创建`)).last()).toBeVisible()
    purchaseCreated = true
    await expect(purchaseDrawer).toContainText(purchaseNo)
    await closeDrawer(purchaseDrawer)
    completedSteps.push('sales-order:create-purchase-and-payable')

    await navigateHash(page, '/waimao/finance/purchase-payables')
    await expect(listRow(page, purchaseNo)).toBeVisible()

    warehouseName = await chooseInboundWarehouse(page, purchaseNo)
    stockTransitions.beforeInbound = await stockQuantity(page, productNo, warehouseName, true)

    const firstInbound = await createInbound(page, purchaseNo, `${marker}-I1`, warehouseName)
    inNos.push(firstInbound.inNo)
    stockTransitions.afterFirstInbound = await stockQuantity(page, productNo, warehouseName)
    expectMoney(stockTransitions.afterFirstInbound - stockTransitions.beforeInbound, 1)

    const secondInbound = await createInbound(page, purchaseNo, `${marker}-I2`, warehouseName)
    inNos.push(secondInbound.inNo)
    stockTransitions.afterSecondInbound = await stockQuantity(page, productNo, warehouseName)
    expectMoney(stockTransitions.afterSecondInbound - stockTransitions.afterFirstInbound, 1)
    completedSteps.push('purchase:partial-and-complete-inbound')

    outNos.push(await createOutbound(page, salesNo, `${marker}-O1`, warehouseName))
    stockTransitions.afterFirstOutbound = await stockQuantity(page, productNo, warehouseName)
    expectMoney(stockTransitions.afterSecondInbound - stockTransitions.afterFirstOutbound, 1)

    outNos.push(await createOutbound(page, salesNo, `${marker}-O2`, warehouseName))
    stockTransitions.afterSecondOutbound = await stockQuantity(page, productNo, warehouseName)
    expectMoney(stockTransitions.afterFirstOutbound - stockTransitions.afterSecondOutbound, 1)
    completedSteps.push('sales-order:partial-and-complete-outbound')

    await navigateHash(page, '/waimao/order/sales')
    row = listRow(page, marker)
    await row.getByRole('button', { name: '收款', exact: true }).click()
    const receiptDrawer = visibleDrawer(page, '收客户货款')
    await expect(receiptDrawer).toBeVisible()
    await createSalesFinanceRecord(page, receiptDrawer, 'receipt', '123.45', receiptMarkers[0])
    receiptsCreated = true
    await createSalesFinanceRecord(page, receiptDrawer, 'receipt', '123.45', receiptMarkers[1])
    financeMetrics.receivedAmount = numberFromText(
      await receiptDrawer
        .locator('.finance-summary span')
        .filter({ hasText: '收款金额合计' })
        .innerText()
    )
    expectMoney(financeMetrics.receivedAmount, 246.9)
    financeMetrics.receivedAmountCny = numberFromText(
      await receiptDrawer
        .locator('.finance-summary span')
        .filter({ hasText: '兑人民币合计' })
        .innerText()
    )
    expectMoney(financeMetrics.receivedAmountCny, 246.9 * receiptExchangeRate)
    await closeDrawer(receiptDrawer)

    row = listRow(page, marker)
    await row.getByRole('button', { name: '付款', exact: true }).click()
    const paymentDrawer = visibleDrawer(page, '一般付款项')
    await expect(paymentDrawer).toBeVisible()
    await createSalesFinanceRecord(page, paymentDrawer, 'payment', '10', paymentMarker)
    paymentCreated = true
    await savePurchaseCost(page, paymentDrawer, purchaseCostAmount)
    await closeDrawer(paymentDrawer)
    completedSteps.push('sales-order:partial-full-receipt-and-expense')

    await navigateHash(page, `/waimao/finance/order-profits?salesNo=${encodeURIComponent(salesNo)}`)
    await expect(page.locator('#app-content .waimao-finance-order-profits-page')).toBeVisible()
    let profitRow = listRow(page, salesNo)
    await expect(profitRow).toBeVisible()
    let profitTable = page.locator('#app-content .el-table').first()
    const receivedAmount = numberFromText(
      await tableCellText(profitTable, profitRow, '已收款总金额(兑RMB)')
    )
    const paidAmount = numberFromText(await tableCellText(profitTable, profitRow, '订单已付金额'))
    const actualPurchaseCost = numberFromText(
      await tableCellText(profitTable, profitRow, '实际采购成本金额')
    )
    const realtimeProfit = numberFromText(
      await tableCellText(profitTable, profitRow, '实时利润金额')
    )
    financeMetrics.orderPaidAmount = paidAmount
    financeMetrics.actualPurchaseCost = actualPurchaseCost
    financeMetrics.realtimeProfit = realtimeProfit
    expectMoney(receivedAmount, 246.9 * receiptExchangeRate)
    expectMoney(paidAmount, 10)
    expectMoney(actualPurchaseCost, purchaseCostAmount)
    expectMoney(realtimeProfit, receivedAmount - paidAmount - actualPurchaseCost)

    await page.getByRole('button', { name: '详情', exact: true }).last().click()
    const profitDetail = visibleDrawer(page, '订单利润详情')
    await expect(profitDetail).toContainText(salesNo)
    await expect(profitDetail).toContainText(receiptMarkers[0])
    await expect(profitDetail).toContainText(paymentMarker)
    await closeDrawer(profitDetail)

    profitRow = listRow(page, salesNo)
    await profitRow.getByRole('button', { name: '提成管理', exact: true }).click()
    const commissionDrawer = visibleDrawer(page, '提成管理')
    await commissionDrawer.getByRole('button', { name: '新增提成', exact: true }).click()
    const commissionDialog = visibleDialog(page, '提成记录')
    await selectFirstOption(page, formItem(commissionDialog, '提成人员').locator('.el-select'))
    await formItem(commissionDialog, '提成金额').locator('input').fill('1.23')
    await formItem(commissionDialog, '备注').locator('textarea').fill(commissionMarker)
    await clickAndWaitForPost(page, '/api/finance/order-profits/commissions/save', () =>
      commissionDialog.getByRole('button', { name: '保存', exact: true }).click()
    )
    await expect(page.getByText('提成保存成功', { exact: true }).last()).toBeVisible()
    await expect(overlayRow(commissionDrawer, commissionMarker)).toBeVisible()
    commissionCreated = true
    await closeDrawer(commissionDrawer)

    profitRow = listRow(page, salesNo)
    profitTable = page.locator('#app-content .el-table').first()
    expectMoney(numberFromText(await tableCellText(profitTable, profitRow, '提成总金额')), 1.23)
    expectMoney(
      numberFromText(await tableCellText(profitTable, profitRow, '实时利润金额(扣除提成)')),
      realtimeProfit - 1.23
    )
    completedSteps.push('finance:profit-formula-and-commission')

    await navigateHash(page, '/waimao/report/quotation-details')
    await page.locator('input[name="report-quotation-details-quotation_no"]').fill(quotationNo)
    await page.getByRole('button', { name: '查询', exact: true }).click()
    await waitForReady(page)
    let reportTable = page.locator('#app-content .el-table').first()
    let reportRow = listRow(page, quotationNo)
    expectMoney(numberFromText(await tableCellText(reportTable, reportRow, '总金额')), 246.9)

    await navigateHash(page, '/waimao/report/sales-details')
    await page.locator('input[name="report-sales-details-sales_no"]').fill(salesNo)
    await page.getByRole('button', { name: '查询', exact: true }).click()
    await waitForReady(page)
    reportTable = page.locator('#app-content .el-table').first()
    reportRow = listRow(page, salesNo)
    expectMoney(numberFromText(await tableCellText(reportTable, reportRow, '总金额')), 246.9)

    linkedMetrics = await performanceMetrics(page)
    expect(linkedMetrics.quotationCount - baseline.quotationCount).toBe(1)
    expect(linkedMetrics.orderCount - baseline.orderCount).toBe(1)
    expectMoney(linkedMetrics.orderAmount - baseline.orderAmount, 246.9)
    expectMoney(linkedMetrics.receivedAmount - baseline.receivedAmount, 246.9)
    completedSteps.push('reports:quotation-sales-and-employee-performance')

    await testInfo.attach('business-lifecycle-final.png', {
      body: await page.screenshot({ fullPage: true }),
      contentType: 'image/png'
    })
  } catch (error) {
    primaryError = error
  } finally {
    if (commissionCreated && salesNo) {
      await cleanup('commission', async () => {
        await navigateHash(
          page,
          `/waimao/finance/order-profits?salesNo=${encodeURIComponent(salesNo)}`
        )
        const row = listRow(page, salesNo)
        await row.getByRole('button', { name: '提成管理', exact: true }).click()
        const drawer = visibleDrawer(page, '提成管理')
        await deleteOverlayRecords(page, drawer, [commissionMarker])
        await closeDrawer(drawer)
        commissionCreated = false
      })
    }

    if ((receiptsCreated || paymentCreated) && salesCreated) {
      await cleanup('sales-finance', async () => {
        await navigateHash(page, '/waimao/order/sales')
        let row = listRow(page, marker)
        if (receiptsCreated) {
          await row.getByRole('button', { name: '收款', exact: true }).click()
          const drawer = visibleDrawer(page, '收客户货款')
          await deleteOverlayRecords(page, drawer, receiptMarkers)
          await closeDrawer(drawer)
          receiptsCreated = false
        }
        if (paymentCreated) {
          row = listRow(page, marker)
          await row.getByRole('button', { name: '付款', exact: true }).click()
          const drawer = visibleDrawer(page, '一般付款项')
          await deleteOverlayRecords(page, drawer, [paymentMarker])
          await savePurchaseCost(page, drawer, 0)
          await closeDrawer(drawer)
          paymentCreated = false
        }
      })
    }

    for (const outNo of [...outNos].reverse()) {
      await cleanup(`outbound-${outNo}`, () =>
        deleteListRecord(page, '/waimao/inventory/out-orders', outNo, '出库单已删除')
      )
    }
    for (const inNo of [...inNos].reverse()) {
      await cleanup(`inbound-${inNo}`, () =>
        deleteListRecord(page, '/waimao/inventory/in-orders', inNo, '入库单已删除')
      )
    }
    if (purchaseCreated && purchaseNo) {
      await cleanup('purchase-order', async () => {
        await deleteListRecord(page, '/waimao/procurement/orders', purchaseNo, '采购订单已删除', {
          placeholder: '输入采购/销售订单编号',
          value: purchaseNo
        })
        purchaseCreated = false
      })
    }
    if (salesCreated) {
      await cleanup('sales-order', async () => {
        await deleteListRecord(page, '/waimao/order/sales', marker, '销售订单已删除')
        salesCreated = false
      })
    }
    if (quotationCreated) {
      await cleanup('quotation', async () => {
        await deleteListRecord(page, '/waimao/quotation/orders', marker, '报价单已删除')
        quotationCreated = false
      })
    }

    if (baseline && problems.cleanupErrors.length === 0) {
      await cleanup('performance-baseline', async () => {
        const restored = await performanceMetrics(page)
        expect(restored).toEqual(baseline)
      })
    }

    await writeEvidence(
      testInfo,
      {
        completedSteps,
        documents: { inNos, outNos, productNo, purchaseNo, quotationNo, salesNo, warehouseName },
        linkedMetrics,
        financeMetrics,
        marker,
        baseline,
        recoveredMarkers: recoveryMarkers,
        stockTransitions
      },
      problems
    )
  }

  if (primaryError) throw primaryError
  expect(problems.browserErrors, JSON.stringify(problems.browserErrors, null, 2)).toEqual([])
  expect(problems.cleanupErrors, JSON.stringify(problems.cleanupErrors, null, 2)).toEqual([])
})
