import fs from 'node:fs'
import path from 'node:path'
import { expect, type Locator, type Page, type TestInfo, test } from '@playwright/test'
import { manualSurfaceKeys as surfaceKeys } from './support/manual-surface-coverage'

const evidenceDirectory = path.resolve(process.cwd(), '../../.agentdocs/evidence')
const evidenceFile = path.join(evidenceDirectory, '260823-page-dialog-data-surfaces.json')
const runId = process.env.E2E_SURFACE_RUN_ID?.trim() || ''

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

async function closeDialog(dialog: Locator): Promise<void> {
  await dialog.locator('.el-dialog__headerbtn').click()
  await expect(dialog).toBeHidden()
}

async function confirmMessageBox(page: Page): Promise<Locator> {
  const messageBox = page.locator('.el-message-box:visible').last()
  await expect(messageBox).toBeVisible()
  await messageBox
    .getByRole('button', { name: /确定|确认/ })
    .last()
    .click()
  await expect(messageBox).toBeHidden()
  return messageBox
}

function listRow(page: Page, marker: string): Locator {
  return page
    .locator('#app-content .el-table__body-wrapper .el-table__row:visible')
    .filter({ hasText: marker })
    .first()
}

async function selectFirstOption(page: Page, select: Locator): Promise<void> {
  await select.click()
  const option = page
    .locator('.el-select-dropdown:visible .el-select-dropdown__item:not(.is-disabled)')
    .first()
  await expect(option).toBeVisible()
  await option.click()
}

async function selectAuditProduct(page: Page, dialog: Locator): Promise<void> {
  const warehouseSelect = dialog.locator('.warehouse-select')
  await selectFirstOption(page, warehouseSelect)
  await page.waitForFunction(loadingMasksAreHidden, undefined, { timeout: 30_000 })
  const productRow = dialog
    .locator('.el-table')
    .first()
    .locator('.el-table__body-wrapper .el-table__row:visible')
    .first()
  await expect(productRow).toBeVisible()
  await productRow.getByRole('button', { name: '添加', exact: true }).click()
}

function numberFromCell(value: string): number {
  const normalized = value
    .replace(/,/g, '')
    .match(/-?\d+(?:\.\d+)?/g)
    ?.at(-1)
  return Number(normalized || 0)
}

async function selectPositiveOutboundProduct(page: Page, dialog: Locator): Promise<number> {
  const productTable = dialog.locator('.el-table').first()
  const tryCurrentWarehouse = async (): Promise<number> => {
    await page.waitForFunction(loadingMasksAreHidden, undefined, { timeout: 30_000 })
    for (let productPage = 0; productPage < 20; productPage += 1) {
      const rows = productTable.locator('.el-table__body-wrapper .el-table__row:visible')
      for (let index = 0; index < (await rows.count()); index += 1) {
        const row = rows.nth(index)
        const stock = numberFromCell(await row.locator('td').nth(5).innerText())
        if (stock <= 0) continue
        await row.getByRole('button', { name: '添加', exact: true }).click()
        return stock
      }
      const next = dialog.locator('.product-pager .btn-next')
      if ((await next.count()) === 0 || (await next.isDisabled())) break
      await next.click()
      await page.waitForFunction(loadingMasksAreHidden, undefined, { timeout: 30_000 })
    }
    return 0
  }

  let stock = await tryCurrentWarehouse()
  if (stock > 0) return stock

  const warehouseSelect = dialog.locator('.warehouse-select')
  await warehouseSelect.click()
  const options = page.locator(
    '.el-select-dropdown:visible .el-select-dropdown__item:not(.is-disabled)'
  )
  await expect(options.first()).toBeVisible()
  const warehouseNames = (await options.allTextContents())
    .map((value) => value.trim())
    .filter(Boolean)
  await page.keyboard.press('Escape')

  for (const warehouseName of warehouseNames) {
    await warehouseSelect.click()
    const option = page
      .locator('.el-select-dropdown:visible .el-select-dropdown__item:not(.is-disabled)')
      .filter({ hasText: warehouseName })
      .first()
    await option.click()
    stock = await tryCurrentWarehouse()
    if (stock > 0) return stock
  }
  throw new Error('No positive-stock product is available through the outbound form')
}

async function writeEvidence(
  testInfo: TestInfo,
  opened: Set<string>,
  scenarios: string[],
  browserErrors: string[],
  cleanupErrors: string[]
): Promise<void> {
  const report = JSON.stringify(
    {
      browserErrors,
      cleanupErrors,
      openedSurfaceKeys: [...opened].sort(),
      runId,
      scenarios
    },
    null,
    2
  )
  fs.mkdirSync(evidenceDirectory, { recursive: true })
  fs.writeFileSync(evidenceFile, report)
  await testInfo.attach('page-dialog-data-surfaces.json', {
    body: Buffer.from(report),
    contentType: 'application/json'
  })
}

test('@data-surfaces creates, inspects and removes data only through the UI', async ({
  page
}, testInfo) => {
  test.setTimeout(240_000)
  expect(runId, 'E2E_SURFACE_RUN_ID is required').not.toBe('')

  const opened = new Set<string>()
  const scenarios: string[] = []
  const browserErrors: string[] = []
  const cleanupErrors: string[] = []
  const marker = `E2E-${runId.slice(-24)}-${Date.now()}`
  page.on('pageerror', (error) => browserErrors.push(error.message))
  page.on('response', (response) => {
    if (response.status() < 500) return
    const url = new URL(response.url())
    browserErrors.push(`${response.status()} ${response.request().method()} ${url.pathname}`)
  })

  try {
    await loginAndEnterMerchant(page)

    await navigateHash(page, '/waimao/product/list')
    await page.getByRole('button', { name: '导入', exact: true }).first().click()
    const productImport = visibleDialog(page, '导入产品 CSV')
    await expect(productImport).toBeVisible()
    opened.add(surfaceKeys.productImport)
    await closeDialog(productImport)

    const productCheckbox = page
      .locator('#app-content .el-table__row:visible')
      .first()
      .locator('label.el-checkbox:not(.is-disabled)')
    await expect(productCheckbox).toBeVisible()
    await productCheckbox.click()
    const quickQuoteButton = page.getByRole('button', { name: '极速报价', exact: true })
    await expect(quickQuoteButton).toBeEnabled()
    await quickQuoteButton.click()
    const quickQuote = visibleDialog(page, '极速报价')
    await expect(quickQuote).toBeVisible()
    opened.add(surfaceKeys.productQuickQuote)
    await closeDialog(quickQuote)
    scenarios.push('product:file-actions-import-quick-quote')

    let scheduleCreated = false
    try {
      await navigateHash(page, '/waimao/workbench/dashboard')
      await page.locator('.calendar-cell.today').click()
      const addSchedule = visibleDialog(page, '添加日程')
      await expect(addSchedule).toBeVisible()
      await addSchedule.locator('input').fill(marker)
      await addSchedule.locator('textarea').fill(`${marker} schedule`)
      await addSchedule.getByRole('button', { name: '点击保存', exact: true }).click()
      await expect(page.getByText('日程已保存', { exact: true }).last()).toBeVisible()
      scheduleCreated = true

      const event = page
        .getByRole('button', { name: '查看日程', exact: true })
        .filter({ hasText: marker })
      await expect(event).toBeVisible()
      await event.click()
      const viewSchedule = visibleDialog(page, '查看日程')
      await expect(viewSchedule).toBeVisible()
      opened.add(surfaceKeys.scheduleOpen)
      await viewSchedule.getByRole('button', { name: '删除', exact: true }).click()
      await expect(page.locator('.el-message-box:visible')).toContainText('确认删除这条日程')
      opened.add(surfaceKeys.scheduleDelete)
      await confirmMessageBox(page)
      await expect(page.getByText('日程已删除', { exact: true }).last()).toBeVisible()
      scheduleCreated = false
      scenarios.push('schedule:create-view-delete')
    } finally {
      if (scheduleCreated) {
        try {
          await navigateHash(page, '/waimao/workbench/dashboard')
          const event = page
            .getByRole('button', { name: '查看日程', exact: true })
            .filter({ hasText: marker })
          if (await event.isVisible()) {
            await event.click()
            await visibleDialog(page, '查看日程')
              .getByRole('button', { name: '删除', exact: true })
              .click()
            await confirmMessageBox(page)
          }
        } catch (error) {
          cleanupErrors.push(`schedule:${error instanceof Error ? error.message : String(error)}`)
        }
      }
    }

    let auditCreated = false
    try {
      await navigateHash(page, '/waimao/inventory/audits')
      await page.getByRole('button', { name: '创建盘点', exact: true }).click()
      const createAudit = visibleDialog(page, '创建盘点')
      await expect(createAudit).toBeVisible()
      await selectAuditProduct(page, createAudit)
      await createAudit.locator('.audit-form textarea').fill(marker)
      await createAudit.getByRole('button', { name: '保存', exact: true }).click()
      await expect(page.getByText('盘点单已保存', { exact: true }).last()).toBeVisible()
      auditCreated = true

      let row = listRow(page, marker)
      await expect(row).toBeVisible()
      await row.getByRole('button', { name: '详情', exact: true }).click()
      const auditDetail = visibleDialog(page, '盘点详情')
      await expect(auditDetail).toBeVisible()
      opened.add(surfaceKeys.auditDetail)
      await closeDialog(auditDetail)

      row = listRow(page, marker)
      await row.getByRole('button', { name: '删除', exact: true }).click()
      await expect(page.locator('.el-message-box:visible')).toContainText('删除盘点单')
      opened.add(surfaceKeys.auditDelete)
      await confirmMessageBox(page)
      await expect(page.getByText('盘点单已删除', { exact: true }).last()).toBeVisible()
      auditCreated = false
      scenarios.push('inventory-audit:create-detail-delete')
    } finally {
      if (auditCreated) {
        try {
          await navigateHash(page, '/waimao/inventory/audits')
          const row = listRow(page, marker)
          if (await row.isVisible()) {
            await row.getByRole('button', { name: '删除', exact: true }).click()
            await confirmMessageBox(page)
          }
        } catch (error) {
          cleanupErrors.push(`audit:${error instanceof Error ? error.message : String(error)}`)
        }
      }
    }

    let commissionCreated = false
    try {
      await navigateHash(page, '/waimao/finance/order-profits')
      const profitRow = page
        .locator('#app-content .el-table__body-wrapper .el-table__row:visible')
        .filter({ has: page.getByRole('button', { name: '提成管理', exact: true }) })
        .first()
      await expect(profitRow).toBeVisible()
      await profitRow.getByRole('button', { name: '提成管理', exact: true }).click()
      const commissionDrawer = page
        .locator('.el-overlay:visible .el-drawer')
        .filter({ hasText: '提成管理' })
        .last()
      await expect(commissionDrawer).toBeVisible()
      await commissionDrawer.getByRole('button', { name: '新增提成', exact: true }).click()
      const commissionDialog = visibleDialog(page, '提成记录')
      await expect(commissionDialog).toBeVisible()
      const userSelect = commissionDialog
        .locator('.el-form-item')
        .filter({ hasText: '提成人员' })
        .locator('.el-select')
      await selectFirstOption(page, userSelect)
      await commissionDialog
        .locator('.el-form-item')
        .filter({ hasText: '提成金额' })
        .locator('input')
        .fill('0.01')
      await commissionDialog.locator('textarea').fill(marker)
      await commissionDialog.getByRole('button', { name: '保存', exact: true }).click()
      await expect(page.getByText('提成保存成功', { exact: true }).last()).toBeVisible()
      commissionCreated = true

      const commissionRow = commissionDrawer
        .locator('.el-table__body-wrapper .el-table__row:visible')
        .filter({ hasText: marker })
      await expect(commissionRow).toBeVisible()
      await commissionRow.getByRole('button', { name: '删除', exact: true }).click()
      await expect(page.locator('.el-message-box:visible')).toContainText('确认删除这条提成记录')
      opened.add(surfaceKeys.commissionDelete)
      await confirmMessageBox(page)
      await expect(page.getByText('提成记录已删除', { exact: true }).last()).toBeVisible()
      commissionCreated = false
      scenarios.push('commission:create-delete')
    } finally {
      if (commissionCreated) {
        try {
          let cleaned = false
          let drawer = page
            .locator('.el-overlay:visible .el-drawer')
            .filter({ hasText: '提成管理' })
            .last()
          let record = drawer
            .locator('.el-table__body-wrapper .el-table__row:visible')
            .filter({ hasText: marker })
          if (!(await record.isVisible())) {
            if (await drawer.isVisible()) {
              await drawer.locator('.el-drawer__close-btn').click()
              await expect(drawer).toBeHidden()
            }
            await navigateHash(page, '/waimao/finance/order-profits')
            const buttons = page
              .locator('#app-content .el-table__body-wrapper .el-table__row:visible')
              .getByRole('button', { name: '提成管理', exact: true })
            for (let index = 0; index < Math.min(15, await buttons.count()); index += 1) {
              await buttons.nth(index).click()
              drawer = page
                .locator('.el-overlay:visible .el-drawer')
                .filter({ hasText: '提成管理' })
                .last()
              await expect(drawer).toBeVisible()
              record = drawer
                .locator('.el-table__body-wrapper .el-table__row:visible')
                .filter({ hasText: marker })
              if (await record.isVisible()) break
              await drawer.locator('.el-drawer__close-btn').click()
              await expect(drawer).toBeHidden()
            }
          }
          if (await record.isVisible()) {
            await record.getByRole('button', { name: '删除', exact: true }).click()
            await confirmMessageBox(page)
            cleaned = true
          }
          if (!cleaned) cleanupErrors.push('commission:created record was not found')
        } catch (error) {
          cleanupErrors.push(`commission:${error instanceof Error ? error.message : String(error)}`)
        }
      }
    }

    let outboundCreated = false
    try {
      await navigateHash(page, '/waimao/inventory/out-orders')
      await page.getByRole('button', { name: '新增出库单', exact: true }).click()
      const createOutbound = visibleDialog(page, '新增出库单')
      await expect(createOutbound).toBeVisible()
      const stock = await selectPositiveOutboundProduct(page, createOutbound)
      const selectedRow = createOutbound
        .locator('.selected-table .el-table__body-wrapper .el-table__row:visible')
        .first()
      await expect(selectedRow).toBeVisible()
      await selectedRow
        .locator('input')
        .first()
        .fill(String(Math.min(1, stock)))
      await createOutbound
        .locator('.out-order-form .el-form-item')
        .filter({ hasText: '客户名称' })
        .locator('input')
        .fill(marker)
      await createOutbound.locator('.out-order-form textarea').fill(marker)
      await createOutbound.getByRole('button', { name: '保存', exact: true }).click()
      await expect(page.getByText(/出库单已保存：/).last()).toBeVisible()
      outboundCreated = true

      let row = listRow(page, marker)
      await expect(row).toBeVisible()
      await row.getByRole('button', { name: '详情', exact: true }).click()
      const outboundDetail = page.locator('.el-overlay:visible .el-dialog').last()
      await expect(outboundDetail).toContainText('出库')
      opened.add(surfaceKeys.outboundDetail)
      await closeDialog(outboundDetail)

      row = listRow(page, marker)
      await row.getByRole('button', { name: '删除', exact: true }).click()
      await expect(page.locator('.el-message-box:visible')).toContainText('删除出库单')
      opened.add(surfaceKeys.outboundDelete)
      await confirmMessageBox(page)
      await expect(page.getByText('出库单已删除', { exact: true }).last()).toBeVisible()
      outboundCreated = false
      scenarios.push('inventory-outbound:create-detail-delete')
    } finally {
      if (outboundCreated) {
        try {
          await navigateHash(page, '/waimao/inventory/out-orders')
          const row = listRow(page, marker)
          if (await row.isVisible()) {
            await row.getByRole('button', { name: '删除', exact: true }).click()
            await confirmMessageBox(page)
          }
        } catch (error) {
          cleanupErrors.push(`outbound:${error instanceof Error ? error.message : String(error)}`)
        }
      }
    }

    expect([...opened].sort()).toEqual(Object.values(surfaceKeys).sort())
    expect(browserErrors, JSON.stringify(browserErrors, null, 2)).toEqual([])
    expect(cleanupErrors, JSON.stringify(cleanupErrors, null, 2)).toEqual([])
  } finally {
    await writeEvidence(testInfo, opened, scenarios, browserErrors, cleanupErrors)
  }
})
